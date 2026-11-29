<?php

declare(strict_types=1);

namespace Modules\Core\Audit;

use App\Support\Security\Mask;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Modules\Identity\Models\User;

/**
 * Writes the append-only, hash-chained audit log (docs/SECURITY.md §8).
 *
 * Call it inside the same transaction as the change it records, so both commit
 * or neither does. It never swallows errors: a change that cannot be audited fails.
 */
final class Audit
{
    public const string GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Fields that go into the hash, in this order before sorting. */
    private const array HASHED = [
        'ulid', 'actor_id', 'actor_label', 'action', 'subject_type', 'subject_id', 'before', 'after',
        'meta', 'organisation_id', 'ip', 'ua', 'created_at', 'prev_hash',
    ];

    private User|string|null $actor = null;

    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly AuthFactory $auth,
        private readonly Request $request,
    ) {}

    /**
     * A copy that records the given user, or a system actor label (system, installer, scheduler).
     */
    public function by(User|string $actor): self
    {
        $copy = clone $this;
        $copy->actor = $actor;

        return $copy;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $meta  `sensitive` (list of keys) adds keys to mask; it is not stored
     */
    public function record(string $action, ?Model $subject = null, array $before = [], array $after = [], array $meta = []): AuditEntry
    {
        // Read from the raw attributes: strict models throw for a column the subject does not have.
        $organisation = $subject?->getAttributes()['organisation_id'] ?? null;
        $key = $subject?->getKey();

        return $this->write(
            $action,
            $subject?->getMorphClass(),
            is_int($key) || is_string($key) ? (string) $key : null,
            $before,
            $after,
            $meta,
            is_int($organisation) ? $organisation : null,
        );
    }

    /**
     * For subjects that are not models, such as a module (`module`, `Blog`).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $meta
     */
    public function recordFor(string $action, string $subjectType, ?string $subjectId, array $before = [], array $after = [], array $meta = []): AuditEntry
    {
        return $this->write($action, $subjectType, $subjectId, $before, $after, $meta, null);
    }

    /**
     * sha256 of the previous hash and the canonical JSON of the row without its hash.
     *
     * @param  array<string, mixed>  $row  a row as written, or as read back from the database
     */
    public static function hashFor(array $row): string
    {
        $fields = [];
        foreach (self::HASHED as $field) {
            $fields[$field] = $row[$field] ?? null;
        }

        foreach (['before', 'after', 'meta'] as $json) {
            if (is_string($fields[$json])) {
                $fields[$json] = json_decode($fields[$json], true, 512, JSON_THROW_ON_ERROR);
            }
        }
        foreach (['actor_id', 'organisation_id'] as $int) {
            $fields[$int] = $fields[$int] === null ? null : (int) $fields[$int];
        }
        $fields['subject_id'] = $fields['subject_id'] === null ? null : (string) $fields['subject_id'];
        $fields['created_at'] = self::timestamp($fields['created_at']);

        $prev = $fields['prev_hash'];
        if (! is_string($prev)) {
            throw new LogicException('An audit row needs prev_hash.');
        }

        return hash('sha256', $prev.self::canonicalJson($fields));
    }

    /**
     * Keys sorted at every level, no whitespace, UTF-8 and slashes unescaped.
     */
    public static function canonicalJson(mixed $value): string
    {
        return json_encode(self::sortKeys($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $meta
     */
    private function write(string $action, ?string $subjectType, ?string $subjectId, array $before, array $after, array $meta, ?int $organisation): AuditEntry
    {
        if (preg_match(AuditAction::FORMAT, $action) !== 1) {
            throw new InvalidArgumentException("Audit action [{$action}] must be written module.subject.verb.");
        }

        $sensitive = $meta['sensitive'] ?? [];
        unset($meta['sensitive']);
        $sensitive = is_array($sensitive) ? array_values(array_filter($sensitive, is_string(...))) : [];

        if ($before !== [] && $after !== []) {
            [$before, $after] = self::changed($before, $after);
        }

        [$actorId, $actorLabel] = $this->actor();
        $fromRequest = $this->request->route() !== null;

        $row = [
            'ulid' => (string) Str::ulid(),
            'actor_id' => $actorId,
            'actor_label' => $actorLabel,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before' => self::mask($before, $sensitive),
            'after' => self::mask($after, $sensitive),
            'meta' => self::mask($meta, $sensitive),
            'organisation_id' => $organisation,
            'ip' => $fromRequest ? $this->request->ip() : null,
            'ua' => $fromRequest ? $this->request->userAgent() : null,
            'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP'),
        ];

        $connection = $this->connection();

        $id = $connection->transaction(function () use ($connection, $row): int {
            $connection->select("SELECT pg_advisory_xact_lock(hashtext('audit_logs'))");

            $last = $connection->table('audit_logs')->orderByDesc('id')->value('hash');
            $row['prev_hash'] = is_string($last) ? $last : self::GENESIS;
            $row['hash'] = self::hashFor($row);

            foreach (['before', 'after', 'meta'] as $json) {
                $row[$json] = self::canonicalJson($row[$json]);
            }

            return (int) $connection->table('audit_logs')->insertGetId($row);
        });

        return AuditEntry::query()->findOrFail($id);
    }

    /**
     * @return array{0: int|null, 1: string}
     */
    private function actor(): array
    {
        $actor = $this->actor ?? $this->auth->guard()->user();

        return match (true) {
            $actor instanceof User => [$actor->id, 'user'],
            is_string($actor) && $actor !== '' => [null, $actor],
            default => [null, 'system'],
        };
    }

    /**
     * Keeps only keys whose value differs (or that exist on one side only).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private static function changed(array $before, array $after): array
    {
        $keys = array_unique([...array_keys($before), ...array_keys($after)]);
        $oldValues = [];
        $newValues = [];

        foreach ($keys as $key) {
            $inBefore = array_key_exists($key, $before);
            $inAfter = array_key_exists($key, $after);
            if ($inBefore && $inAfter && $before[$key] === $after[$key]) {
                continue;
            }
            if ($inBefore) {
                $oldValues[$key] = $before[$key];
            }
            if ($inAfter) {
                $newValues[$key] = $after[$key];
            }
        }

        return [$oldValues, $newValues];
    }

    /**
     * @param  array<mixed>  $values
     * @param  list<string>  $sensitive
     * @return array<mixed>
     */
    private static function mask(array $values, array $sensitive): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && (Mask::isSensitiveKey($key) || in_array($key, $sensitive, true))) {
                $values[$key] = Mask::secret();
            } elseif (is_array($value)) {
                $values[$key] = self::mask($value, $sensitive);
            }
        }

        return $values;
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if ($value === []) {
            return [];
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sortKeys(...), $value);
    }

    private static function timestamp(mixed $value): string
    {
        $time = match (true) {
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value),
            is_string($value) => CarbonImmutable::parse($value),
            default => throw new LogicException('An audit row needs created_at.'),
        };

        return $time->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    private function connection(): Connection
    {
        $connection = $this->db->connection();
        if (! $connection instanceof Connection) {
            throw new LogicException('The audit log needs a database connection.');
        }

        return $connection;
    }
}

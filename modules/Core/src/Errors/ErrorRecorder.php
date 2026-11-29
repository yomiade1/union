<?php

declare(strict_types=1);

namespace Modules\Core\Errors;

use App\Support\Security\Mask;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Groups reported errors by fingerprint (sha1 of class, file and line) in
 * system_errors. Messages and samples are masked. Never throws: a recorder that
 * fails must not hide the error being reported.
 */
final readonly class ErrorRecorder
{
    /** Expected outcomes, not faults. */
    public const array SKIP = [
        ValidationException::class,
        AuthenticationException::class,
        AuthorizationException::class,
        NotFoundHttpException::class,
        TokenMismatchException::class,
    ];

    public const int MESSAGE_LENGTH = 1000;

    private const int TRACE_FRAMES = 5;

    public function __construct(private Container $container) {}

    public function record(Throwable $e): void
    {
        foreach (self::SKIP as $skip) {
            if ($e instanceof $skip) {
                return;
            }
        }

        $trace = [];
        foreach (array_slice($e->getTrace(), 0, self::TRACE_FRAMES) as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $trace[] = self::relative($frame['file']).':'.$frame['line'];
            }
        }

        // A query error's message carries the bound values; keep the SQL with placeholders instead.
        $message = $e instanceof QueryException
            ? strtok($e->getPrevious()?->getMessage() ?? $e->getMessage(), "\n").' (SQL: '.$e->getSql().')'
            : $e->getMessage();

        $context = method_exists($e, 'context') ? $e->context() : [];
        $this->group($e::class, (string) $message, self::relative($e->getFile()), $e->getLine(), [
            'trace' => $trace,
            'context' => is_array($context) ? $context : [],
        ]);
    }

    /**
     * Records one occurrence of a group that is not an exception (for example `CspViolation`).
     *
     * @param  array<string, mixed>  $sample
     * @param  string|null  $groupBy  groups by class and this instead of class, file and line
     */
    public function group(string $class, string $message, string $file, int $line, array $sample = [], ?string $groupBy = null): void
    {
        try {
            $fingerprint = $groupBy === null ? self::fingerprint($class, $file, $line) : hash('sha1', $class.'|'.$groupBy);
            $this->write($fingerprint, $class, $message, $file, $line, $sample);
        } catch (Throwable) {
            // Recording must never throw. The error is still logged by the normal reporter.
        }
    }

    public static function fingerprint(string $class, string $file, int $line): string
    {
        return hash('sha1', $class.'|'.$file.'|'.$line);
    }

    /**
     * @param  array<string, mixed>  $sample
     */
    private function write(string $fingerprint, string $class, string $message, string $file, int $line, array $sample): void
    {
        $request = $this->container->bound('request') ? $this->container->make('request') : null;
        if ($request instanceof Request && $request->route() !== null) {
            $sample = ['method' => $request->method(), 'path' => '/'.ltrim($request->path(), '/'), ...$sample];
        }

        $now = Carbon::now();
        $sampleJson = json_encode(self::maskValues($sample), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        // One statement: a new group starts at 1; a known one counts up and re-opens if it was resolved.
        // In its own (nested) transaction: if the insert fails inside a caller's transaction,
        // only the savepoint is rolled back.
        $connection = $this->container->make('db')->connection();
        $connection->transaction(fn () => $connection->statement(
            'insert into system_errors (fingerprint, class, message, file, line, count, first_seen_at, last_seen_at, sample)
             values (?, ?, ?, ?, ?, 1, ?, ?, ?::jsonb)
             on conflict (fingerprint) do update set
                count = system_errors.count + 1,
                message = excluded.message,
                last_seen_at = excluded.last_seen_at,
                sample = excluded.sample,
                reopened_at = case when system_errors.resolved_at is not null then excluded.last_seen_at else system_errors.reopened_at end,
                resolved_at = null',
            [
                $fingerprint,
                mb_substr($class, 0, 255),
                mb_substr(Mask::text($message), 0, self::MESSAGE_LENGTH),
                mb_substr($file, 0, 500),
                max(0, $line),
                $now,
                $now,
                $sampleJson === false ? '{}' : $sampleJson,
            ],
        ));
    }

    private static function relative(string $file): string
    {
        $base = rtrim(base_path(), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function maskValues(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && Mask::isSensitiveKey($key)) {
                $values[$key] = Mask::secret();
            } elseif (is_array($value)) {
                $values[$key] = self::maskValues($value);
            } elseif (is_string($value)) {
                $values[$key] = Mask::text(mb_substr($value, 0, self::MESSAGE_LENGTH));
            } elseif (is_object($value)) {
                $values[$key] = $value::class;
            }
        }

        return $values;
    }
}

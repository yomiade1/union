<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use App\Support\Phone\PhoneNumber;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Core\Taxonomy\Terms;
use Modules\Partners\Data\ApplicationData;
use Modules\Partners\Models\Partner;

/**
 * Holds a validated application while the applicant answers the duplicate
 * check (S4.07), in the (encrypted) session under `partners.apply`: the fields
 * as plain values, the password hash (never the typed password) and the
 * partners offered with the signal and score that matched.
 */
final readonly class ApplySession
{
    public const string KEY = 'partners.apply';

    public function __construct(private Request $request, private Terms $terms) {}

    /**
     * @param  Collection<int, Partner>  $matches  from DuplicateFinder::find()
     */
    public function put(ApplicationData $data, Collection $matches): void
    {
        $this->session()->put(self::KEY, [
            'data' => [
                'business_name' => $data->businessName,
                'type' => $data->type->slug,
                'category' => $data->category->slug,
                'state' => $data->state,
                'locations' => $data->locations,
                'contact_name' => $data->contactName,
                'phone' => $data->phone->e164(),
                'email' => $data->email,
                'password_hash' => $data->passwordHash,
                'locale' => $data->locale,
            ],
            'matches' => $matches->map(fn (Partner $partner): array => [
                'partner' => $partner->ulid,
                'signal' => (string) $partner->getAttribute(DuplicateFinder::SIGNAL),
                'score' => (float) $partner->getAttribute(DuplicateFinder::SCORE),
                'named' => $partner->getAttribute(DuplicateFinder::NAMED) !== false,
            ])->values()->all(),
        ]);
    }

    /**
     * The application, or null when there is none (or its terms are gone).
     */
    public function data(): ?ApplicationData
    {
        $stored = $this->stored()['data'] ?? null;
        if (! is_array($stored)) {
            return null;
        }

        $type = $this->terms->find('partner_type', (string) ($stored['type'] ?? ''));
        $category = $this->terms->find('partner_category', (string) ($stored['category'] ?? ''));
        if ($type === null || $category === null) {
            return null;
        }

        return new ApplicationData(
            businessName: (string) $stored['business_name'],
            type: $type,
            category: $category,
            state: (string) $stored['state'],
            locations: (int) $stored['locations'],
            contactName: (string) $stored['contact_name'],
            phone: PhoneNumber::fromE164((string) $stored['phone']),
            email: (string) $stored['email'],
            passwordHash: (string) $stored['password_hash'],
            locale: (string) $stored['locale'],
            ip: (string) $this->request->ip(),
        );
    }

    /**
     * @return list<array{partner: string, signal: string, score: float, named: bool}>
     */
    public function matches(): array
    {
        $matches = $this->stored()['matches'] ?? [];
        $clean = [];
        foreach (is_array($matches) ? $matches : [] as $match) {
            if (is_array($match)) {
                $clean[] = [
                    'partner' => (string) ($match['partner'] ?? ''),
                    'signal' => (string) ($match['signal'] ?? ''),
                    'score' => (float) ($match['score'] ?? 0),
                    'named' => ($match['named'] ?? false) === true || ($match['signal'] ?? '') === DuplicateFinder::NAME,
                ];
            }
        }

        return $clean;
    }

    /**
     * The ulids of the partners offered.
     *
     * @return list<string>
     */
    public function offered(): array
    {
        return array_column($this->matches(), 'partner');
    }

    public function forget(): void
    {
        $this->session()->forget(self::KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $stored = $this->session()->get(self::KEY);

        /** @var array<string, mixed> */
        return is_array($stored) ? $stored : [];
    }

    private function session(): Session
    {
        return $this->request->session();
    }
}

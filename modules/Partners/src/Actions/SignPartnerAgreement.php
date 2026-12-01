<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Agreements\AgreementText;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\AgreementTask;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Jobs\BuildAgreementPdf;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerAccess;

/**
 * A partner signs the partner agreement (S4.23, PTR-06, PTR-13, ADR-042):
 * only a partner account holding partners.agreements.sign at the partner,
 * never staff, union or member accounts whatever they hold. The version must
 * be the published partner agreement in force or the upcoming one; the box
 * ticked and a name of 2 to 150 characters typed. Records the version, the
 * person, the typed name, the locale, a sha256 of the summary shown in that
 * locale, the address and the browser (cut to 255). A second signature of
 * the same version returns the first. Then the agreement task is refreshed,
 * audit partners.agreement.signed (partner, agreement, version: no name,
 * address or browser) and, after commit, BuildAgreementPdf.
 */
final readonly class SignPartnerAgreement
{
    public const string PERMISSION = 'partners.agreements.sign';

    public const int NAME_MIN = 2;

    public const int NAME_MAX = 150;

    public function __construct(private ConnectionInterface $db, private Audit $audit, private Agreements $agreements) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException agreement, agreed or signed_name
     */
    public function handle(User $actor, Partner $partner, Agreement $agreement, string $signedName, bool $agreed, string $ip, ?string $ua, string $locale): AgreementAcceptance
    {
        if ($actor->type !== UserType::Partner || ! PartnerAccess::allows($actor, self::PERMISSION, $partner)) {
            throw new AuthorizationException;
        }

        if (! $this->signable($agreement)) {
            throw ValidationException::withMessages(['agreement' => __('partners.agreement.errors.version')]);
        }
        $existing = $this->agreements->signedBy($partner, $agreement);
        if ($existing !== null) {
            return $existing;
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $signedName));
        $errors = [];
        if (mb_strlen($name) < self::NAME_MIN || mb_strlen($name) > self::NAME_MAX) {
            $errors['signed_name'] = __('partners.agreement.errors.name');
        }
        if (! $agreed) {
            $errors['agreed'] = __('partners.agreement.errors.confirm');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->db->transaction(function () use ($actor, $partner, $agreement, $name, $ip, $ua, $locale): AgreementAcceptance {
            // One signature per partner and version: lock the partner row so two owners signing at once make one.
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first();
            $existing = $this->agreements->signedBy($partner, $agreement);
            if ($existing !== null) {
                return $existing;
            }

            $acceptance = new AgreementAcceptance;
            $acceptance->forceFill([
                'agreement_id' => $agreement->id,
                'acceptor_type' => $partner->getMorphClass(),
                'acceptor_id' => $partner->id,
                'user_id' => $actor->id,
                'signed_name' => $name,
                'locale' => mb_substr($locale, 0, 5),
                'summary_hash' => hash('sha256', AgreementText::summaryFor($agreement, $locale)),
                'ip' => $ip,
                'ua' => $ua === null ? null : mb_strcut($ua, 0, 255),
            ])->save();

            (new AgreementTask)->refreshPartner($partner);

            $this->audit->by($actor)->record(PartnersAuditAction::AGREEMENT_SIGNED, $partner, meta: [
                'partner' => $partner->ulid,
                'agreement' => $agreement->ulid,
                'version' => $agreement->version,
            ]);

            BuildAgreementPdf::dispatch($acceptance->id)->afterCommit();

            return $acceptance->refresh();
        });
    }

    /**
     * A published partner agreement that is in force now or the upcoming one.
     */
    public function signable(Agreement $agreement): bool
    {
        if (! $agreement->isPublished() || $agreement->type !== AgreementType::Partner) {
            return false;
        }

        return $this->agreements->current(AgreementType::Partner)?->id === $agreement->id
            || $this->agreements->upcoming(AgreementType::Partner)?->id === $agreement->id;
    }
}

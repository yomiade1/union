<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Models\User;
use Modules\Members\Data\PayslipProof;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Exceptions\PayslipRefused;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\PayslipImage;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\UnionSearch;
use Throwable;

/**
 * A person proves membership with a photo of their payslip (MEM-02). The photo
 * is checked and re-encoded to WebP (PayslipImage), stored privately with the
 * verification as its owner and no expiry until the union decides, and the
 * verification always waits for a person (reason payslip). The consent to the
 * union seeing the photo is recorded. The staff number on the member record is
 * left as it was. Shares the daily count of tries with SubmitStaffNumber.
 */
final readonly class SubmitPayslip
{
    public function __construct(
        private ConnectionInterface $db,
        private UnionSearch $unions,
        private SubmitStaffNumber $staffNumber,
        private StorePrivateFile $files,
        private RecordConsent $consent,
        private RemoveFamilyMember $family,
    ) {}

    /**
     * @throws ProofRefused
     * @throws PayslipRefused
     * @throws ValidationException when the person did not agree to the union seeing the photo
     */
    public function handle(User $user, PayslipProof $proof): MemberVerification
    {
        if (! $proof->consented) {
            throw ValidationException::withMessages(['consent' => __('members.verify.errors.consent')]);
        }

        $this->staffNumber->countAttempt($user);

        $union = $this->unions->findById($proof->union->id) ?? throw new ProofRefused(ProofRefused::UNION_NOT_OPEN);
        $organisation = $this->staffNumber->organisation($union, $proof->branch);
        if (setting('members.verification.payslip_enabled', $organisation) !== true) {
            throw new ProofRefused(ProofRefused::PAYSLIP_OFF);
        }

        $firstName = SubmitStaffNumber::clean($proof->firstName);
        $surname = mb_substr(SubmitStaffNumber::clean($proof->surname), 0, SubmitStaffNumber::SURNAME_MAX);
        if ($firstName === '' || $surname === '') {
            throw new InvalidArgumentException('Both names are needed.');
        }

        [$webp, $width, $height] = PayslipImage::fromUpload($proof->file);

        /** @var Media|null $media */
        $media = null;

        try {
            $verification = $this->db->transaction(function () use ($user, $proof, $union, $organisation, $firstName, $surname, $webp, $width, $height, &$media): MemberVerification {
                $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $user->id)->lockForUpdate()->first();
                if ($member !== null && in_array($member->status, [MemberStatus::Verified, MemberStatus::Retired], true)) {
                    throw new ProofRefused(ProofRefused::ALREADY_CONFIRMED);
                }

                $member ??= new Member;
                $member->forceFill([
                    'user_id' => $user->id,
                    'organisation_id' => $organisation->id,
                    'union_id' => $union->id,
                    'surname' => $surname,
                    'status' => MemberStatus::Pending,
                    'meta' => [...$member->meta ?? [], 'first_name' => $firstName],
                ]);
                if ($member->union_id !== $member->getOriginal('union_id')) {
                    // A staff number belongs to one union (its hash is keyed by the union).
                    $member->forceFill(['staff_no' => null, 'staff_no_hash' => null]);
                }
                $member->save();

                $user->forceFill(['name' => mb_substr(trim($firstName.' '.$surname), 0, SubmitStaffNumber::NAME_MAX)])->save();
                // A family member who proves their own membership stops being one (S3.18).
                $this->family->joined($user);

                MemberVerification::withdrawOpenFor($member->id);

                $this->consent->handle($user, ConsentPurpose::Payslip, true, ConsentSource::Payslip, $proof->ip);

                $verification = new MemberVerification;
                $verification->forceFill([
                    'member_id' => $member->id,
                    'organisation_id' => $organisation->id,
                    'method' => VerificationMethod::Payslip,
                    'result' => VerificationResult::Review,
                    'reason' => MatchReason::Payslip->value,
                ])->save();

                $media = $this->files->handle($webp, 'image/webp', 'webp', MediaPurpose::PAYSLIP, $verification, null, $width, $height);
                $verification->forceFill(['evidence_media_id' => $media->id])->save();

                return $verification;
            });
        } catch (Throwable $e) {
            // The row went with the transaction; the file must go too.
            $media?->deleteFile();

            throw $e;
        }

        MemberAccess::forget($user);

        return $verification->refresh();
    }
}

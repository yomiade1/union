<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\BankAccountPage;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * The bank account task (S4.17): done on the Bank account page. Its status is
 * set by SaveBankAccount and UploadBankLetter, so refresh() leaves it alone.
 */
final class BankAccountTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return BankAccountPage::getUrl(panel: 'partner', tenant: $partner);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void {}
}

<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

/**
 * A document expires soon (S4.13, partners.document.expiring): sent when its
 * days left are one of partners.documents.remind_days.
 */
final class DocumentExpiring extends DocumentNotice
{
    protected function subject(): string
    {
        return __('partners.mail.document.expiring', ['document' => $this->label, 'date' => $this->formattedDate()]);
    }
}

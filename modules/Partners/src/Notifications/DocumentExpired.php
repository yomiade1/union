<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

/**
 * A document has expired and its task is to do again (S4.13,
 * partners.document.expired): sent the day after its expiry date.
 */
final class DocumentExpired extends DocumentNotice
{
    protected function subject(): string
    {
        return __('partners.mail.document.expired', ['document' => $this->label, 'date' => $this->formattedDate()]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Core\Audit;

/**
 * Audit action names, written `module.subject.verb`. Each module declares its own
 * names as constants on an interface that extends this one.
 */
interface AuditAction
{
    public const string FORMAT = '/^[a-z]+\.[a-z_]+\.[a-z_]+$/';

    public const string MODULE_ENABLED = 'core.module.enabled';

    public const string MODULE_DISABLED = 'core.module.disabled';

    public const string SETTING_UPDATED = 'core.setting.updated';

    public const string ADMIN_ACCESS_BLOCKED = 'core.admin_access.blocked';

    public const string MAINTENANCE_ENABLED = 'core.maintenance.enabled';

    public const string MAINTENANCE_DISABLED = 'core.maintenance.disabled';

    public const string FLAG_UPDATED = 'core.flag.updated';

    public const string TRANSLATION_UPDATED = 'core.translation.updated';

    public const string SYSTEM_ERROR_RESOLVED = 'core.system_error.resolved';

    public const string INSTALL_OWNER_SAVED = 'core.install.owner_saved';

    public const string INSTALL_COMPLETED = 'core.install.completed';
}

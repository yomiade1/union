<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use App\Support\Modules\ModuleRegistry;

/**
 * Plain-language names for permissions, from each module's lang file
 * (`<module>.permissions.<resource>_<action>`), and a one-sentence role summary.
 */
final readonly class PermissionLabels
{
    public function __construct(private ModuleRegistry $modules) {}

    public function label(string $permission): string
    {
        [$module, $rest] = explode('.', $permission, 2) + [1 => ''];
        $key = $module.'.permissions.'.str_replace('.', '_', $rest);

        return trans()->has($key) ? (string) __($key) : $permission;
    }

    /**
     * Declared permissions by module label, each permission => its label.
     *
     * @return array<string, array<string, string>>
     */
    public function grouped(): array
    {
        $groups = [];
        foreach ($this->modules->enabled() as $manifest) {
            if ($manifest->permissions === []) {
                continue;
            }
            $label = trans()->has($manifest->label) ? (string) __($manifest->label) : $manifest->name;
            foreach ($manifest->permissions as $permission) {
                $groups[$label][$permission] = $this->label($permission);
            }
        }

        return $groups;
    }

    /**
     * "Can use the admin panel, see the audit log and change settings."
     *
     * @param  list<string>  $permissions
     */
    public function summary(array $permissions): string
    {
        $labels = array_map($this->label(...), $permissions);
        if ($labels === []) {
            return __('identity.roles.summary_none');
        }

        $last = array_pop($labels);
        $list = $labels === [] ? $last : implode(', ', $labels).' '.__('identity.roles.and').' '.$last;

        return __('identity.roles.summary', ['list' => $list]);
    }
}

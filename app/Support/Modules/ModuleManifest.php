<?php

declare(strict_types=1);

namespace App\Support\Modules;

/**
 * One module's manifest after validation. Built by ManifestValidator, or from
 * the manifest cache (which only holds manifests that passed validation).
 *
 * @phpstan-type NavItem array{panel: string, group: string, label: string, icon: string, permission: string}
 * @phpstan-type ScheduleItem array{job: string|null, command: string|null, cron: string, timezone: string|null, queues: list<string>}
 * @phpstan-type TermItem array{slug: string, name: string, sort: int|null, icon: string|null}
 * @phpstan-type ManifestArray array{
 *     name: string,
 *     label: string,
 *     version: string,
 *     path: string,
 *     requires: list<string>,
 *     can_disable: bool,
 *     providers: list<class-string>,
 *     routes: array<string, string>,
 *     panels: array<string, list<string>>,
 *     settings: string|null,
 *     permissions: list<string>,
 *     org_permissions?: list<string>,
 *     partner_permissions?: list<string>,
 *     nav: list<NavItem>,
 *     notifications: list<string>,
 *     events: array<string, list<class-string>>,
 *     schedule: list<ScheduleItem>,
 *     help_keys: list<string>,
 *     blocks: list<string>,
 *     widgets: array<string, list<string>>,
 *     webhook_events: list<string>,
 *     custom_field_entities: list<string>,
 *     terms?: array<string, list<TermItem>>,
 * }
 */
final readonly class ModuleManifest
{
    /**
     * @param  list<string>  $requires
     * @param  list<class-string>  $providers
     * @param  array<string, string>  $routes  route group (web, api) => path relative to the module folder
     * @param  array<string, list<string>>  $panels
     * @param  list<string>  $permissions
     * @param  list<string>  $orgPermissions  the permissions an organisation role may hold (ADR-028)
     * @param  list<string>  $partnerPermissions  the permissions a partner role may hold (ADR-038)
     * @param  list<NavItem>  $nav
     * @param  list<string>  $notifications
     * @param  array<string, list<class-string>>  $events  event class => listener classes
     * @param  list<ScheduleItem>  $schedule
     * @param  list<string>  $helpKeys
     * @param  list<string>  $blocks
     * @param  array<string, list<string>>  $widgets
     * @param  list<string>  $webhookEvents
     * @param  list<string>  $customFieldEntities
     * @param  array<string, list<TermItem>>  $terms  taxonomy => default terms that terms:sync adds (S4.01)
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $version,
        public string $path,
        public array $requires = [],
        public bool $canDisable = true,
        public array $providers = [],
        public array $routes = [],
        public array $panels = [],
        public ?string $settings = null,
        public array $permissions = [],
        public array $orgPermissions = [],
        public array $partnerPermissions = [],
        public array $nav = [],
        public array $notifications = [],
        public array $events = [],
        public array $schedule = [],
        public array $helpKeys = [],
        public array $blocks = [],
        public array $widgets = [],
        public array $webhookEvents = [],
        public array $customFieldEntities = [],
        public array $terms = [],
    ) {}

    /**
     * The lowercase key used for lang files, views, permissions and help keys.
     */
    public function key(): string
    {
        return strtolower($this->name);
    }

    /**
     * An absolute path inside the module folder.
     */
    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->path : $this->path.'/'.ltrim($relative, '/');
    }

    /**
     * @return ManifestArray
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'version' => $this->version,
            'path' => $this->path,
            'requires' => $this->requires,
            'can_disable' => $this->canDisable,
            'providers' => $this->providers,
            'routes' => $this->routes,
            'panels' => $this->panels,
            'settings' => $this->settings,
            'permissions' => $this->permissions,
            'org_permissions' => $this->orgPermissions,
            'partner_permissions' => $this->partnerPermissions,
            'nav' => $this->nav,
            'notifications' => $this->notifications,
            'events' => $this->events,
            'schedule' => $this->schedule,
            'help_keys' => $this->helpKeys,
            'blocks' => $this->blocks,
            'widgets' => $this->widgets,
            'webhook_events' => $this->webhookEvents,
            'custom_field_entities' => $this->customFieldEntities,
            'terms' => $this->terms,
        ];
    }

    /**
     * @param  ManifestArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            label: $data['label'],
            version: $data['version'],
            path: $data['path'],
            requires: $data['requires'],
            canDisable: $data['can_disable'],
            providers: $data['providers'],
            routes: $data['routes'],
            panels: $data['panels'],
            settings: $data['settings'],
            permissions: $data['permissions'],
            orgPermissions: $data['org_permissions'] ?? [],
            partnerPermissions: $data['partner_permissions'] ?? [],
            nav: $data['nav'],
            notifications: $data['notifications'],
            events: $data['events'],
            schedule: $data['schedule'],
            helpKeys: $data['help_keys'],
            blocks: $data['blocks'],
            widgets: $data['widgets'],
            webhookEvents: $data['webhook_events'],
            customFieldEntities: $data['custom_field_entities'],
            terms: $data['terms'] ?? [],
        );
    }
}

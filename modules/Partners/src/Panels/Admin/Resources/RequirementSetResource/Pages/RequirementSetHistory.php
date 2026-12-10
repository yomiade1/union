<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages;

use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Carbon;
use LogicException;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\RequirementSetRevision;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Every version of a set, newest first (S4.09): who changed it, when, and the
 * set as it was then (RecordSetRevision snapshots). Read-only.
 */
final class RequirementSetHistory extends Page
{
    use InteractsWithRecord;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.requirements.history';

    /** Shown in the time zone the platform works in. */
    public const string TIMEZONE = 'Africa/Lagos';

    protected static string $resource = RequirementSetResource::class;

    protected string $view = 'partners::panels.admin.requirement-set-history';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(RequirementSetResource::canEdit($this->getRecord()), 403);
    }

    public function getTitle(): string
    {
        return __('partners.admin.requirements.history_title', ['name' => $this->set()->name]);
    }

    /**
     * The versions, newest first, ready to show.
     *
     * @return list<array{version: int, by: string, at: string, name: string, applies: string, active: bool, requirements: list<array{label: string, group: string, type: string, blocking: bool}>}>
     */
    public function revisions(): array
    {
        $rows = RequirementSetRevision::query()
            ->leftJoin('users', 'users.id', '=', 'requirement_set_revisions.changed_by')
            ->where('requirement_set_revisions.requirement_set_id', $this->set()->id)
            ->orderByDesc('requirement_set_revisions.version')
            ->get(['requirement_set_revisions.*', 'users.name as changed_by_name']);

        $revisions = [];
        foreach ($rows as $revision) {
            $set = $revision->snapshot['set'];
            $byName = $revision->getAttribute('changed_by_name');
            $requirements = [];
            foreach ($revision->snapshot['requirements'] as $requirement) {
                $key = is_string($requirement['key'] ?? null) ? $requirement['key'] : '';
                $requirements[] = [
                    'label' => ResolvedRequirement::textFor($key, is_array($requirement['label'] ?? null) ? $requirement['label'] : [], 'label'),
                    'group' => RequirementGroup::tryFrom(is_string($requirement['group'] ?? null) ? $requirement['group'] : '')?->label() ?? '',
                    'type' => RequirementType::tryFrom(is_string($requirement['type'] ?? null) ? $requirement['type'] : '')?->label() ?? '',
                    'blocking' => ($requirement['blocking'] ?? false) === true,
                ];
            }

            $items = [];
            foreach ($revision->snapshot['review_items'] ?? [] as $item) {
                $labels = is_array($item['label'] ?? null) ? $item['label'] : [];
                $label = $labels[app()->getLocale()] ?? $labels['en'] ?? ($item['key'] ?? '');
                $items[] = is_string($label) ? $label : '';
            }

            $revisions[] = [
                'version' => $revision->version,
                'by' => is_string($byName) && $byName !== '' ? $byName : __('partners.admin.requirements.by_system'),
                'at' => ($revision->created_at ?? Carbon::now())->timezone(self::TIMEZONE)->translatedFormat('j M Y, H:i'),
                'name' => is_string($set['name'] ?? null) ? $set['name'] : '',
                'applies' => RequirementSetResource::appliesToSummary(is_array($set['applies_to'] ?? null) ? $set['applies_to'] : []),
                'active' => ($set['active'] ?? false) === true,
                'requirements' => $requirements,
                'review_items' => $items,
            ];
        }

        return $revisions;
    }

    private function set(): RequirementSet
    {
        $record = $this->getRecord();
        if (! $record instanceof RequirementSet) {
            throw new LogicException('Expected a requirement set.');
        }

        return $record;
    }
}

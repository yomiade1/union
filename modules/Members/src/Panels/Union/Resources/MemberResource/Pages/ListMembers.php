<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\MemberResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Members\Panels\Union\Resources\MemberResource;

/**
 * Members in the tenant's tree. The search box is Livewire state only: a name typed
 * there never goes into the address bar (SECURITY: no personal data in URLs), so
 * the parent's #[Url] on $tableSearch is dropped here.
 */
final class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    /**
     * @var ?string
     */
    public $tableSearch = '';

    public function getTitle(): string
    {
        return __('members.union.nav.members');
    }
}

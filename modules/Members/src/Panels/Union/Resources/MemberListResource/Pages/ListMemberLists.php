<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\MemberListResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Modules\Members\Panels\Union\Resources\MemberListResource;

final class ListMemberLists extends ListRecords
{
    protected static string $resource = MemberListResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label(__('members.lists.upload_title'))
                ->url(UploadMemberList::getUrl()),
        ];
    }
}

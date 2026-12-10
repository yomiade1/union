<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Actions\TakeReview;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Panels\Admin\Resources\ReviewResource;

/**
 * Reviews (S5.03). The search box is Livewire state only: a name typed there
 * never goes into the address bar, so the parent's #[Url] on $tableSearch is
 * dropped here. "Take the next one" starts the earliest-due unassigned round.
 */
final class ListReviews extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.reviews';

    protected static string $resource = ReviewResource::class;

    /**
     * @var ?string
     */
    public $tableSearch = '';

    public function getTitle(): string
    {
        return __('partners.admin.reviews.title');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('take')
                ->label(__('partners.admin.reviews.take_next'))
                ->action(function (): void {
                    $review = app(TakeReview::class)->handle(PartnerResource::actor());
                    if ($review === null) {
                        Notification::make()->info()->title(__('partners.admin.reviews.nothing_to_take'))->send();

                        return;
                    }
                    Notification::make()->success()->title(__('partners.admin.reviews.taken', ['business' => $review->partner->trading_name ?? '']))->send();
                }),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Admin\Resources\OfferResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Offers\Actions\ApproveOffer;
use Modules\Offers\Actions\DecideOffer;
use Modules\Offers\Actions\RejectOffer;
use Modules\Offers\Actions\ReturnOffer;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferVersion;
use Modules\Offers\Panels\Admin\Resources\OfferResource;
use Modules\Offers\Rules\Guardrails;
use Modules\Offers\View\DealView;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;

/**
 * One deal for review (S5.14): the member view (the same components), the
 * guardrail results, the partner's flags and health band, the versions; and
 * Approve, Send back and Reject while it is in review.
 */
final class ViewOffer extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.admin.offer_view';

    protected static string $resource = OfferResource::class;

    public function getTitle(): string
    {
        return $this->offer()->title();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('offers::panels.admin.offer-view')->viewData(fn (): array => $this->viewData())]);
    }

    protected function getHeaderActions(): array
    {
        $open = fn (): bool => $this->offer()->status === OfferStatus::InReview && PartnerResource::may(DecideOffer::PERMISSION);
        $note = fn (): array => [Textarea::make('note')->label(__('offers.admin.note'))->helperText(__('offers.admin.note_hint'))
            ->rows(4)->required()->minLength(DecideOffer::NOTE_MIN)->maxLength(DecideOffer::NOTE_MAX)];

        return [
            Action::make('approve')->label(__('offers.admin.approve'))->color('success')->visible($open)->requiresConfirmation()
                ->modalDescription(__('offers.admin.approve_effect'))
                ->action(fn () => $this->decide(fn () => app(ApproveOffer::class)->handle(PartnerResource::actor(), $this->offer()), 'approved')),
            Action::make('return')->label(__('offers.admin.return'))->color('warning')->visible($open)->schema($note)
                ->action(fn (array $data) => $this->decide(fn () => app(ReturnOffer::class)->handle(PartnerResource::actor(), $this->offer(), (string) ($data['note'] ?? '')), 'returned')),
            Action::make('reject')->label(__('offers.admin.reject'))->color('danger')->visible($open)->schema($note)
                ->action(fn (array $data) => $this->decide(fn () => app(RejectOffer::class)->handle(PartnerResource::actor(), $this->offer(), (string) ($data['note'] ?? '')), 'rejected')),
        ];
    }

    protected function resolveRecord(int|string $key): Model
    {
        return Offer::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('partner')->where('ulid', (string) $key)->firstOrFail();
    }

    /**
     * @param  Closure(): void  $action
     */
    private function decide(Closure $action, string $done): void
    {
        try {
            $action();
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            if (array_key_exists('note', $e->errors())) {
                throw PartnerResource::onForm($e, 'mountedActions.0.data.');
            }
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->persistent()->send();

            return;
        }
        Notification::make()->success()->title(__('offers.admin.'.$done))->send();
        $this->redirect(OfferResource::getUrl('index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $offer = $this->offer();
        $partner = $offer->partner ?? throw new LogicException('The deal has no partner.');
        $result = app(Guardrails::class)->check(OfferDraft::fromOffer($offer), $partner);

        return [
            'deal' => DealView::for($offer),
            'errors' => $result->errors,
            'warnings' => $result->warnings,
            'partner' => $partner->trading_name,
            'flags' => array_values(array_unique(array_map(fn (array $f): string => PartnerFlag::tryFrom($f['flag'])?->label() ?? $f['flag'], $partner->flags))),
            'health' => $partner->health_band,
            'note' => $offer->review_note,
            'versions' => OfferVersion::query()->withoutGlobalScopes()->where('offer_id', $offer->id)->orderByDesc('version')
                ->get()->map(fn (OfferVersion $v): array => ['version' => $v->version, 'status' => $v->status, 'change' => $v->change,
                    'when' => PartnerResource::date($v->created_at)])->all(),
        ];
    }

    private function offer(): Offer
    {
        $record = $this->getRecord();

        return $record instanceof Offer ? $record : throw new LogicException('Expected a deal.');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\StartAgain;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\ReviewRequest;
use Modules\Partners\Reviews\ResolvedReviewItem;
use Modules\Partners\Reviews\ReviewChecklist;
use Modules\Partners\Support\PartnerAccess;

/**
 * The partner portal home for the current partner (PARTNERS §8): the setup
 * checklist (S4.11) with "Send for review" beside it while the partner is
 * editable; after sending, the review card and the checklist read-only. A
 * partner with no tasks yet sees where the checklist will show. Needs
 * partners.portal.access there; tasks and sending need partners.business.manage.
 */
final class Home extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.home';

    protected static ?string $slug = 'home';

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'partners::panels.partner.home';

    /**
     * Served at the tenant's root (/partner/{ulid}), named filament.partner.pages.home.
     */
    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::canEnter($user, $tenant);
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.home.title');
    }

    public function getTitle(): string
    {
        return $this->showsChecklistTitle() ? __('partners.checklist.title') : __('partners.home.title');
    }

    /**
     * "Send for review" (SubmitPartnerForReview): refusals show beside the button.
     */
    public function submit(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            app(SubmitPartnerForReview::class)->handle($user, $this->partner());
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            $this->addError('checklist', (string) collect($e->errors())->flatten()->first());

            return;
        }

        Notification::make()->success()->title(__('partners.checklist.sent'))->send();
        $this->redirect(self::getUrl(panel: 'partner', tenant: $this->partner()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $partner = $this->partner();
        $user = auth()->user();
        $checklist = Checklist::for($partner);
        $canManage = $user instanceof User && PartnerAccess::allows($user, SubmitPartnerForReview::PERMISSION, $partner);
        $lagos = 'Africa/Lagos';

        return [
            'checklist' => $checklist,
            'editable' => $partner->isEditable(),
            'canManage' => $canManage,
            'actions' => $canManage && $partner->isEditable(),
            'days' => SubmitPartnerForReview::slaDays(),
            'inReview' => in_array($partner->status, [PartnerStatus::Submitted, PartnerStatus::InReview], true),
            'reviewDue' => $partner->review_due_at?->setTimezone($lagos)->format('l j M'),
            'lagos' => $lagos,
            'supportEmail' => brand('support_email'),
            'checking' => $this->checking($partner),
            'rejected' => $this->rejection($partner),
            'live' => $partner->status === PartnerStatus::Live,
            'changes' => $this->changes($partner, $checklist),
            'changesMessage' => $this->changesMessage($partner),
        ];
    }

    /**
     * "Start again" after a rejection (StartAgain): refusals show on the card.
     */
    public function startAgain(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StartAgain::class)->handle($user, $this->partner());
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            $this->addError('partner', (string) collect($e->errors())->flatten()->first());

            return;
        }
        Notification::make()->success()->title(__('partners.review.start_again_done'))->send();
        $this->redirect(self::getUrl(panel: 'partner', tenant: $this->partner()));
    }

    /**
     * The labels of what reviewers check: the open round's checklist (S5.05).
     *
     * @return list<string>
     */
    private function checking(Partner $partner): array
    {
        if (! in_array($partner->status, [PartnerStatus::Submitted, PartnerStatus::InReview], true)) {
            return [];
        }

        return array_map(fn (ResolvedReviewItem $item): string => $item->label(), ReviewChecklist::for($partner));
    }

    /**
     * The open change requests (S5.06): the task's label or the field's name, with the reviewer's note.
     *
     * @return list<array{label: string, note: string}>
     */
    private function changes(Partner $partner, Checklist $checklist): array
    {
        if ($partner->status !== PartnerStatus::ChangesRequested) {
            return [];
        }

        return array_values(ReviewRequest::openFor($partner)->get()->map(fn (ReviewRequest $request): array => [
            'label' => $request->isTask() ? ($checklist->find($request->key)->label ?? $request->key) : (string) __('partners.task.fields.'.$request->key),
            'note' => $request->note,
        ])->all());
    }

    /**
     * The reviewer's message with the last request for changes, if they wrote one.
     */
    private function changesMessage(Partner $partner): ?string
    {
        if ($partner->status !== PartnerStatus::ChangesRequested) {
            return null;
        }
        $message = PartnerReview::query()->where('partner_id', $partner->id)->where('decision', ReviewDecision::ChangesRequested)
            ->orderByDesc('round')->value('message');

        return is_string($message) && $message !== '' ? $message : null;
    }

    /**
     * @return array{reason: string, message: string, date: string, open: bool}|null
     */
    private function rejection(Partner $partner): ?array
    {
        if ($partner->status !== PartnerStatus::Rejected) {
            return null;
        }
        $round = PartnerReview::query()->where('partner_id', $partner->id)->where('decision', ReviewDecision::Rejected)
            ->orderByDesc('round')->first();

        return [
            'reason' => $round?->reason?->label() ?? '',
            'message' => $round->message ?? '',
            'date' => $partner->reapply_after?->translatedFormat('j F Y') ?? '',
            'open' => StartAgain::open($partner),
        ];
    }

    /**
     * The heading is "Get ready to go live" while the partner is still setting up.
     */
    private function showsChecklistTitle(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Partner && $tenant->isEditable();
    }

    private function partner(): Partner
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        return $tenant;
    }
}

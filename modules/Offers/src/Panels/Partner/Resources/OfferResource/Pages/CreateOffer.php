<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Partner\Resources\OfferResource\Pages;

use Filament\Forms\Components\Radio;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Modules\Offers\Actions\CreateOffer as CreateOfferAction;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Offers\Support\OfferTemplates;

/**
 * "Create a deal" (S5.12): choose a template, then the builder opens on the new draft.
 *
 * @property-read Schema $form
 */
final class CreateOffer extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.portal.create';

    protected static string $resource = OfferResource::class;

    protected string $view = 'offers::panels.partner.create';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        return OfferResource::mayManage();
    }

    public function mount(): void
    {
        abort_unless(OfferResource::mayManage(), 403);
        $this->form->fill(['template' => OfferTemplates::BLANK]);
    }

    public function getTitle(): string
    {
        return __('offers.portal.create');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('template')->label(__('offers.builder.template'))->required()->options(OfferTemplates::options()),
        ])->statePath('data');
    }

    public function create(): void
    {
        $template = is_string($this->data['template'] ?? null) && array_key_exists($this->data['template'], OfferTemplates::ALL)
            ? $this->data['template'] : OfferTemplates::BLANK;
        try {
            $offer = app(CreateOfferAction::class)->handle(OfferResource::actor(), OfferResource::tenant(), $template);
        } catch (AuthorizationException) {
            abort(403);
        }
        $this->redirect(OfferResource::getUrl('build', ['record' => $offer]));
    }
}

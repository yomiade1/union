<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Policies\PartnerPolicy;

/**
 * Edit details (S4.24, PARTNERS §14): staff with partners.partners.manage fill
 * in what they know about a partner our team set up while it is a draft: the
 * business details and the owner. Each field is saved through
 * SaveBusinessField, so the tasks it completes show "Our team filled this
 * in". The CAC and tax numbers, documents, the bank account and the agreement
 * stay with the partner. Anything else is 403.
 *
 * @property-read Schema $form
 */
final class EditPartnerDetails extends Page
{
    use InteractsWithRecord;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.partner_view';

    /** The fields staff may fill in. */
    public const array FIELDS = [PartnerField::LegalName, PartnerField::TradingName, PartnerField::Website, PartnerField::OwnerName, PartnerField::OwnerRole];

    protected static string $resource = PartnerResource::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(self::mayEdit($this->partner()), 403);

        $state = [];
        foreach (self::FIELDS as $field) {
            $state[$field->value] = $this->partner()->getAttribute($field->value);
        }
        $this->form->fill($state);
    }

    public static function mayEdit(Partner $partner): bool
    {
        $user = auth()->user();

        return $user instanceof User && PartnerResource::may(PartnerPolicy::VIEW)
            && SaveBusinessField::staffMay($user, $partner);
    }

    /**
     * The resource's class, so the 44 px rules for Partners pages apply here too.
     *
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return ['fi-resource-partners'];
    }

    public function getTitle(): string
    {
        return __('partners.admin.partners.edit_details', ['name' => $this->partner()->trading_name]);
    }

    public function form(Schema $schema): Schema
    {
        $roles = [];
        foreach (SaveBusinessField::OWNER_ROLES as $role) {
            $roles[$role] = __('partners.task.roles.'.$role);
        }

        return $schema->statePath('data')->components([
            Section::make(__('partners.admin.partners.details'))->key('details')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make(PartnerField::LegalName->value)->label(__('partners.admin.partners.fields.legal_name'))->maxLength(200),
                TextInput::make(PartnerField::TradingName->value)->label(__('partners.admin.partners.fields.business_name'))->required()->maxLength(150),
                TextInput::make(PartnerField::Website->value)->label(__('partners.admin.partners.fields.website'))->url()->maxLength(200),
                TextInput::make(PartnerField::OwnerName->value)->label(__('partners.admin.partners.fields.owner_name'))->maxLength(150),
                Select::make(PartnerField::OwnerRole->value)->label(__('partners.admin.partners.fields.owner_role'))->native()
                    ->placeholder(__('partners.admin.partners.choose'))->options($roles),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('partners.admin.partners.save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $partner = $this->partner();
        abort_unless(self::mayEdit($partner), 403);
        $state = $this->form->getState();

        try {
            foreach (self::FIELDS as $field) {
                $value = $state[$field->value] ?? null;
                $value = is_scalar($value) ? (string) $value : null;
                if ($partner->getAttribute($field->value) !== ($value === '' ? null : $value)) {
                    app(SaveBusinessField::class)->handle(PartnerResource::actor(), $partner, $field, $value);
                }
            }
        } catch (AuthorizationException|LogicException) {
            abort(403);
        } catch (ValidationException $e) {
            throw PartnerResource::onForm($e);
        }

        Notification::make()->success()->title(__('partners.admin.partners.saved'))->send();
        $this->redirect(PartnerResource::getUrl('view', ['record' => $partner]));
    }

    private function partner(): Partner
    {
        $record = $this->getRecord();
        if (! $record instanceof Partner) {
            throw new LogicException('Expected a partner.');
        }

        return $record;
    }
}

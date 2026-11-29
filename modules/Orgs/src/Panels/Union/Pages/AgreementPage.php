<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Union\Pages;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\AcceptUnionAgreement;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * The union agreement (ORG-02; placeholder text until M4). Until the union
 * accepts it, every portal page sends people here (EnsureUnionAgreementAccepted).
 * People with orgs.agreement.accept at the union sign it by typing their name;
 * everyone else sees that an admin of the union has to.
 *
 * @property-read Schema $form
 */
final class AgreementPage extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'orgs.union.agreement';

    protected static ?string $slug = 'agreement';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Organisation && OrgAccess::allows($user, OrgAccess::PORTAL_ACCESS, $tenant);
    }

    public function mount(): void
    {
        $this->form->fill(['signed_name' => '', 'confirm' => false]);
    }

    public function getTitle(): string
    {
        return __('orgs.agreement.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('signed_name')->label(__('orgs.agreement.name'))
                    ->required()->maxLength(120)->autocomplete('name')
                    ->validationMessages(['required' => __('orgs.agreement.errors.name')]),
                Checkbox::make('confirm')->label(__('orgs.agreement.confirm', ['union' => $this->union()->name]))
                    ->accepted()
                    ->validationMessages(['accepted' => __('orgs.agreement.errors.confirm')]),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        $summary = setting('orgs.union_agreement.summary');

        $agreement = Section::make()->schema([
            Text::make(is_string($summary) && trim($summary) !== '' ? $summary : __('orgs.agreement.placeholder')),
            Text::make(__('orgs.agreement.version', ['version' => AcceptUnionAgreement::version()]))->color('gray'),
        ]);

        if (! $this->mayAccept()) {
            return $schema->components([
                $agreement,
                Text::make(__('orgs.agreement.waiting', ['union' => $this->union()->name])),
            ]);
        }

        return $schema->components([
            $agreement,
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('accept')
                ->footer([
                    Actions::make([
                        Action::make('accept')->label(__('orgs.agreement.button'))->submit('accept'),
                    ]),
                ]),
        ]);
    }

    public function accept(): void
    {
        abort_unless($this->mayAccept(), 403);

        /** @var array{signed_name: string, confirm: bool} $data */
        $data = $this->form->getState();
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        app(AcceptUnionAgreement::class)->handle($user, $this->union(), $data['signed_name']);

        Notification::make()->success()->title(__('orgs.agreement.accepted', ['union' => $this->union()->name]))->send();
        $this->redirect(Dashboard::getUrl());
    }

    private function mayAccept(): bool
    {
        $user = auth()->user();

        return $user instanceof User && OrgAccess::allows($user, AcceptUnionAgreement::PERMISSION, $this->union());
    }

    /**
     * The union whose agreement this is: the current organisation's union.
     */
    private function union(): Organisation
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Organisation, 404);

        $union = $tenant->union();
        abort_unless($union instanceof Organisation, 404);

        return $union;
    }
}

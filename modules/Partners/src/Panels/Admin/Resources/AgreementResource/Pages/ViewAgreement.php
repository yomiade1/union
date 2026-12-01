<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Agreements\AgreementText;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource;

/**
 * One agreement version as partners will read it (S4.22): the summary, the
 * full terms and "what changed", rendered by AgreementText, per language.
 * Drafts have Edit and Publish; publishing asks first and says what follows.
 */
final class ViewAgreement extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.agreements';

    protected static string $resource = AgreementResource::class;

    public function getTitle(): string
    {
        return __('partners.agreements.view_title', ['version' => $this->agreement()->version]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.admin.agreement')->viewData(fn (): array => $this->viewData()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->visible(fn (): bool => ! $this->agreement()->isPublished()),
            Action::make('publish')->label(__('partners.agreements.publish'))
                ->visible(fn (): bool => ! $this->agreement()->isPublished())
                ->requiresConfirmation()
                ->modalHeading(__('partners.agreements.publish'))
                ->modalDescription(fn (): string => $this->publishNote())
                ->modalSubmitActionLabel(__('partners.agreements.publish'))
                ->action(function (): void {
                    try {
                        app(PublishAgreement::class)->handle(AgreementResource::actor(), $this->agreement());
                    } catch (AuthorizationException) {
                        abort(403);
                    } catch (LogicException) {
                        return;
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

                        return;
                    }
                    $this->getRecord()->refresh();
                    Notification::make()->success()
                        ->title(__('partners.agreements.published', ['version' => $this->agreement()->version]))->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $agreement = $this->agreement();
        $languages = [];
        foreach (array_keys($agreement->summary + $agreement->body + $agreement->changes) as $locale) {
            $languages[$locale] = [
                'name' => (string) __('core.locales.'.$locale),
                'summary' => AgreementText::render($agreement->summary[$locale] ?? ''),
                'body' => AgreementText::render($agreement->body[$locale] ?? ''),
                'changes' => AgreementText::render($agreement->changes[$locale] ?? ''),
            ];
        }

        return [
            'agreement' => $agreement,
            'status' => AgreementResource::status($agreement),
            'effective' => AgreementResource::lagos($agreement->effective_at),
            'languages' => $languages,
        ];
    }

    private function publishNote(): string
    {
        $agreement = $this->agreement();
        $date = $agreement->effective_at->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y');

        return app(Agreements::class)->signedEarlier($agreement->type, $agreement)
            ? (string) __('partners.agreements.publish_confirm', ['version' => $agreement->version, 'date' => $date])
            : (string) __('partners.agreements.publish_confirm_first', ['version' => $agreement->version]);
    }

    private function agreement(): Agreement
    {
        $record = $this->getRecord();
        if (! $record instanceof Agreement) {
            throw new LogicException('Expected an agreement.');
        }

        return $record;
    }
}

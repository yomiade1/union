<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\BrandResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Partners\Actions\DeleteBrand;
use Modules\Partners\Actions\MakePrimaryBrand;
use Modules\Partners\Actions\UploadBrandLogo;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Modules\Partners\Support\DocumentFile;

/**
 * One brand: the form (name, description per language, categories), the logo
 * section (a native multipart form posted to BrandLogoController, ADR-033) and
 * the actions "Make primary" and "Delete" (not for the primary brand).
 */
final class EditBrand extends EditRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.brand_edit';

    protected static string $resource = BrandResource::class;

    public function getTitle(): string
    {
        return $this->brand()->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.partner.brand-logo')->viewData(fn (): array => $this->logoData()),
            $this->getFormContentComponent(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('makePrimary')->label(__('partners.brands.make_primary'))->color('gray')
                ->visible(fn (): bool => ! $this->brand()->is_primary)
                ->action(function (): void {
                    $this->run(fn () => app(MakePrimaryBrand::class)->handle(BrandResource::actor(), $this->brand()));
                    $this->brand()->refresh();
                    Notification::make()->success()->title(__('partners.brands.made_primary'))->send();
                }),
            Action::make('delete')->label(__('partners.brands.delete'))->color('danger')
                ->visible(fn (): bool => ! $this->brand()->is_primary)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => __('partners.brands.delete_confirm', ['name' => $this->brand()->name]))
                ->modalDescription(__('partners.brands.delete_note'))
                ->modalSubmitActionLabel(__('partners.brands.delete'))
                ->action(function (): void {
                    if ($this->run(fn () => app(DeleteBrand::class)->handle(BrandResource::actor(), $this->brand()))) {
                        Notification::make()->success()->title(__('partners.brands.deleted'))->send();
                        $this->redirect(BrandResource::getUrl('index'));
                    }
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return BrandResource::formState($this->brand());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof PartnerBrand) {
            throw new LogicException('Expected a brand.');
        }

        return BrandResource::save($record, $data);
    }

    /**
     * What the logo section shows.
     *
     * @return array<string, mixed>
     */
    private function logoData(): array
    {
        $brand = $this->brand();
        $bag = session('errors');

        return [
            'name' => $brand->name,
            'initials' => BrandResource::initials($brand->name),
            'url' => BrandResource::logoUrl($brand),
            'action' => route('filament.partner.partners.brands.logo', ['tenant' => BrandResource::tenant()->ulid, 'brand' => $brand->ulid]),
            'accept' => DocumentFile::accept(['jpeg', 'png', 'webp']),
            'mb' => UploadBrandLogo::maxMb(),
            'problems' => $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag,
        ];
    }

    /**
     * Runs a brand action, telling the person when it was refused.
     *
     * @param  callable(): mixed  $action
     */
    private function run(callable $action): bool
    {
        try {
            $action();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

            return false;
        } catch (LogicException) {
            Notification::make()->danger()->title(__('partners.brands.errors.primary'))->send();

            return false;
        }

        return true;
    }

    private function brand(): PartnerBrand
    {
        $record = $this->getRecord();
        if (! $record instanceof PartnerBrand) {
            throw new LogicException('Expected a brand.');
        }

        return $record;
    }
}

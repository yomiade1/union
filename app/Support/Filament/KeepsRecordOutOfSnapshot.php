<?php

declare(strict_types=1);

namespace App\Support\Filament;

use Filament\Forms\Components\Field;
use Filament\Resources\Pages\ViewRecord;

/**
 * Filament's View and Edit record pages fill their form with every attribute of
 * the record, and the form state travels to the browser in the Livewire
 * snapshot whether a field shows it or not (tax numbers, contact details,
 * hashes). With this trait a page keeps only what it renders: a view page keeps
 * nothing (ours show infolists or their own views), an edit page keeps the
 * top-level keys of its form fields. mutateFormDataBeforeFill() still runs
 * first. Every ViewRecord and EditRecord page uses it (RecordSnapshotTest).
 */
trait KeepsRecordOutOfSnapshot
{
    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $this->form->fill($this->mutateFormDataBeforeFill($this->getRecord()->attributesToArray()));
        $this->data = $this->onlyFormFields($this->data ?? []);

        $this->callHook('afterFill');
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function onlyFormFields(array $state): array
    {
        if (is_a($this, ViewRecord::class)) {
            return [];
        }

        $prefix = $this->form->getStatePath().'.';
        $keep = [];
        foreach ($this->form->getFlatFields(withHidden: true) as $field) {
            if (! $field instanceof Field) {
                continue;
            }
            $path = (string) $field->getStatePath();
            if (str_starts_with($path, $prefix)) {
                $keep[explode('.', substr($path, strlen($prefix)))[0]] = true;
            }
        }

        return array_intersect_key($state, $keep);
    }
}

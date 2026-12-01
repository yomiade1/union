<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\MemberListResource\Pages;

use Closure;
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
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Members\Actions\MapMemberList as MapMemberListAction;
use Modules\Members\Enums\ListField;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Lists\ColumnGuesser;
use Modules\Members\Lists\ListMapping;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource;

/**
 * Column mapping (UNI-03): the first 5 rows (escaped) and one native select per
 * list field, guessed from the header row. Staff number and surname are needed
 * and a column can be used once. Process list saves the mapping and starts
 * ProcessMemberList. Only an `uploaded` list can be mapped.
 *
 * @property-read Schema $form
 */
final class MapMemberList extends Page
{
    use InteractsWithRecord;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.lists.map';

    public const int PREVIEW_ROWS = 5;

    protected static string $resource = MemberListResource::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{headers: list<string>, rows: list<list<string>>}|null */
    private ?array $preview = null;

    public static function canAccess(array $parameters = []): bool
    {
        return MemberListResource::mayManage();
    }

    public function mount(int|string $record): void
    {
        abort_unless(self::canAccess(), 403);
        $this->record = $this->resolveRecord($record);
        abort_unless(MemberListResource::actor()->can('manage', $this->memberList()), 403);

        if ($this->memberList()->status !== MemberListStatus::Uploaded) {
            $this->redirect(ListMemberLists::getUrl());

            return;
        }

        $guesses = $this->memberList()->has_header ? ColumnGuesser::guess($this->preview()['headers']) : [];
        $fill = ['retired_value' => ListMapping::DEFAULT_RETIRED];
        foreach (ListField::cases() as $field) {
            $guess = $guesses[$field->value] ?? null;
            $fill[$field->value] = $guess === null ? null : (string) $guess;
        }
        $this->form->fill($fill);
    }

    public function getTitle(): string
    {
        return __('members.lists.map_title');
    }

    public function getSubheading(): string
    {
        return $this->memberList()->file_name;
    }

    public function form(Schema $schema): Schema
    {
        $options = $this->columnOptions();
        $fields = [];
        $earlier = [];

        foreach (ListField::cases() as $field) {
            $select = Select::make($field->value)->label($field->label())->native()
                ->options($options)
                ->placeholder(__('members.lists.column_none'))
                ->rule(fn (): Closure => $this->usedOnce($earlier))
                ->validationMessages(['required' => __('members.lists.errors.field_required', ['field' => mb_strtolower($field->label())])]);
            if ($field->required()) {
                $select->required();
            }
            if ($field === ListField::Status) {
                $select->helperText(__('members.lists.status_help'));
            }
            $fields[] = $select;
            $earlier[] = $field->value;
        }

        $fields[] = TextInput::make('retired_value')->label(__('members.lists.retired_value'))
            ->maxLength(40)->default(ListMapping::DEFAULT_RETIRED);

        return $schema->components($fields)->statePath('data')->columns(2);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('members::panels.union.list-preview')->viewData([
                'headers' => $this->columnLabels(),
                'rows' => $this->previewRows(),
            ]),
            Section::make(__('members.lists.columns_title'))
                ->description(__('members.lists.columns_help'))
                ->schema([
                    Form::make([EmbeddedSchema::make('form')])
                        ->id('form')
                        ->livewireSubmitHandler('process')
                        ->footer([
                            Actions::make([
                                Action::make('process')->label(__('members.lists.process_button'))->submit('process'),
                            ]),
                        ]),
                ]),
        ]);
    }

    public function process(): void
    {
        /** @var array<string, mixed> $data */
        $data = $this->form->getState();

        try {
            app(MapMemberListAction::class)->handle(MemberListResource::actor(), $this->memberList(), ListMapping::fromArray($data));
        } catch (LogicException) {
            $this->redirect(ListMemberLists::getUrl());

            return;
        }

        Notification::make()->success()->title(__('members.lists.processing'))->send();
        $this->redirect(ListMemberLists::getUrl());
    }

    /**
     * A rule for one select: its column must not already be chosen by an earlier field.
     *
     * @param  list<string>  $earlier
     */
    private function usedOnce(array $earlier): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($earlier): void {
            if ($value === null || $value === '') {
                return;
            }
            foreach ($earlier as $other) {
                $chosen = $this->data[$other] ?? null;
                if ($chosen !== null && $chosen !== '' && (string) $chosen === (string) $value) {
                    $fail(__('members.lists.errors.same_column'));

                    return;
                }
            }
        };
    }

    /**
     * @return array<int, string> column index => header (or "Column n"); the select sends the index back as a string
     */
    private function columnOptions(): array
    {
        return $this->columnLabels();
    }

    /**
     * @return list<string>
     */
    private function columnLabels(): array
    {
        $preview = $this->preview();
        $count = max(count($preview['headers']), ...array_map('count', $preview['rows'] === [] ? [[]] : $preview['rows']));
        $labels = [];
        for ($i = 0; $i < $count; $i++) {
            $header = $this->memberList()->has_header ? ($preview['headers'][$i] ?? '') : '';
            $labels[] = $header !== '' ? $header : __('members.lists.column_n', ['n' => $i + 1]);
        }

        return $labels;
    }

    /**
     * @return list<list<string>>
     */
    private function previewRows(): array
    {
        $preview = $this->preview();

        if ($this->memberList()->has_header) {
            return $preview['rows'];
        }

        return array_slice([$preview['headers'], ...$preview['rows']], 0, self::PREVIEW_ROWS);
    }

    /**
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    private function preview(): array
    {
        if ($this->preview !== null) {
            return $this->preview;
        }

        $list = $this->memberList();
        $media = $list->media;

        try {
            if (! $media instanceof Media) {
                throw new UnreadableTable('No file.');
            }

            return $this->preview = $list->format->reader()->preview(Storage::disk($media->disk)->path($media->path), self::PREVIEW_ROWS);
        } catch (UnreadableTable) {
            return $this->preview = ['headers' => [], 'rows' => []];
        }
    }

    private function memberList(): MemberList
    {
        $record = $this->getRecord();
        if (! $record instanceof MemberList) {
            throw new LogicException('Expected a member list.');
        }

        return $record;
    }
}

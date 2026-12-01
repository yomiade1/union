<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use InvalidArgumentException;
use Modules\Core\Tabular\CsvReader;
use Modules\Partners\Enums\LocationField;

/**
 * Which column (0-based) of an import file holds each location detail
 * (S4.21). Name, address and state are needed; a column is used once.
 */
final readonly class LocationMapping
{
    /** @var array<string, int|null> field value => column, every field of LocationField in order */
    public array $columns;

    /**
     * @param  array<array-key, mixed>  $columns  field value => column index (int or digits) or null
     *
     * @throws InvalidArgumentException naming the field (a needed one missing, out of range, used twice or unknown)
     */
    public function __construct(array $columns)
    {
        foreach (array_keys($columns) as $key) {
            if (LocationField::tryFrom((string) $key) === null) {
                throw new InvalidArgumentException("Unknown field [{$key}].");
            }
        }

        $out = [];
        $used = [];
        foreach (LocationField::cases() as $field) {
            $value = $columns[$field->value] ?? null;
            $column = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
            if ($value !== null && $value !== '' && $column === null) {
                throw new InvalidArgumentException("The column for [{$field->value}] is not a number.");
            }
            if ($column === null && $field->required()) {
                throw new InvalidArgumentException("No column for [{$field->value}].");
            }
            if ($column !== null && ($column < 0 || $column >= CsvReader::MAX_COLUMNS)) {
                throw new InvalidArgumentException("The column for [{$field->value}] is out of range.");
            }
            if ($column !== null && isset($used[$column])) {
                throw new InvalidArgumentException("The column for [{$field->value}] is used twice.");
            }
            if ($column !== null) {
                $used[$column] = true;
            }
            $out[$field->value] = $column;
        }

        $this->columns = $out;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * @return array<string, int|null>
     */
    public function toArray(): array
    {
        return $this->columns;
    }

    public function column(LocationField $field): ?int
    {
        return $this->columns[$field->value];
    }

    /**
     * The mapped cells of a row by field; null for a field with no column.
     *
     * @param  list<string>  $row
     * @return array<string, string|null>
     */
    public function cells(array $row): array
    {
        $cells = [];
        foreach ($this->columns as $field => $column) {
            $cells[$field] = $column === null ? null : ($row[$column] ?? '');
        }

        return $cells;
    }
}

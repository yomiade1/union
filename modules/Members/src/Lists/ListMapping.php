<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use InvalidArgumentException;
use Modules\Core\Tabular\CsvReader;

/**
 * Which column (0-based) holds each list field, and the status value that marks
 * a row retired. Staff number and surname are needed; a column is used once.
 */
final readonly class ListMapping
{
    public const string DEFAULT_RETIRED = 'retired';

    public string $retiredValue;

    public function __construct(
        public int $staffNo,
        public int $surname,
        public ?int $firstName = null,
        public ?int $branch = null,
        public ?int $status = null,
        string $retiredValue = self::DEFAULT_RETIRED,
    ) {
        $columns = array_values(array_filter([$staffNo, $surname, $firstName, $branch, $status], fn (?int $c): bool => $c !== null));
        foreach ($columns as $column) {
            if ($column < 0 || $column >= CsvReader::MAX_COLUMNS) {
                throw new InvalidArgumentException('A mapped column is out of range.');
            }
        }
        if (count($columns) !== count(array_unique($columns))) {
            throw new InvalidArgumentException('Each column can be used once.');
        }

        $retiredValue = trim($retiredValue);
        $this->retiredValue = mb_substr($retiredValue === '' ? self::DEFAULT_RETIRED : $retiredValue, 0, 40);
    }

    /**
     * @return array{staff_no: int, surname: int, first_name: int|null, branch: int|null, status: int|null, retired_value: string}
     */
    public function toArray(): array
    {
        return [
            'staff_no' => $this->staffNo,
            'surname' => $this->surname,
            'first_name' => $this->firstName,
            'branch' => $this->branch,
            'status' => $this->status,
            'retired_value' => $this->retiredValue,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $int = fn (string $key): ?int => isset($data[$key]) && is_numeric($data[$key]) ? (int) $data[$key] : null;

        return new self(
            staffNo: $int('staff_no') ?? throw new InvalidArgumentException('No staff number column.'),
            surname: $int('surname') ?? throw new InvalidArgumentException('No surname column.'),
            firstName: $int('first_name'),
            branch: $int('branch'),
            status: $int('status'),
            retiredValue: is_string($data['retired_value'] ?? null) ? $data['retired_value'] : self::DEFAULT_RETIRED,
        );
    }

    /**
     * The mapped cells of a row, by field (as typed; a missing cell is empty).
     *
     * @param  list<string>  $row
     * @return array<string, string>
     */
    public function cells(array $row): array
    {
        $cells = [];
        foreach (['staff_no' => $this->staffNo, 'surname' => $this->surname, 'first_name' => $this->firstName, 'branch' => $this->branch, 'status' => $this->status] as $field => $column) {
            if ($column !== null) {
                $cells[$field] = $row[$column] ?? '';
            }
        }

        return $cells;
    }
}

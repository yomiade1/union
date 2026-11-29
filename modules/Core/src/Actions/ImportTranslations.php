<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Core\Translation\Catalogue;
use Modules\Core\Translation\ImportFailed;
use Modules\Core\Translation\InvalidTranslation;
use Modules\Identity\Models\User;
use SplTempFileObject;

/**
 * Reads a translators' CSV (`key,locale,value,status`). Every row is checked first
 * (key exists in English, placeholders match); one bad row stops the whole file.
 * Rows with an empty value, the `missing` status or no change are skipped.
 */
final readonly class ImportTranslations
{
    public function __construct(
        private SaveTranslation $save,
        private Catalogue $catalogue,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @return array{saved: int, skipped: int}
     *
     * @throws AuthorizationException
     * @throws ImportFailed
     */
    public function handle(User $actor, string $csv): array
    {
        if (! $actor->can('core.translations.manage')) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        [$rows, $errors] = $this->parse($csv);
        $current = [];
        $changes = [];
        $skipped = 0;

        foreach ($rows as $line => $row) {
            if ($row['value'] === '' || $row['status'] === 'missing') {
                $skipped++;

                continue;
            }
            try {
                $this->save->check($row['locale'], $row['key'], $row['value'], $row['status']);
            } catch (InvalidTranslation $e) {
                $errors[] = (string) __('core.translations.import.row_error', ['row' => $line, 'message' => $e->getMessage()]);

                continue;
            }

            $current[$row['locale']] ??= $this->catalogue->rows($row['locale']);
            $now = $current[$row['locale']][$row['key']];
            if ($now['value'] === $row['value'] && $now['status'] === $row['status']) {
                $skipped++;

                continue;
            }
            $changes[] = $row;
        }

        if ($errors !== []) {
            throw new ImportFailed($errors);
        }

        $this->db->connection()->transaction(function () use ($actor, $changes): void {
            foreach ($changes as $row) {
                $this->save->write($actor, $row['locale'], $row['key'], $row['value'], $row['status']);
            }
        });
        foreach ($changes as $row) {
            $this->save->forget($row['locale'], $row['key']);
        }

        return ['saved' => count($changes), 'skipped' => $skipped];
    }

    /**
     * @return array{0: array<int, array{key: string, locale: string, value: string, status: string}>, 1: list<string>}
     */
    private function parse(string $csv): array
    {
        $file = new SplTempFileObject;
        $file->fwrite(ltrim($csv, "\u{FEFF}"));
        $file->rewind();
        $file->setFlags(SplTempFileObject::READ_CSV | SplTempFileObject::SKIP_EMPTY | SplTempFileObject::READ_AHEAD);
        $file->setCsvControl(',', '"', '');

        $rows = [];
        $errors = [];
        $header = null;
        $line = 0;
        foreach ($file as $fields) {
            $line++;
            if (! is_array($fields) || $fields === [null]) {
                continue;
            }
            $fields = array_map(fn (mixed $field): string => (string) $field, $fields);
            if ($header === null) {
                $header = array_map(trim(...), $fields);
                if (array_diff(ExportTranslations::COLUMNS, $header) !== []) {
                    throw new ImportFailed([(string) __('core.translations.import.bad_header', ['columns' => implode(',', ExportTranslations::COLUMNS)])]);
                }

                continue;
            }
            if (count($fields) !== count($header)) {
                $errors[] = (string) __('core.translations.import.row_error', ['row' => $line, 'message' => __('core.translations.import.bad_row')]);

                continue;
            }
            $row = array_combine($header, $fields);
            $rows[$line] = [
                'key' => trim($row['key']),
                'locale' => trim($row['locale']),
                'value' => $row['value'],
                'status' => trim($row['status']) === '' ? 'draft' : trim($row['status']),
            ];
        }

        if ($header === null) {
            throw new ImportFailed([(string) __('core.translations.import.empty')]);
        }

        return [$rows, $errors];
    }
}

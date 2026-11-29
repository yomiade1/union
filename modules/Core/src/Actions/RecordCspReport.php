<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Psr\Log\LoggerInterface;

/**
 * Keeps a browser's Content-Security-Policy violation report. Logged as a
 * warning until error groups exist (S1.14). Query strings and fragments are
 * dropped from URLs, because they can hold personal data.
 */
final readonly class RecordCspReport
{
    /** Report fields kept, from the report-uri (csp-report) and Reporting API (body) formats. */
    private const array FIELDS = [
        'document_uri' => ['document-uri', 'documentURL'],
        'blocked_uri' => ['blocked-uri', 'blockedURL'],
        'violated_directive' => ['violated-directive', 'effectiveDirective'],
        'effective_directive' => ['effective-directive', 'effectiveDirective'],
        'disposition' => ['disposition', 'disposition'],
        'source_file' => ['source-file', 'sourceFile'],
        'line_number' => ['line-number', 'lineNumber'],
    ];

    private const array URL_FIELDS = ['document_uri', 'blocked_uri', 'source_file'];

    public function __construct(private LoggerInterface $log) {}

    /**
     * @param  array<mixed>  $payload  the decoded request body
     */
    public function handle(array $payload): void
    {
        $report = $payload['csp-report'] ?? $payload['body'] ?? (array_is_list($payload) ? ($payload[0]['body'] ?? null) : null);
        if (! is_array($report)) {
            return;
        }

        $context = [];
        foreach (self::FIELDS as $field => [$legacy, $modern]) {
            $value = $report[$legacy] ?? $report[$modern] ?? null;
            if (is_int($value) || (is_string($value) && $value !== '')) {
                $context[$field] = in_array($field, self::URL_FIELDS, true) && is_string($value)
                    ? self::withoutQuery($value)
                    : (is_string($value) ? mb_substr($value, 0, 300) : $value);
            }
        }

        $this->log->warning('csp.violation', $context);
    }

    private static function withoutQuery(string $url): string
    {
        return mb_substr((string) preg_replace('/[?#].*$/s', '', $url), 0, 300);
    }
}

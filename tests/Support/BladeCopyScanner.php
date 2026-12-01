<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Finds user-facing text typed straight into Blade views: text between tags, and
 * attribute values outside the allowlist, that hold two or more letters once Blade
 * echoes, directives, comments, scripts and styles are taken out. Copy belongs in
 * lang files (`__()`, `@lang`).
 */
final class BladeCopyScanner
{
    /** Attributes whose values are never shown to people. */
    public const array IGNORED_ATTRIBUTES = [
        'class', 'id', 'name', 'type', 'href', 'src', 'aria-hidden',
        // Not copy either: markup plumbing and component props that take a token.
        'for', 'rel', 'role', 'method', 'action', 'target', 'lang', 'dir', 'charset', 'content', 'http-equiv',
        'nonce', 'style', 'viewbox', 'xmlns', 'xmlns:xlink', 'xlink:href', 'fill', 'stroke', 'stroke-width',
        'stroke-linecap', 'stroke-linejoin', 'd', 'points', 'transform', 'width', 'height', 'focusable', 'autocomplete',
        'inputmode', 'enctype', 'loading', 'decoding', 'media', 'sizes', 'as', 'crossorigin', 'integrity', 'slot',
        'variant', 'icon', 'size', 'tone', 'level', 'status', 'mode', 'layout', 'align', 'tag', 'element', 'wire:key',
        'tabindex', 'value', 'min', 'max', 'step', 'pattern', 'form', 'autofocus', 'required', 'disabled', 'readonly',
        'checked', 'selected', 'multiple', 'hidden', 'open', 'inert', 'aria-controls', 'aria-describedby',
        'aria-labelledby', 'aria-current', 'aria-expanded', 'aria-invalid', 'aria-live', 'aria-modal', 'aria-busy',
        'aria-pressed', 'aria-disabled', 'aria-selected', 'aria-haspopup', 'aria-atomic', 'aria-orientation', 'aria-checked',
        'spellcheck', 'translate', 'draggable', 'colspan', 'rowspan', 'scope', 'headers', 'datetime', 'cols', 'rows',
        'maxlength', 'minlength', 'accept', 'capture', 'list', 'start', 'reversed', 'download', 'referrerpolicy',
        'sandbox', 'allow', 'popover', 'popovertarget', 'popovertargetaction', 'enterkeyhint', 'gradientunits',
        'help', 'back', 'messages', 'current', 'color',
        'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'offset', 'stop-color', 'preserveaspectratio',
    ];

    /** Attribute prefixes that are never shown to people. */
    public const array IGNORED_PREFIXES = ['wire:', 'x-', 'data-', ':', '@', 'on'];

    /**
     * @param  list<string>  $directories
     * @param  list<string>  $exclude  path fragments to skip (package view copies)
     * @return list<string> "file:line: text"
     */
    public function scanDirectories(array $directories, array $exclude = []): array
    {
        $problems = [];
        foreach ($directories as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = (string) $file;
                if (! str_ends_with($path, '.blade.php')) {
                    continue;
                }
                foreach ($exclude as $fragment) {
                    if (str_contains($path, $fragment)) {
                        continue 2;
                    }
                }
                $problems = [...$problems, ...$this->scanFile($path)];
            }
        }
        sort($problems);

        return $problems;
    }

    /**
     * @return list<string>
     */
    public function scanFile(string $path): array
    {
        $source = (string) file_get_contents($path);
        $label = str_replace(base_path().'/', '', $path);
        $problems = [];
        foreach ($this->scan($source, str_contains($path, '/gallery/')) as [$line, $text]) {
            $problems[] = "{$label}:{$line}: {$text}";
        }

        return $problems;
    }

    /**
     * @return list<array{0: int, 1: string}> line and text
     */
    public function scan(string $source, bool $skipCode = false): array
    {
        $blank = static fn (array $m): string => preg_replace('/[^\n]/', ' ', $m[0]) ?? '';

        // Whole regions that hold no copy. Blanked to spaces, so offsets keep their line.
        $patterns = [
            '/\{\{--.*?--\}\}/s',
            '/<!--.*?-->/s',
            '/<!DOCTYPE[^>]*>/i',
            '/@php\b(?!\s*\().*?@endphp/s',
            '/<script\b.*?<\/script>/si',
            '/<style\b.*?<\/style>/si',
            '/@verbatim.*?@endverbatim/s',
            '/<svg\b.*?<\/svg>/si',
        ];
        if ($skipCode) {
            $patterns[] = '/<code\b.*?<\/code>/si';
        }
        foreach ($patterns as $pattern) {
            $source = preg_replace_callback($pattern, $blank, $source) ?? $source;
        }

        $source = preg_replace_callback('/\{!!.*?!!\}|\{\{.*?\}\}/s', $blank, $source) ?? $source;
        $source = $this->blankDirectives($source);

        $found = [];
        // Tags: check the attributes; the rest of the tag is not text.
        $source = preg_replace_callback('/<\/?[A-Za-z][^\s>\/]*(?:\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*)?\/?>/s', function (array $m) use (&$found, $blank): string {
            $offset = (int) $m[0][1];
            preg_match_all('/([^\s=\/>"\']+)\s*=\s*("([^"]*)"|\'([^\']*)\')/', $m[0][0], $attributes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($attributes as $attribute) {
                $name = strtolower($attribute[1][0]);
                $value = $attribute[3][0] ?? '';
                $value = $value === '' ? ($attribute[4][0] ?? '') : $value;
                if ($this->ignoredAttribute($name)) {
                    continue;
                }
                if (self::hasWords($value)) {
                    $found[] = [$offset + (int) $attribute[0][1], $name.'="'.trim($value).'"'];
                }
            }

            return $blank([$m[0][0]]);
        }, $source, flags: PREG_OFFSET_CAPTURE) ?? $source;

        // What is left between tags is text.
        preg_match_all('/[^\s][^\n]*/', $source, $texts, PREG_OFFSET_CAPTURE);
        foreach ($texts[0] as [$text, $offset]) {
            if (self::hasWords($text)) {
                $found[] = [(int) $offset, trim($text)];
            }
        }

        usort($found, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(fn (array $item): array => [substr_count($source, "\n", 0, $item[0]) + 1, $item[1]], $found);
    }

    private function ignoredAttribute(string $name): bool
    {
        if (in_array($name, self::IGNORED_ATTRIBUTES, true)) {
            return true;
        }
        foreach (self::IGNORED_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Blanks `@directive` and `@directive(...)` with balanced brackets.
     */
    private function blankDirectives(string $source): string
    {
        $out = '';
        $length = strlen($source);
        $i = 0;
        while ($i < $length) {
            if ($source[$i] === '@' && preg_match('/\G@[A-Za-z]+/', $source, $m, 0, $i) === 1 && ($i === 0 || ! preg_match('/[\w.@]/', $source[$i - 1]))) {
                $end = $i + strlen($m[0]);
                $j = $end;
                while ($j < $length && ($source[$j] === ' ' || $source[$j] === "\t")) {
                    $j++;
                }
                if ($j < $length && $source[$j] === '(') {
                    $depth = 0;
                    for (; $j < $length; $j++) {
                        if ($source[$j] === '(') {
                            $depth++;
                        } elseif ($source[$j] === ')' && --$depth === 0) {
                            $j++;
                            break;
                        }
                    }
                    $end = $j;
                }
                $out .= preg_replace('/[^\n]/', ' ', substr($source, $i, $end - $i));
                $i = $end;

                continue;
            }
            $out .= $source[$i];
            $i++;
        }

        return $out;
    }

    private static function hasWords(string $text): bool
    {
        $text = preg_replace('/&(?:[A-Za-z]+|#\d+|#x[0-9A-Fa-f]+);/', ' ', $text) ?? $text;

        return preg_match_all('/\p{L}/u', $text) >= 2;
    }
}

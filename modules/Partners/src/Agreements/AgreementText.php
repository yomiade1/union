<?php

declare(strict_types=1);

namespace Modules\Partners\Agreements;

use Illuminate\Support\HtmlString;
use Modules\Partners\Models\Agreement;

/**
 * Agreement words as plain text, shown safely (S4.22, ADR-042): everything is
 * escaped first; then a blank line starts a paragraph, lines starting "- "
 * make a list, and a line starting "## " is a heading (h3). Other line breaks
 * inside a paragraph stay as <br>. No HTML is ever taken from the text.
 */
final class AgreementText
{
    public static function render(string $text): HtmlString
    {
        $html = '';
        /** @var list<string> $paragraph */
        $paragraph = [];
        /** @var list<string> $list */
        $list = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);
            $heading = str_starts_with($line, '## ');
            $item = str_starts_with($line, '- ');
            // A blank line, a heading or a change between list and paragraph closes what is open.
            if ($line === '' || $heading || ($item && $paragraph !== []) || (! $item && $list !== [])) {
                $html .= self::close($paragraph, $list);
                $paragraph = [];
                $list = [];
            }
            if ($line === '') {
                continue;
            }
            if ($heading) {
                $html .= '<h3>'.self::escape(substr($line, 3)).'</h3>';
            } elseif ($item) {
                $list[] = self::escape(substr($line, 2));
            } else {
                $paragraph[] = self::escape($line);
            }
        }

        return new HtmlString($html.self::close($paragraph, $list));
    }

    public static function summaryFor(Agreement $agreement, string $locale): string
    {
        return self::pick($agreement->summary, $locale);
    }

    public static function bodyFor(Agreement $agreement, string $locale): string
    {
        return self::pick($agreement->body, $locale);
    }

    public static function changesFor(Agreement $agreement, string $locale): string
    {
        return self::pick($agreement->changes, $locale);
    }

    /**
     * @param  array<array-key, mixed>  $texts  locale => text
     */
    private static function pick(array $texts, string $locale): string
    {
        $text = $texts[$locale] ?? null;
        if (is_string($text) && trim($text) !== '') {
            return $text;
        }
        $english = $texts['en'] ?? '';

        return is_string($english) ? $english : '';
    }

    /**
     * @param  list<string>  $paragraph  escaped lines
     * @param  list<string>  $list  escaped items
     */
    private static function close(array $paragraph, array $list): string
    {
        $html = $paragraph === [] ? '' : '<p>'.implode('<br>', $paragraph).'</p>';

        return $html.($list === [] ? '' : '<ul><li>'.implode('</li><li>', $list).'</li></ul>');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars(trim($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

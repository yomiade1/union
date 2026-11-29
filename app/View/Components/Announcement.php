<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The owner's announcement banner (core.announcement.*), on every layout.
 */
final class Announcement extends Component
{
    private const array LEVELS = ['info', 'warning', 'danger'];

    public function shouldRender(): bool
    {
        return setting('core.announcement.enabled') === true && $this->text() !== '';
    }

    public function render(): View
    {
        $level = setting('core.announcement.level');

        return view('components.announcement', [
            'text' => $this->text(),
            'level' => in_array($level, self::LEVELS, true) ? $level : 'info',
        ]);
    }

    private function text(): string
    {
        $text = setting('core.announcement.text');

        return is_string($text) ? trim($text) : '';
    }
}

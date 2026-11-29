<?php

declare(strict_types=1);

namespace Modules\Members\Support;

/**
 * The member app's five tabs, in order, with the prototype's icons. The third
 * (Card) is drawn as the raised centre tab by x-ui.tab-bar.
 */
final class MemberTabs
{
    /** key => [route, icon] */
    private const array TABS = [
        'home' => ['members.home', 'home'],
        'deals' => ['members.deals', 'tag'],
        'card' => ['members.card', 'qr'],
        'wallet' => ['members.wallet', 'wallet'],
        'me' => ['members.me', 'user'],
    ];

    /**
     * @return list<array{key: string, label: string, href: string, icon: string}>
     */
    public static function items(): array
    {
        $items = [];
        foreach (self::TABS as $key => [$route, $icon]) {
            $items[] = ['key' => $key, 'label' => (string) __('members.tabs.'.$key), 'href' => route($route), 'icon' => $icon];
        }

        return $items;
    }
}

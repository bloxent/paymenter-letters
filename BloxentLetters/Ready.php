<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;

/** Letters to begin with. */
class Ready
{
    private const array ALL = ['cart' => [4, '/cart', 'cart'], 'bought' => [72, '/dashboard', null], 'silent' => [72, '/', null], 'over' => [168, '/', null], 'soon' => [48, '/invoices', null], 'late' => [24, '/invoices', null]];

    /** @return list<string> */
    public static function missing(): array
    {
        return array_values(array_diff(array_keys(self::ALL), Letter::whereNotNull('trigger')->pluck('trigger')->all()));
    }

    public static function put(): int
    {
        $missing = self::missing();
        foreach ($missing as $one) {
            [$hours, $url, $extra] = self::ALL[$one];
            Letter::create(['title' => Letter::TRIGGERS[$one], 'subject' => __("bxletters::t.r_{$one}_subject"), 'trigger' => $one, 'hours' => $hours, 'parts' => array_values(array_filter([
                ['type' => 'text', 'data' => ['text' => '<h1>'.e(__("bxletters::t.r_{$one}_subject")).'</h1><p>'.e(__("bxletters::t.r_{$one}_text")).'</p>']],
                $extra ? ['type' => $extra, 'data' => []] : null,
                ['type' => 'button', 'data' => ['label' => __("bxletters::t.r_{$one}_button"), 'url' => $url]],
            ]))]);
        }

        return count($missing);
    }
}

<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

/** Colours and corners of all letters. Put in when a letter is made, so nothing the shop has saved is touched. */
class Look
{
    private const string MARK = '/* bxletters */';

    /** @var array{on: bool, accent: ?string, ground: ?string, paper: ?string, corner: int} */
    public static array $is = ['on' => false, 'accent' => null, 'ground' => null, 'paper' => null, 'corner' => 12];

    public static function wear(): void
    {
        $has = explode(self::MARK, (string) config('settings.mail_css'), 2)[0];
        // Paymenter keeps them as a collection. Setting one key inside it by its path would throw all others away.
        config(['settings' => collect(config('settings'))->put('mail_css', self::$is['on'] ? $has.self::MARK.self::css() : $has)]);
    }

    private static function css(): string
    {
        [$accent, $ground, $paper] = [self::rgb(self::$is['accent']) ?? [37, 99, 235], self::rgb(self::$is['ground']) ?? [238, 241, 246], self::rgb(self::$is['paper']) ?? [255, 255, 255]];
        $hex = fn (array $c): string => vsprintf('#%02x%02x%02x', $c);
        $ink = self::bright($paper) > 0.4 ? '#16181d' : '#f4f5f7';
        $soft = self::bright($paper) > 0.4 ? '#565c68' : '#b4bac6';
        $foot = self::bright($ground) > 0.4 ? '#565c68' : '#b4bac6';
        // A link has to be readable on the paper; where the colour is too near to it, the ink stands in, underlined as ever.
        $link = self::contrast($accent, $paper) >= 4.5 ? $hex($accent) : $ink;
        $on = self::contrast($accent, [255, 255, 255]) >= self::contrast($accent, [16, 18, 22]) ? '#ffffff' : '#101216';
        $round = max(2, min(28, self::$is['corner']));
        $small = max(2, (int) round($round * 0.65));

        return "body,.wrapper,.body,.header,.footer{background-color:{$hex($ground)}!important}.body{border:0!important;padding:28px 0!important}.inner-body{background-color:transparent!important;border:0!important;box-shadow:none!important}.inner-body .content-cell{background-color:{$hex($paper)}!important;border-radius:{$round}px!important}.inner-body .footer .content-cell{background-color:transparent!important}"
            ."[dir=rtl] p,[dir=rtl] h1,[dir=rtl] h2,[dir=rtl] h3,[dir=rtl] ul,[dir=rtl] ol{text-align:right!important}[dir=rtl] td[align=right]{text-align:left!important}"
            .".inner-body p,.inner-body li,.inner-body h1,.inner-body h2,.inner-body h3,.inner-body td,.inner-body th{color:{$ink}!important}.inner-body a:not(.button){color:{$link}!important;text-decoration:underline!important}.inner-body .bx-soft,.inner-body .bx-soft a{color:{$soft}!important}"
            .".header a{color:".(self::bright($ground) > 0.4 ? '#16181d' : '#f4f5f7')."!important}.footer p,.footer td,.footer a{color:{$foot}!important}"
            .".button,.button-blue,.button-primary{background-color:{$hex($accent)}!important;border-color:{$hex($accent)}!important;color:{$on}!important;border-radius:{$small}px!important;box-shadow:none!important}";
    }

    /** @return array{int, int, int}|null out of #hex, rgb() or hsl() */
    public static function rgb(?string $colour): ?array
    {
        $colour = strtolower(trim((string) $colour));
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $colour, $m)) {
            return array_map(hexdec(...), str_split(strlen($m[1]) === 3 ? preg_replace('/./', '$0$0', $m[1]) : $m[1], 2));
        }
        if (preg_match('/^rgb\((\d{1,3})[, ]+(\d{1,3})[, ]+(\d{1,3})\)$/', $colour, $m)) {
            return array_map(fn (string $n): int => min(255, (int) $n), array_slice($m, 1));
        }
        if (preg_match('/^hsl\((\d{1,3}(?:\.\d+)?)[, ]+(\d{1,3}(?:\.\d+)?)%[, ]+(\d{1,3}(?:\.\d+)?)%\)$/', $colour, $m)) {
            [$h, $s, $l] = [fmod((float) $m[1], 360) / 30, min(100, (float) $m[2]) / 100, min(100, (float) $m[3]) / 100];
            $part = function (int $n) use ($h, $s, $l): int {
                $k = fmod($n + $h, 12);

                return (int) round(255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1))));
            };

            return [$part(0), $part(8), $part(4)];
        }

        return null;
    }

    private static function bright(array $c): float
    {
        [$r, $g, $b] = array_map(fn (int $n): float => ($n /= 255) <= 0.03928 ? $n / 12.92 : (($n + 0.055) / 1.055) ** 2.4, $c);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    public static function contrast(array $a, array $b): float
    {
        [$x, $y] = [self::bright($a), self::bright($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}

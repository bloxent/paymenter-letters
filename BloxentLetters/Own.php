<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use App\Models\NotificationTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentLetters\Models\Design;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;

/**
 * The letters the shop sends itself: a new bill, a server that is ready. Paymenter runs them as templates, so
 * what somebody typed is made harmless first, and only what stands in the list here is ever run.
 */
final class Own
{
    private const string BILL = "'#'.(\$invoice->number ?: \$invoice->id)";

    /** What Paymenter itself sends, and what it knows when it does. */
    public const array KNOWN = [
        'new_invoice_created' => ['about' => 'A new bill', 'words' => ['name' => '$invoice->user?->first_name', 'bill' => self::BILL, 'amount' => '$invoice->formattedTotal', 'due' => '$invoice->due_at'], 'link' => "route('invoices.show', \$invoice)", 'has' => ['rows']],
        'invoice_paid' => ['about' => 'A bill was paid', 'words' => ['name' => '$invoice->user?->first_name', 'bill' => self::BILL, 'amount' => '$invoice->formattedTotal'], 'link' => "route('invoices.show', \$invoice)", 'has' => ['rows']],
        'invoice_payment_failed' => ['about' => 'A payment did not work', 'words' => ['name' => '$invoice->user?->first_name', 'bill' => self::BILL, 'amount' => '$invoice->formattedTotal', 'due' => '$invoice->due_at'], 'link' => "route('invoices.show', \$invoice)", 'has' => ['rows']],
        'new_order_created' => ['about' => 'A new order', 'words' => ['name' => '$order->user?->first_name', 'order' => "'#'.\$order->id", 'amount' => '$total'], 'link' => "route('services')", 'has' => ['rows']],
        'new_server_created' => ['about' => 'A service is ready', 'words' => ['name' => '$service->user?->first_name', 'service' => '$service->product?->name'], 'link' => "route('services.show', \$service)", 'has' => ['told']],
        'server_suspended' => ['about' => 'A service is paused, because a bill is open', 'words' => ['name' => '$service->user?->first_name', 'service' => '$service->product?->name'], 'link' => "route('invoices')", 'has' => []],
        'server_terminated' => ['about' => 'A service is over', 'words' => ['name' => '$service->user?->first_name', 'service' => '$service->product?->name'], 'link' => "route('tickets.create')", 'has' => []],
        'service_cancellation_received' => ['about' => 'Somebody cancels', 'words' => ['name' => '$service->user?->first_name', 'service' => '$service->product?->name', 'reason' => '$cancellation->reason', 'end' => "\$cancellation->type === 'end_of_period' && \$service->expires_at ? \$service->expires_at : now()"], 'link' => "route('services.show', \$service)", 'has' => []],
        'new_ticket_message' => ['about' => 'An answer to a ticket', 'words' => ['name' => '$ticketMessage->ticket?->user?->first_name', 'ticket' => "'#'.\$ticketMessage->ticket_id", 'subject' => '$ticketMessage->ticket?->subject', 'from' => '$ticketMessage->user?->name'], 'link' => "route('tickets.show', \$ticketMessage->ticket_id)", 'has' => ['message']],
        'new_login_detected' => ['about' => 'Somebody signed in', 'words' => ['ip' => '$ip', 'device' => '$device', 'time' => '$time'], 'link' => "route('password.request')", 'has' => []],
        'email_verification' => ['about' => 'Confirm the address', 'words' => ['name' => '$user->first_name'], 'link' => '$url', 'has' => [], 'needed' => true],
        'password_reset' => ['about' => 'A new password', 'words' => ['name' => '$user->first_name'], 'link' => '$url', 'has' => [], 'needed' => true],
    ];

    private const array DAYS = ['due', 'end'];

    private const array LABELS = ['name' => 'First name', 'shop' => 'Name of the shop', 'bill' => 'Number of the bill', 'amount' => 'Sum', 'due' => 'Day the bill is due', 'order' => 'Number of the order', 'service' => 'The service', 'reason' => 'Why they leave', 'end' => 'Last day', 'ticket' => 'Number of the ticket', 'subject' => 'What the ticket is about', 'from' => 'Who answered', 'ip' => 'From which address', 'device' => 'With which device', 'time' => 'When'];

    private const array SAMPLES = ['name' => 'Mira', 'bill' => '#1042', 'amount' => '9.00', 'order' => '#318', 'service' => 'Server M', 'reason' => 'I only needed it for a month.', 'ticket' => '#27', 'subject' => 'My world does not load', 'from' => 'Jonas', 'ip' => '203.0.113.7', 'device' => 'Firefox on Windows', 'time' => '18:42'];

    private const array FIELDS = ['subject', 'body', 'in_app_title', 'in_app_body'];

    /** What the letter said before any design. */
    private static function before(NotificationTemplate $one): array
    {
        $design = Design::firstWhere('key', $one->key);

        return $design && self::isOurs($one, $design) ? $design->old : $one->only(self::FIELDS);
    }

    /** @return array{about: string, words: array<string, string>, link: ?string, has: list<string>, needed: bool} */
    public static function of(NotificationTemplate $one): array
    {
        if ($known = self::KNOWN[$one->key] ?? null) {
            return ['words' => ['shop' => "config('app.name')"] + $known['words'], 'link' => '{{ '.$known['link'].' }}'] + $known + ['needed' => false];
        }
        // A letter of an extension. What it puts into its words today, it knows, so that can be used.
        $old = self::before($one);
        $all = implode("\n", array_map(strval(...), $old));
        preg_match_all('/\{\{\s*\$([a-zA-Z_]\w*)\s*\}\}|\{!!\s*\$([a-zA-Z_]\w*)\s*!!\}/', $all, $found);
        preg_match_all('/\bas\s+(?:\$\w+\s*=>\s*)?\$(\w+)/', $all, $inner);
        $names = array_diff(array_unique(array_filter([...$found[1], ...$found[2]])), $inner[1], ['loop', 'shop']);
        $link = trim((string) $one->in_app_url);

        return ['about' => self::turned((string) $old['subject']) ?: $one->key, 'words' => ['shop' => "config('app.name')"] + array_combine($names, array_map(fn (string $name): string => "\$$name ?? ''", $names)), 'link' => preg_match('/^\{\{.+\}\}$/s', $link) || preg_match('~^https?://[^"{}@<>\s]+$~', $link) ? $link : null, 'has' => [], 'needed' => false];
    }

    /** "Hello {{ $name }}" as "Hello {name}", or nothing when there is more in it. */
    private static function turned(string $text): string
    {
        $text = (string) preg_replace('/\{\{\s*\$([a-zA-Z_]\w*)\s*\}\}|\{!!\s*\$([a-zA-Z_]\w*)\s*!!\}/', '{$1$2}', $text);

        return preg_match('/\{\{|\{!!|@\w|<\?/', $text) ? '' : $text;
    }

    /** @return array<string, string> */
    public static function labels(array $spec): array
    {
        return collect($spec['words'])->map(fn (string $how, string $word): string => self::LABELS[$word] ?? ucfirst(str_replace('_', ' ', $word)))->all();
    }

    public static function isOurs(NotificationTemplate $one, ?Design $design): bool
    {
        return $design !== null && hash_equals($design->written, self::print($one->only(self::FIELDS)));
    }

    private static function print(array $fields): string
    {
        return hash('sha256', json_encode(array_map(strval(...), array_values($fields))));
    }

    /** What the form shows first. */
    public static function form(NotificationTemplate $one): array
    {
        $design = Design::firstWhere('key', $one->key);
        if (self::isOurs($one, $design)) {
            return $design->made + ['tongue' => $design->tongue];
        }
        $tongue = Ready::tongue(app()->getLocale());

        return ['tongue' => $tongue] + (Ready::own($one->key, $tongue) ?? ['subject' => self::turned((string) $one->subject), 'title' => self::turned((string) $one->in_app_title), 'words' => self::turned((string) $one->in_app_body), 'parts' => [['type' => 'before', 'data' => []]]]);
    }

    /** @param array{subject: string, title?: ?string, words?: ?string, parts: array, tongue: string} $made */
    public static function keep(NotificationTemplate $one, array $made): void
    {
        $spec = self::of($one);
        $parts = array_values($made['parts'] ?? []);
        $tongue = Ready::tongue((string) ($made['tongue'] ?? 'en'));
        $is = fn (string $type): bool => collect($parts)->contains(fn (array $part): bool => ($part['type'] ?? '') === $type);
        if ($spec['needed'] && ! $is('before') && ! collect($parts)->contains(fn (array $part): bool => ($part['type'] ?? '') === 'button' && ($part['data']['to'] ?? '') === 'it')) {
            throw new Refused('This letter needs a button that leads to "The page it is about". Without it nobody gets further.');
        }
        DB::transaction(function () use ($one, $made, $parts, $tongue, $spec): void {
            $one = NotificationTemplate::whereKey($one->id)->lockForUpdate()->first();
            $old = self::before($one);
            $new = ['subject' => self::plain((string) $made['subject'], $spec, $tongue, true), 'body' => self::body($parts, $spec, $tongue, (string) $old['body'])];
            foreach (['title' => 'in_app_title', 'words' => 'in_app_body'] as $from => $to) {
                $new[$to] = trim((string) ($made[$from] ?? '')) === '' ? $old[$to] : self::plain((string) $made[$from], $spec, $tongue, false);
            }
            if (mb_strlen($new['subject']) > 255 || mb_strlen((string) $new['in_app_title']) > 255) {
                throw new Refused('The subject or the title is too long. Words that are filled in need room too.');
            }
            if (strlen($new['body']) > 60000) {
                throw new Refused('The letter is too long.');
            }
            $one->forceFill($new)->save();
            Design::updateOrCreate(['key' => $one->key], ['tongue' => $tongue, 'made' => ['subject' => $made['subject'], 'title' => $made['title'] ?? null, 'words' => $made['words'] ?? null, 'parts' => $parts], 'old' => $old, 'written' => self::print($one->fresh()->only(self::FIELDS))]);
        });
    }

    /** As it was before. What somebody changed elsewhere since then stays. */
    public static function back(NotificationTemplate $one): void
    {
        DB::transaction(function () use ($one): void {
            $design = Design::where('key', $one->key)->lockForUpdate()->first();
            $one = $one->fresh();
            $one && self::isOurs($one, $design) && $one->forceFill($design->old)->save();
            $design?->delete();
        });
    }

    /** The extension goes, and the letters have to go on without it. */
    public static function allBack(): void
    {
        NotificationTemplate::whereIn('key', Design::pluck('key'))->get()->each(self::back(...));
    }

    /** How one word is written into a template. */
    private static function how(string $word, string $how, string $tongue): string
    {
        return in_array($word, self::DAYS, true) ? "($how)?->locale('$tongue')->isoFormat('LL')" : "(string) ($how)";
    }

    /** A line without any look. Signs that a template would run are written as signs. */
    private static function plain(string $text, array $spec, string $tongue, bool $raw): string
    {
        $map = ['{' => '{!! chr(123) !!}', '@' => '{!! chr(64) !!}', '<' => $raw ? '{!! chr(60) !!}' : '&lt;'];
        foreach ($spec['words'] as $word => $how) {
            $how = self::how($word, $how, $tongue);
            $map['{'.$word.'}'] = $raw ? "{!! preg_replace('/\\s+/u', ' ', $how) !!}" : "{{ $how }}";
        }

        return strtr(trim((string) preg_replace('/\s+/u', ' ', $text)), $map);
    }

    /** Typed text, in which nothing can be run any more. */
    private static function safe(string $html, array $words = []): string
    {
        $html = (string) preg_replace(['~<(?!/?[a-z][a-z0-9]*[\s>/])~i', '/\s*\n\s*/'], ['&lt;', ' '], $html);

        return strtr($html, $words + ['{' => '&#123;', '}' => '&#125;', '@' => '&#64;']);
    }

    private static function body(array $parts, array $spec, string $tongue, string $before): string
    {
        $words = [];
        foreach ($spec['words'] as $word => $how) {
            $words['{'.$word.'}'] = '{{ '.self::how($word, $how, $tongue).' }}';
        }

        return implode("\n\n", array_filter(array_map(fn (array $part): string => self::part($part, $spec, $words, $before), $parts)));
    }

    /** The same with made up people, to look at. Nothing is run here at all. */
    public static function sample(NotificationTemplate $one, array $made): LetterMail
    {
        $spec = self::of($one);
        $tongue = Ready::tongue((string) ($made['tongue'] ?? 'en'));
        $words = [];
        foreach ($spec['words'] as $word => $how) {
            $words[$word] = $word === 'shop' ? (string) config('app.name') : (in_array($word, self::DAYS, true) ? now()->addDays(7)->locale($tongue)->isoFormat('LL') : (self::SAMPLES[$word] ?? '['.str_replace('_', ' ', $word).']'));
        }
        $filled = array_combine(array_map(fn (string $word): string => '{'.$word.'}', array_keys($words)), array_map(e(...), $words));

        return new LetterMail(Parts::line((string) ($made['subject'] ?? ''), $words), implode('', array_map(fn (array $part): string => self::part($part, $spec, $filled, null), array_values($made['parts'] ?? []))));
    }

    /** @param ?string $before null: only to look at */
    private static function part(array $part, array $spec, array $words, ?string $before): string
    {
        $d = $part['data'] ?? [];
        $look = $before === null;
        $none = new Letter;
        $has = fn (string $what): bool => in_array($what, $spec['has'], true);
        $box = fn (string $inside): string => $inside === '' ? '' : '<div'.(preg_match('/^[^\p{L}]*[\p{Arabic}\p{Hebrew}]/u', html_entity_decode(strip_tags($inside))) ? ' dir="rtl"' : '').'>'.$inside.'</div>';
        $cells = fn (string $a, string $b): string => '<tr><td style="padding:10px 0;font-weight:600">'.$a.'</td><td align="right" style="padding:10px 0">'.$b.'</td></tr>';
        $table = fn (string $rows): string => '<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin:16px 0">'.$rows.'</table>';
        $note = fn (string $what): string => '<p class="bx-soft">['.e($what).']</p>';

        return match ($part['type'] ?? '') {
            'text' => $box(self::safe(Parts::links($none, Str::sanitizeHtml(is_string($d['text'] ?? null) ? $d['text'] : ''), false), $words)),
            'button' => $box(($d['to'] ?? 'own') === 'it'
                ? ($spec['link'] === null ? '' : str_replace('bx-main-page', $look ? '#' : $spec['link'], self::safe(Parts::button((string) ($d['label'] ?? ''), 'bx-main-page', []), $words)))
                : self::safe(Parts::button((string) ($d['label'] ?? ''), Parts::to($none, (string) ($d['url'] ?? ''), false), []), $words)),
            'picture' => $box(self::safe(Parts::picture($none, $d, false))),
            // Prices of the day the letter goes out. Should this extension be gone by then, only the products are missing.
            'products' => $look ? $box(Parts::products($none, $d, false)) : '{!! class_exists(\\'.Parts::class.'::class) ? \\'.Parts::class.'::today(['.implode(',', array_map(intval(...), (array) ($d['products'] ?? []))).']) : \'\' !!}',
            'rows' => ! $has('rows') ? '' : $box($table($look ? $cells('Server M', '9.00') : (str_contains($spec['link'], 'invoices') ? '@foreach ($items as $item)'.$cells('{{ $item->description }}@if ($item->quantity > 1) x {{ $item->quantity }}@endif', '{{ $item->formattedTotal }}').'@endforeach' : '@foreach ($items as $item)'.$cells('{{ $item->product?->name }}@if ($item->quantity > 1) x {{ $item->quantity }}@endif', '{{ $item->formattedPrice }}').'@endforeach'))),
            'told' => ! $has('told') ? '' : ($look ? $note('What the product tells them, if it has something to say') : "@isset(\$service->product->email_template)\n\n{!! Str::markdown(Illuminate\\View\\Compilers\\BladeCompiler::render(\$service->product->email_template, get_defined_vars()['__data'])) !!}\n\n@endisset"),
            'message' => ! $has('message') ? '' : ($look ? $note('The answer itself') : "{!! Str::markdown(\$ticketMessage->message, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}"),
            'before' => $look ? $note('What the letter said before') : $before,
            default => '',
        };
    }
}

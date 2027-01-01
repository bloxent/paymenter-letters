<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use App\Models\Product;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;

/** What a letter is built of. Mail programs understand little: tables and plain styles, nothing else. */
class Parts
{
    /** Words that are filled in for each person. */
    public const array WORDS = ['name' => 'First name', 'shop' => 'Name of the shop', 'bill' => 'Number of the bill', 'amount' => 'What is open', 'due' => 'Day the bill is due', 'service' => 'The service', 'code' => 'Their own coupon', 'code_until' => 'Last day of the coupon'];

    /** @return list<Block> */
    public static function blocks(): array
    {
        return [...self::plainBlocks(),
            Block::make('cart')->label('What is in the cart')->icon('ri-shopping-cart-line')->schema([]),
            Block::make('code')->label('Their own coupon')->icon('ri-coupon-line')->schema([TextInput::make('words')->label('Words above it')->maxLength(200)]),
        ];
    }

    /** @return list<Block> what fits into every letter */
    private static function plainBlocks(): array
    {
        return [
            Block::make('text')->label('Text')->icon('ri-text')->schema([RichEditor::make('text')->hiddenLabel()->required()->toolbarButtons([['bold', 'italic', 'underline', 'link'], ['h2', 'h3', 'bulletList', 'orderedList'], ['undo', 'redo']])]),
            Block::make('button')->label('Button')->icon('ri-cursor-line')->columns(2)->schema([TextInput::make('label')->label('Words')->required()->maxLength(60), TextInput::make('url')->label('Address')->required()->maxLength(1000)->rule(fn () => fn ($name, $value, $fail) => preg_match('~^(https?://|/)~i', (string) $value) || $fail('Begin with https:// or with /.'))->helperText('/cart is the cart, /invoices the bills.')]),
            Block::make('picture')->label('Picture')->icon('ri-image-line')->columns(2)->schema([FileUpload::make('picture')->image()->disk('public')->directory('letters')->maxSize(3000)->required()->columnSpanFull(), TextInput::make('alt')->label('What is on it')->required()->maxLength(200)->helperText('Many programs show pictures only on demand.'), TextInput::make('url')->label('Leads to')->maxLength(1000)]),
            Block::make('products')->label('Products with prices')->icon('ri-shopping-bag-line')->schema([Select::make('products')->multiple()->required()->maxItems(6)->options(fn () => Product::where('hidden', false)->orderBy('name')->pluck('name', 'id'))]),
        ];
    }

    /** @return list<Block> for a letter of the shop itself */
    public static function ownBlocks(array $spec): array
    {
        $blocks = array_values(array_filter(self::plainBlocks(), fn (Block $one): bool => $one->getName() !== 'button'));
        $it = $spec['link'] !== null;
        array_splice($blocks, 1, 0, [Block::make('button')->label('Button')->icon('ri-cursor-line')->columns(2)->schema([
            TextInput::make('label')->label('Words')->required()->maxLength(60),
            Select::make('to')->label('Leads to')->options(($it ? ['it' => 'The page it is about'] : []) + ['own' => 'An address of your own'])->default($it ? 'it' : 'own')->required()->selectablePlaceholder(false)->live(),
            TextInput::make('url')->label('Address')->maxLength(1000)->columnSpanFull()->required(fn (Get $get): bool => $get('to') === 'own')->visible(fn (Get $get): bool => $get('to') === 'own')->rule(fn () => fn ($name, $value, $fail) => preg_match('~^(https?://|/)~i', (string) $value) || $fail('Begin with https:// or with /.')),
        ])]);
        foreach (['rows' => ['What was bought, with prices', 'ri-list-check'], 'told' => ['What the product tells them', 'ri-information-line'], 'message' => ['The answer itself', 'ri-chat-1-line']] as $name => [$label, $icon]) {
            in_array($name, $spec['has'], true) && $blocks[] = Block::make($name)->label($label)->icon($icon)->schema([]);
        }
        $blocks[] = Block::make('before')->label('What the letter said before')->icon('ri-history-line')->schema([])->maxItems(1);

        return $blocks;
    }

    /**
     * @param  array<string, string>  $words
     * @param  list<array{name: string, price: string}>  $cart
     */
    public static function html(Letter $letter, array $words, array $cart = [], bool $count = true): string
    {
        $out = '';
        foreach ($letter->parts ?? [] as $part) {
            $d = $part['data'] ?? [];
            $out .= match ($part['type'] ?? '') {
                'text' => self::links($letter, self::fill(Str::sanitizeHtml(is_string($d['text'] ?? null) ? $d['text'] : ''), $words), $count),
                'button' => self::button((string) ($d['label'] ?? ''), self::to($letter, (string) ($d['url'] ?? ''), $count), $words),
                'picture' => self::picture($letter, $d, $count),
                'products' => self::products($letter, $d, $count),
                'cart' => self::rows(array_map(fn (array $one): array => [e($one['name']), e($one['price'])], $cart)),
                'code' => ($words['code'] ?? '') !== '' ? (($d['words'] ?? '') !== '' ? '<p>'.self::fill(e($d['words']), $words).'</p>' : '').'<p style="font-size:24px;font-weight:700;letter-spacing:1px;text-align:center!important;margin:16px 0"><span dir="ltr">'.e($words['code']).'</span></p>' : '',
                default => '',
            };
        }

        return $out;
    }

    /** {name} and the like. In text that is HTML already, what is filled in is not. */
    public static function fill(string $html, array $words): string
    {
        return strtr($html, array_combine(array_map(fn (string $one): string => '{'.$one.'}', array_keys($words)), array_map(e(...), $words)) ?: []);
    }

    public static function line(string $text, array $words): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strtr($text, array_combine(array_map(fn (string $one): string => '{'.$one.'}', array_keys($words)), $words) ?: [])));
    }

    public static function to(Letter $letter, string $url, bool $count): string
    {
        $url = str_starts_with($url, '/') && ! str_starts_with($url, '//') ? url($url) : $url;
        if (! preg_match('~^https?://~i', $url)) {
            return url('/');
        }

        return $count && $letter->exists ? url(URL::signedRoute('bxletters.go', ['letter' => $letter->id, 'to' => $url], absolute: false)) : $url;
    }

    public static function links(Letter $letter, string $html, bool $count): string
    {
        return (string) preg_replace_callback('/(<a\b[^>]*?\bhref=")([^"]*)(")/i', fn (array $m): string => preg_match('~^mailto:~i', $m[2]) ? $m[0] : $m[1].e(self::to($letter, html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5), $count)).$m[3], $html);
    }

    public static function button(string $label, string $url, array $words): string
    {
        return '<table class="action" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td align="center"><a href="'.e($url).'" class="button button-blue" target="_blank" rel="noopener">'.self::fill(e($label), $words).'</a></td></tr></table>';
    }

    public static function picture(Letter $letter, array $d, bool $count): string
    {
        if (! is_string($d['picture'] ?? null)) {
            return '';
        }
        $image = '<img src="'.e(url(Storage::disk('public')->url($d['picture']))).'" alt="'.e($d['alt'] ?? '').'" width="506" style="display:block;width:100%;max-width:100%;height:auto;border-radius:8px">';

        return '<div style="margin:16px 0">'.(($d['url'] ?? '') !== '' && $d['url'] !== null ? '<a href="'.e(self::to($letter, $d['url'], $count)).'">'.$image.'</a>' : $image).'</div>';
    }

    public static function products(Letter $letter, array $d, bool $count): string
    {
        $ids = array_map(intval(...), $d['products'] ?? []);

        return self::rows(Product::whereKey($ids)->where('hidden', false)->whereHas('category')->with(['category', 'plans.prices'])->get()->filter(fn (Product $one): bool => (bool) $one->price()->available)->sortBy(fn (Product $one) => array_search($one->id, $ids, true))
            ->map(fn (Product $one): array => ['<a href="'.e(self::to($letter, route('products.show', ['category' => $one->category, 'product' => $one]), $count)).'">'.e($one->name).'</a>', e((string) $one->price())])->values()->all());
    }

    /** For the letters of the shop itself, which are written long before they go out. */
    public static function today(array $products): string
    {
        $rows = self::products(new Letter, ['products' => $products], false);

        return $rows === '' ? '' : "<div>$rows</div>";
    }

    /** @param list<array{string, string}> $rows */
    private static function rows(array $rows): string
    {
        return $rows ? '<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin:16px 0">'.implode('', array_map(fn (array $one): string => '<tr><td style="padding:10px 0;font-weight:600">'.$one[0].'</td><td align="right" style="padding:10px 0">'.$one[1].'</td></tr>', $rows)).'</table>' : '';
    }
}

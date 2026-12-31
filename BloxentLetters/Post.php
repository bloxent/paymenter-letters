<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;
use Paymenter\Extensions\Others\BloxentLetters\Models\Sent;
use Throwable;

/** Finds out who gets which letter, and sends them at a pace the mail provider bears. */
class Post
{
    /** @var array{address: string, pace: int, quiet: int} */
    public static array $settings = ['address' => '', 'pace' => 30, 'quiet' => 3];

    /** Every minute. */
    public static function run(): void
    {
        if (config('settings.mail_disable')) {
            return;
        }
        foreach (Letter::whereNull('trigger')->where('state', 'planned')->where('send_at', '<=', now())->get() as $letter) {
            self::address($letter);
        }
        foreach (Letter::whereNotNull('trigger')->where('is_active', true)->get() as $letter) {
            try {
                self::look($letter);
            } catch (Throwable $e) {
                report($e);
            }
        }
        // Something ended in the middle: better one letter that is missing than two of the same.
        Sent::where('state', 'queued')->where('updated_at', '<', now()->subHours(2))->update(['state' => 'failed', 'error' => 'It was not finished.']);
        foreach (Sent::where('state', 'waiting')->orderBy('id')->limit(self::$settings['pace'])->pluck('id') as $id) {
            if (Sent::whereKey($id)->where('state', 'waiting')->update(['state' => 'queued'])) {
                Deliver::dispatch($id);
            }
        }
        Letter::where('state', 'sending')->whereDoesntHave('sent', fn ($q) => $q->whereIn('state', ['waiting', 'queued']))->update(['state' => 'sent']);
        // Whom it went to is not needed for ever. That it went out stays, or it would go out again.
        Sent::whereNotNull('mail')->whereNotIn('state', ['waiting', 'queued'])->where('created_at', '<', now()->subDays(90))->update(['mail' => null, 'user_id' => null]);
    }

    /** Writes the envelopes of a letter to many. Nobody gets two, however often this runs. */
    public static function address(Letter $letter): void
    {
        DB::transaction(function () use ($letter): void {
            $letter = Letter::whereKey($letter->id)->lockForUpdate()->first();
            if ($letter?->state !== 'planned') {
                return;
            }
            $put = fn ($rows) => Sent::insertOrIgnore($rows->map(fn (array $one): array => $one + ['letter_id' => $letter->id, 'state' => 'waiting', 'created_at' => now(), 'updated_at' => now()])->all());
            $letter->people()->select(['id', 'email'])->chunkById(500, fn ($all) => $put($all->map(fn (User $one): array => ['user_id' => $one->id, 'mail' => Reader::clean($one->email), 'mark' => 'to:'.sha1(Reader::clean($one->email))])));
            $letter->others()?->select(['id', 'mail'])->chunkById(500, fn ($all) => $put($all->map(fn (Reader $one): array => ['user_id' => null, 'mail' => $one->mail, 'mark' => 'to:'.sha1($one->mail)])));
            $letter->update(['state' => 'sending', 'send_at' => $letter->send_at ?? now()]);
        });
    }

    /** Looks for what this letter waits for. */
    private static function look(Letter $letter): void
    {
        $then = now()->subHours($letter->hours);
        $since = $letter->since ?? now();
        // What is found late (the shop was off) is not written about any more.
        $oldest = $then->copy()->subDays(3)->max($since);
        $between = fn ($query, string $column) => $query->whereBetween($column, [$oldest, $then]);
        $paid = fn ($q) => $q->where('status', Invoice::STATUS_PAID);

        match ($letter->trigger) {
            'cart' => $between(Cart::whereNotNull('user_id')->whereHas('items.product')->whereDoesntHave('items', fn ($q) => $q->where('updated_at', '>', $then)), 'updated_at')->with('user')->eachById(fn (Cart $one) => self::write($letter, $one->user, "cart:$one->id", "cart:$one->id")),
            'bought' => $between(Invoice::where('status', Invoice::STATUS_PAID), 'updated_at')->whereHas('items', fn ($q) => $q->where('reference_type', Service::class))->with('user')->eachById(fn (Invoice $one) => Invoice::where('user_id', $one->user_id)->where('status', Invoice::STATUS_PAID)->where('id', '<', $one->id)->exists() ?: self::write($letter, $one->user, "bought:$one->user_id")),
            'silent' => $between(User::whereDoesntHave('invoices', $paid)->whereDoesntHave('services')->whereNull('role_id'), 'created_at')->eachById(fn (User $one) => self::write($letter, $one, "silent:$one->id")),
            'over' => $between(Service::where('status', Service::STATUS_CANCELLED), 'updated_at')->whereHas('invoices', fn ($q) => $q->where('invoices.status', Invoice::STATUS_PAID))->with('user')->eachById(fn (Service $one) => Service::where('user_id', $one->user_id)->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])->exists() ?: self::write($letter, $one->user, "over:$one->id", "service:$one->id")),
            'soon' => self::bills()->whereBetween('due_at', [today(), now()->addHours($letter->hours)])->where('created_at', '<', now()->subDay())->with('user')->eachById(fn (Invoice $one) => self::write($letter, $one->user, "soon:$one->id", "bill:$one->id")),
            // Paymenter knows only the day. A bill is late when that day is over.
            'late' => self::bills()->whereBetween('due_at', [$oldest->copy()->subDay(), $then->copy()->subDay()])->with('user')->eachById(fn (Invoice $one) => self::write($letter, $one->user, "late:$one->id", "bill:$one->id")),
            default => null,
        };
    }

    private static function bills()
    {
        return Invoice::where('status', Invoice::STATUS_PENDING)->whereNotNull('due_at')->whereHas('items');
    }

    private static function write(Letter $letter, ?User $user, string $mark, ?string $about = null): void
    {
        if (! $user || ! $user->email_verified_at) {
            return;
        }
        $mail = Reader::clean($user->email);
        if ($letter->is_news && (! self::may($letter, $user, $mail) || (self::$settings['quiet'] > 0 && Sent::where('mail', $mail)->where('letter_id', '!=', $letter->id)->whereIn('letter_id', Letter::whereNotNull('trigger')->where('is_news', true)->select('id'))->where('created_at', '>', now()->subDays(self::$settings['quiet']))->exists()))) {
            return;
        }
        Sent::insertOrIgnore(['letter_id' => $letter->id, 'user_id' => $user->id, 'mail' => $mail, 'mark' => $mark, 'about' => $about, 'state' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** News only go to those who asked, or, if the shop wants that, to customers who have not said no. */
    private static function may(Letter $letter, ?User $user, string $mail): bool
    {
        $reader = Reader::where('mail', $mail)->first();
        if ($reader?->left_at) {
            return false;
        }

        return $reader?->confirmed_at !== null || ($letter->to === 'customers' && $user && Invoice::where('user_id', $user->id)->where('status', Invoice::STATUS_PAID)->exists());
    }

    /** Its turn has come. Much can have changed since it was written down, so everything is asked once more. */
    public static function deliver(Sent $one): void
    {
        $letter = $one->letter;
        if (! $letter || ! $one->mail || $letter->state === 'stopped' || ($letter->trigger && ! $letter->is_active) || ($letter->is_news && ! self::may($letter, $one->user, $one->mail))) {
            $one->update(['state' => 'left']);

            return;
        }
        [$words, $cart, $still] = self::words($one->user, (string) $one->about);
        if (! $still) {
            $one->update(['state' => 'left']);

            return;
        }
        $coupon = null;
        try {
            if ($letter->percent > 0) {
                $coupon = Coupon::create(['type' => 'percentage', 'applies_to' => 'all', 'code' => strtoupper(Str::password(4, true, true, false).'-'.Str::password(4, true, true, false)), 'value' => $letter->percent, 'max_uses' => 1, 'max_uses_per_user' => 1, 'recurring' => 1, 'expires_at' => now()->addDays($letter->percent_days ?: 7)]);
                $words += ['code' => $coupon->code, 'code_until' => $coupon->expires_at->isoFormat('LL')];
            }
            Mail::to($one->mail)->send(new LetterMail(Parts::line($letter->subject, $words), Parts::html($letter, $words, $cart), $letter->is_news ? Reader::for($one->mail)->token : null));
            $one->update(['state' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $e) {
            $coupon?->delete();
            throw $e;
        }
    }

    /** @return array{array<string, string>, list<array{name: string, price: string}>, bool} the words, the cart, and whether it is still so */
    private static function words(?User $user, string $about): array
    {
        $words = ['name' => trim((string) $user?->first_name), 'shop' => (string) config('app.name')];
        [$kind, $id] = array_pad(explode(':', $about, 2), 2, null);
        if ($kind === 'cart') {
            $cart = Cart::with(['items.product', 'items.plan.prices.currency', 'items.cart'])->find($id);
            $rows = $cart?->items->filter(fn ($one): bool => $one->product && $one->plan)->map(fn ($one): array => ['name' => $one->product->name.($one->quantity > 1 ? " x $one->quantity" : ''), 'price' => (string) $one->price])->values()->all() ?? [];

            return [$words, $rows, $rows !== []];
        }
        if ($kind === 'bill') {
            $bill = Invoice::with('currency')->find($id);

            return [$words + ['bill' => '#'.($bill?->number ?: $id), 'amount' => $bill ? (string) $bill->formattedRemaining : '', 'due' => $bill?->due_at?->isoFormat('LL') ?? ''], [], $bill?->status === Invoice::STATUS_PENDING];
        }
        if ($kind === 'service') {
            $service = Service::with('product')->find($id);

            return [$words + ['service' => (string) $service?->product?->name], [], $service !== null && ! Service::where('user_id', $service->user_id)->where('status', Service::STATUS_ACTIVE)->exists()];
        }

        return [$words, [], true];
    }

    /** To oneself, before everybody gets it. Links are not counted. */
    public static function try(Letter $letter, User $user): void
    {
        Mail::to($user->email)->send(self::sample($letter, $user));
    }

    public static function sample(Letter $letter, User $user): LetterMail
    {
        $words = ['name' => $user->first_name, 'shop' => config('app.name'), 'bill' => '#1042', 'amount' => (string) new \App\Classes\Price(['price' => 9, 'currency' => \App\Models\Currency::first()]), 'due' => now()->addDays(3)->isoFormat('LL'), 'service' => \App\Models\Product::value('name') ?? 'Server', 'code' => $letter->percent ? 'ABCD-2345' : '', 'code_until' => now()->addDays($letter->percent_days ?: 7)->isoFormat('LL')];

        return new LetterMail(Parts::line((string) $letter->subject, $words), Parts::html($letter, $words, [['name' => $words['service'], 'price' => $words['amount']]], false), $letter->is_news ? Reader::for($user->email)->token : null);
    }
}

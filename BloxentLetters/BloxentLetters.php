<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Models\User;
use Paymenter\Extensions\Others\BloxentLetters\Livewire\Phone;
use Paymenter\Extensions\Others\BloxentLetters\Models\Text;
use Paymenter\Extensions\Others\BloxentLetters\Models\Way;
use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentLetters\Livewire\Join;
use Paymenter\Extensions\Others\BloxentLetters\Livewire\Subscribe;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

#[ExtensionMeta(
    name: 'Letters',
    description: 'The letters of your shop built of parts in seven languages, news, reminders that go out by themselves, and notices by Telegram and SMS.',
    version: '1.1.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-letters',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSI4IiB5PSIyNCIgd2lkdGg9IjExMiIgaGVpZ2h0PSI4MiIgcng9IjE2IiBmaWxsPSIjOEU4N0UwIi8+PHBhdGggZD0iTTE2IDk4TDUyIDY0SDc2TDExMiA5OGExNiAxNiAwIDAgMS04IDhIMjRhMTYgMTYgMCAwIDEtOC04WiIgZmlsbD0iIzU3NTE5OSIvPjxwYXRoIGQ9Ik0xMCAzNGExNiAxNiAwIDAgMSAxNC0xMEgxMDRhMTYgMTYgMCAwIDEgMTQgMTBMNzQgNzFhMTYgMTYgMCAwIDEtMjAgMFoiIGZpbGw9IiNGMkFCNjIiLz48L3N2Zz4=',
)]
class BloxentLetters extends Extension
{
    private const string PATH = 'extensions/Others/BloxentLetters/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'in_foot', 'type' => 'checkbox', 'label' => 'A field to subscribe at the foot of the shop', 'default' => true, 'required' => false],
            ['name' => 'address', 'type' => 'text', 'label' => 'Who writes', 'placeholder' => 'Our house, Street 1, 1010 Vienna', 'required' => false, 'description' => 'Stands at the end of every letter with news. Many countries ask for a name and an address there.'],
            ['name' => 'pace', 'type' => 'number', 'label' => 'Letters each minute', 'default' => 30, 'min_value' => 1, 'max_value' => 1000, 'required' => false, 'description' => 'Your mail provider has a limit. More than it allows, and letters are lost.'],
            ['name' => 'quiet', 'type' => 'number', 'label' => 'Days between two letters that advertise', 'default' => 3, 'min_value' => 0, 'max_value' => 60, 'required' => false, 'description' => 'For the ones that go out by themselves. Reminders of a bill do not count.'],
            ['name' => 'look', 'type' => 'checkbox', 'label' => 'Our look for everything the shop sends', 'default' => true, 'required' => false, 'description' => 'Colours and corners below, also for the letters of Paymenter itself. Nothing you have saved is changed: turn it off, and all is as before.'],
            ['name' => 'accent', 'type' => 'color', 'label' => 'Colour of buttons and links', 'default' => '#2563eb', 'required' => false],
            ['name' => 'ground', 'type' => 'color', 'label' => 'Colour behind the letter', 'default' => '#eef1f6', 'required' => false],
            ['name' => 'paper', 'type' => 'color', 'label' => 'Colour of the letter', 'default' => '#ffffff', 'required' => false],
            ['name' => 'corner', 'type' => 'number', 'label' => 'Round corners in pixels', 'default' => 12, 'min_value' => 2, 'max_value' => 28, 'required' => false],
            ['name' => 'telegram', 'type' => 'password', 'label' => 'Telegram: key of your bot', 'encrypted' => true, 'required' => false, 'description' => 'Write to @BotFather in Telegram, make a bot, copy its key. Customers then get their notices there if they want to. Use a bot that does nothing else.'],
            ['name' => 'maker', 'type' => 'select', 'label' => 'SMS: who sends them', 'options' => Ways::MAKERS, 'default' => 'none', 'required' => true, 'description' => 'Each message costs you money there. The number and the words go to this company: write it into your privacy policy.'],
            ['name' => 'sms_id', 'type' => 'text', 'label' => 'SMS: account', 'required' => false, 'description' => 'Twilio: Account SID. Vonage: API key. Others: leave it empty.'],
            ['name' => 'sms_key', 'type' => 'password', 'label' => 'SMS: key', 'encrypted' => true, 'required' => false, 'description' => 'Twilio: Auth Token. Vonage: API secret. seven.io: API key. Your own address gets it as a bearer token.'],
            ['name' => 'sms_from', 'type' => 'text', 'label' => 'SMS: who writes', 'required' => false, 'description' => 'Your number there, or a name of up to 11 letters where that is allowed.'],
            ['name' => 'sms_url', 'type' => 'text', 'label' => 'SMS: your own address', 'placeholder' => 'https://', 'required' => false, 'description' => 'Gets "to", "from" and "text" as JSON. Any answer of 200 to 299 is a yes.'],
            ['name' => 'sms_about', 'type' => 'select', 'label' => 'SMS: what is urgent', 'multiple' => true, 'database_type' => 'array', 'options' => self::notices(), 'default' => ['invoice_payment_failed', 'server_suspended'], 'required' => false],
            ['name' => 'sms_most', 'type' => 'number', 'label' => 'SMS: at most for one person in a day', 'default' => 5, 'min_value' => 1, 'max_value' => 50, 'required' => false],
            ['name' => 'sms_begin', 'type' => 'text', 'label' => 'SMS: only to these countries', 'placeholder' => '+43, +49, +41', 'required' => false, 'description' => 'Empty: to all. Some countries cost a lot, so it is wise to name yours.'],
            ['name' => 'sms_paid', 'type' => 'checkbox', 'label' => 'SMS: only for people who have paid a bill', 'default' => true, 'required' => false, 'description' => 'Strangers could otherwise make you pay for messages.'],
        ];
    }

    /** @return array<string, string> letters that also stand under the bell */
    private static function notices(): array
    {
        return NotificationTemplate::where('in_app_enabled', '!=', 'never')->orderBy('id')->get()->mapWithKeys(fn (NotificationTemplate $one): array => [$one->key => Own::of($one)['about']])->all();
    }

    public function boot(): void
    {
        View::addNamespace('bxletters', __DIR__.'/resources/views');
        Lang::addNamespace('bxletters', __DIR__.'/lang');
        Livewire::component('bxletters.subscribe', Subscribe::class);
        Livewire::component('bxletters.join', Join::class);
        Livewire::component('bxletters.phone', Phone::class);
        foreach ([Letter::class, Reader::class, Text::class] as $one) {
            Gate::policy($one, LettersPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxletters.view' => 'View letters and who reads them', 'admin.bxletters.update' => 'Write and send letters']);

        Post::$settings = ['address' => trim((string) $this->config('address')), 'pace' => max(1, (int) ($this->config('pace') ?: 30)), 'quiet' => (int) ($this->config('quiet') ?? 3)];
        Look::$is = ['on' => (bool) ($this->config('look') ?? true), 'accent' => $this->config('accent'), 'ground' => $this->config('ground'), 'paper' => $this->config('paper'), 'corner' => (int) ($this->config('corner') ?? 12)];
        View::composer(['components.mail.layout', 'components.mail.base', 'components.mail.system'], fn () => Look::wear());

        $list = fn (mixed $one): array => is_array($one) ? $one : (json_decode((string) $one, true) ?: []);
        Ways::$settings = [
            'telegram' => trim((string) $this->config('telegram')), 'maker' => (string) ($this->config('maker') ?: 'none'), 'id' => trim((string) $this->config('sms_id')), 'key' => trim((string) $this->config('sms_key')), 'from' => trim((string) $this->config('sms_from')), 'url' => trim((string) $this->config('sms_url')),
            'about' => $list($this->config('sms_about')), 'most' => max(1, (int) ($this->config('sms_most') ?: 5)), 'paid' => (bool) ($this->config('sms_paid') ?? true),
            'begin' => array_values(array_filter(array_map(fn (string $one): string => ($one = (string) preg_replace('/\D/', '', $one)) === '' ? '' : "+$one", explode(',', (string) $this->config('sms_begin'))))),
        ];
        // A notice does not say which letter it belongs to, but Paymenter fetches the letter right before.
        NotificationTemplate::retrieved(function (NotificationTemplate $one): void {
            Ways::$about = $one->key;
        });
        Notification::created(fn (Notification $one) => rescue(fn () => Ways::tell($one)));
        // For Bloxent Guard: the file with the data of a person, and the day they want to be forgotten.
        Event::listen('bxguard.data', fn (User $user): array => ['phone_notices' => Way::where('user_id', $user->id)->get()->map(fn (Way $one): array => ['kind' => $one->kind, 'to' => $one->goes_to, 'since' => $one->created_at])->all()]);
        Event::listen('bxguard.forget', function (User $user, ?string $mail = null): void {
            Way::where('user_id', $user->id)->delete();
            Text::where('user_id', $user->id)->delete();
            // Who said no stays on the list, or they would get letters again.
            $mail && Reader::where('mail', Reader::clean($mail))->whereNull('left_at')->delete();
        });

        Route::middleware('web')->group(function (): void {
            Route::get('/letters', Subscribe::class)->name('bxletters.index');
            Route::get('/letters/yes/{token}', [Door::class, 'yes'])->name('bxletters.yes');
            Route::get('/letters/no/{token}', [Door::class, 'ask'])->name('bxletters.no');
            Route::get('/letters/go/{letter}', [Door::class, 'go'])->name('bxletters.go')->whereNumber('letter')->middleware('signed:relative');
        });
        // Mail programs press this one by themselves, from outside: no session and no form of ours.
        Route::post('/letters/no/{token}', [Door::class, 'no'])->name('bxletters.leave')->middleware('throttle:60,1,bxletters-leave');
        Event::listen('navigation.account', fn (): array => ['name' => __('bxletters::t.menu'), 'url' => route('bxletters.index'), 'icon' => 'ri-mail', 'params' => [], 'priority' => 80]);
        $foot = fn (): ?array => ($this->config('in_foot') ?? true) && ! request()->routeIs('login', 'register', '2fa', 'password.*', 'bxletters.*', 'cart', 'invoices.*') && ! (auth()->check() && Reader::wants()->where('mail', Reader::clean(auth()->user()->email))->exists()) ? ['view' => view('bxletters::foot')] : null;
        Event::listen('roost.foot', function () use ($foot): ?array {
            request()->attributes->set('bxletters.foot', true);

            return $foot();
        });
        Event::listen('footer', fn (): ?array => request()->attributes->has('bxletters.foot') ? null : $foot());
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Post::run())->name('bxletters')->everyMinute()->withoutOverlapping(10)->onOneServer();
            Schedule::call(fn () => Ways::listen())->name('bxletters-telegram')->everyMinute()->withoutOverlapping(5)->onOneServer();
            Schedule::call(fn () => Text::where('created_at', '<', now()->subDays(90))->delete())->name('bxletters-texts')->dailyAt('04:10')->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        Own::allBack();
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}

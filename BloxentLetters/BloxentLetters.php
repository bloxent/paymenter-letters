<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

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
    description: 'News by e-mail, reminders and letters that go out by themselves, in one look with everything your shop sends.',
    version: '1.0.1',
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
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxletters', __DIR__.'/resources/views');
        Lang::addNamespace('bxletters', __DIR__.'/lang');
        Livewire::component('bxletters.subscribe', Subscribe::class);
        Livewire::component('bxletters.join', Join::class);
        foreach ([Letter::class, Reader::class] as $one) {
            Gate::policy($one, LettersPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxletters.view' => 'View letters and who reads them', 'admin.bxletters.update' => 'Write and send letters']);

        Post::$settings = ['address' => trim((string) $this->config('address')), 'pace' => max(1, (int) ($this->config('pace') ?: 30)), 'quiet' => (int) ($this->config('quiet') ?? 3)];
        Look::$is = ['on' => (bool) ($this->config('look') ?? true), 'accent' => $this->config('accent'), 'ground' => $this->config('ground'), 'paper' => $this->config('paper'), 'corner' => (int) ($this->config('corner') ?? 12)];
        View::composer(['components.mail.layout', 'components.mail.base', 'components.mail.system'], fn () => Look::wear());

        Route::middleware('web')->group(function (): void {
            Route::get('/letters', Subscribe::class)->name('bxletters.index');
            Route::get('/letters/yes/{token}', [Door::class, 'yes'])->name('bxletters.yes');
            Route::get('/letters/no/{token}', [Door::class, 'ask'])->name('bxletters.no');
            Route::get('/letters/go/{letter}', [Door::class, 'go'])->name('bxletters.go')->whereNumber('letter')->middleware('signed:relative');
        });
        // Mail programs press this one by themselves, from outside: no session and no form of ours.
        Route::post('/letters/no/{token}', [Door::class, 'no'])->name('bxletters.leave')->middleware('throttle:60,1');
        Event::listen('navigation.account', fn (): array => ['name' => __('bxletters::t.menu'), 'url' => route('bxletters.index'), 'icon' => 'ri-mail', 'params' => [], 'priority' => 80]);
        $foot = fn (): ?array => ($this->config('in_foot') ?? true) && ! request()->routeIs('login', 'register', '2fa', 'password.*', 'bxletters.*', 'cart', 'invoices.*') && ! (auth()->check() && Reader::wants()->where('mail', Reader::clean(auth()->user()->email))->exists()) ? ['view' => view('bxletters::foot')] : null;
        Event::listen('roost.foot', function () use ($foot): ?array {
            request()->attributes->set('bxletters.foot', true);

            return $foot();
        });
        Event::listen('footer', fn (): ?array => request()->attributes->has('bxletters.foot') ? null : $foot());
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Post::run())->name('bxletters')->everyMinute()->withoutOverlapping(10)->onOneServer();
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
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}

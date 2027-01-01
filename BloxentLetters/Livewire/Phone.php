<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentLetters\Models\Way;
use Paymenter\Extensions\Others\BloxentLetters\Refused;
use Paymenter\Extensions\Others\BloxentLetters\Ways;

/** Telegram and SMS, each turned on by the person themself and proven first. */
class Phone extends Component
{
    public string $phone = '';

    public string $code = '';

    /** The number the code went to. */
    #[Locked]
    public string $sentTo = '';

    #[Locked]
    public string $door = '';

    public function connect(): void
    {
        abort_unless(Auth::check() && Ways::has('telegram'), 403);
        if (! RateLimiter::attempt('bxletters:door:'.Auth::id(), 10, fn (): bool => true, 600)) {
            $this->addError('door', __('bxletters::w.w_slow'));

            return;
        }
        $this->door = Ways::door(Auth::user()) ?? '';
        $this->door === '' && $this->addError('door', __('bxletters::w.w_not_sent'));
    }

    public function started(): void
    {
        abort_unless(Auth::check() && Ways::has('telegram'), 403);
        RateLimiter::attempt('bxletters:started:'.Auth::id(), 20, fn () => Ways::listen(), 600);
        if (! Way::where(['user_id' => Auth::id(), 'kind' => 'telegram'])->exists()) {
            $this->addError('door', __('bxletters::w.w_not_yet'));

            return;
        }
        $this->door = '';
        $this->notify(__('bxletters::w.w_kept'));
    }

    public function sendCode(): void
    {
        abort_unless(Auth::check() && Ways::has('sms'), 403);
        $this->validate(['phone' => 'required|string|max:40'], attributes: ['phone' => __('bxletters::w.w_phone')]);
        try {
            $this->sentTo = Ways::code(Auth::user(), $this->phone);
            $this->reset('code');
        } catch (Refused $e) {
            $this->addError('phone', __('bxletters::w.'.$e->getMessage()));
        }
    }

    public function checkCode(): void
    {
        abort_unless(Auth::check() && Ways::has('sms'), 403);
        $this->validate(['code' => 'required|string|max:20'], attributes: ['code' => __('bxletters::w.w_code')]);
        try {
            Ways::prove(Auth::user(), $this->code);
        } catch (Refused $e) {
            $this->reset('code');
            $this->addError('code', __('bxletters::w.'.$e->getMessage()));

            return;
        }
        $this->reset('phone', 'code', 'sentTo');
        $this->notify(__('bxletters::w.w_kept'));
    }

    public function otherNumber(): void
    {
        $this->resetErrorBag();
        $this->reset('code', 'sentTo');
    }

    public function turnOff(string $kind): void
    {
        abort_unless(Auth::check(), 403);
        Way::where(['user_id' => Auth::id(), 'kind' => $kind])->delete();
        $this->notify(__('bxletters::w.w_gone'));
    }

    public function render()
    {
        return view('bxletters::phone', ['ways' => Way::where('user_id', Auth::id())->get()->keyBy('kind')]);
    }
}

<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Others\BloxentLetters\Ask;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

/** The field for an address. It answers the same to everybody, so nobody can find out who reads the letters. */
class Join extends Component
{
    public string $mail = '';

    public bool $done = false;

    public function mount(): void
    {
        $this->mail = (string) Auth::user()?->email;
    }

    public function join(): void
    {
        $this->validate(['mail' => 'required|string|email|max:190'], attributes: ['mail' => __('bxletters::t.mail')]);
        if (! RateLimiter::attempt('bxletters:'.request()->ip(), 5, fn (): bool => true, 600)) {
            $this->addError('mail', __('bxletters::t.slow'));

            return;
        }
        $reader = Reader::for($this->mail);
        // One letter in ten minutes: nobody fills the mailbox of somebody else from here.
        if ($reader->said() !== 'reads' && ! $reader->asked_at?->gt(now()->subMinutes(10))) {
            $reader->update(['asked_at' => now()]);
            Ask::dispatch($reader->id, app()->getLocale());
        }
        $this->done = true;
    }

    public function render()
    {
        return view('bxletters::join');
    }
}

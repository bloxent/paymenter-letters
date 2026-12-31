<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

/** Whether somebody gets letters: a field for guests, one press for people with an account. */
class Subscribe extends Component
{
    public function join(): void
    {
        abort_unless($this->sure(), 403);
        Reader::for(Auth::user()->email)->update(['confirmed_at' => now(), 'left_at' => null]);
        $this->notify(__('bxletters::t.welcome'));
    }

    public function leave(): void
    {
        abort_unless($this->sure(), 403);
        Reader::for(Auth::user()->email)->leave();
        $this->notify(__('bxletters::t.left'));
    }

    /** An address counts only when it is proven. */
    private function sure(): bool
    {
        return Auth::check() && Auth::user()->email_verified_at !== null;
    }

    public function render()
    {
        $reader = $this->sure() ? Reader::where('mail', Reader::clean(Auth::user()->email))->first() : null;

        return view('bxletters::subscribe', ['sure' => $this->sure(), 'reads' => $reader?->said() === 'reads'])->layoutData(['title' => __('bxletters::t.menu'), 'sidebar' => Auth::check()]);
    }
}

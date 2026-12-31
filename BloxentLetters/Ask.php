<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

/** "Was it you?" Only who presses the button in this letter gets more of them. */
class Ask implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $reader, public string $language) {}

    public function handle(): void
    {
        $reader = Reader::find($this->reader);
        if (! $reader || $reader->said() === 'reads' || config('settings.mail_disable')) {
            return;
        }
        $before = app()->getLocale();
        app()->setLocale($this->language);
        try {
            $with = ['shop' => config('app.name')];
            Mail::to($reader->mail)->send(new LetterMail(__('bxletters::t.ask_title', $with), '<h1>'.e(__('bxletters::t.ask_title', $with)).'</h1><p>'.e(__('bxletters::t.ask_text', $with)).'</p>'.Parts::button(__('bxletters::t.ask_yes'), route('bxletters.yes', $reader->token), []).'<p>'.e(__('bxletters::t.ask_no')).'</p>'));
        } finally {
            app()->setLocale($before);
        }
    }
}

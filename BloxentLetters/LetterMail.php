<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\View\Compilers\BladeCompiler;

/** The letter itself, in the frame of the shop. What people have written is never run as a template. */
class LetterMail extends Mailable
{
    public function __construct(public string $title, public string $inside, public ?string $token = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->whole());
    }

    /** The key "Unsubscribe" of mail programs. */
    public function headers(): Headers
    {
        return new Headers(text: $this->token ? ['List-Unsubscribe' => '<'.route('bxletters.leave', $this->token).'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : []);
    }

    public function whole(): string
    {
        Look::wear();
        $end = $this->token ? '<p class="bx-soft" style="font-size:13px;margin-top:32px">'.(Post::$settings['address'] !== '' ? e(Post::$settings['address']).'<br>' : '').e(__('bxletters::t.why', ['shop' => config('app.name')])).' <a href="'.e(route('bxletters.no', $this->token)).'">'.e(__('bxletters::t.leave')).'</a></p>' : '';
        $frame = fn (string $which): string => BladeCompiler::render((string) config("settings.mail_$which"));

        return $frame('header').'<div dir="'.(in_array(app()->getLocale(), ['ar', 'fa', 'he', 'ur'], true) ? 'rtl' : 'ltr').'">'.(config('settings.logo') ? '' : '<p class="bx-soft" style="font-weight:700;margin-bottom:24px">'.e(config('app.name')).'</p>').$this->inside.$end.'</div>'.$frame('footer');
    }
}

{{-- Opened out of a letter, perhaps years later and in any program: a small page that needs nothing. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="referrer" content="no-referrer"><title>{{ __('bxletters::t.title') }}</title>
<style>:root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:1.5rem;box-sizing:border-box;font:1rem/1.6 system-ui,sans-serif;background:light-dark(#eef1f6,#101319);color:light-dark(#16181d,#f1f3f6)}main{width:100%;max-width:28rem;box-sizing:border-box;background:light-dark(#fff,#1a1f28);border-radius:14px;padding:1.75rem}h1{font-size:1.4rem;line-height:1.3;margin:0 0 .75rem}p{margin:0 0 1.25rem}button{font:inherit;font-weight:600;border:0;border-radius:9px;padding:.7rem 1.2rem;cursor:pointer;background:light-dark(#16181d,#f1f3f6);color:light-dark(#fff,#101319)}a{color:inherit}:focus-visible{outline:2px solid currentColor;outline-offset:3px}</style></head>
<body><main>
@if ($done || $reader->left_at) <h1>{{ __('bxletters::t.left') }}</h1><p>{{ __('bxletters::t.bills_stay') }}</p><p style="margin:0"><a href="{{ route('home') }}">{{ config('app.name') }}</a></p>
@else <h1>{{ __('bxletters::t.leave_title', ['shop' => config('app.name')]) }}</h1><p>{{ __('bxletters::t.bills_stay') }}</p><form method="post" action="{{ route('bxletters.leave', $reader->token) }}"><button type="submit">{{ __('bxletters::t.stop') }}</button></form> @endif
</main></body></html>

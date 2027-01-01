<section class="bx-box bx-stack" style="max-width: 40rem">
    @php $has = Paymenter\Extensions\Others\BloxentLetters\Ways::has(...); @endphp
    <div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxletters::w.w_title') }}</h2><p class="bx-quiet">{{ __('bxletters::w.w_about') }}</p></div>
    @if ($has('telegram'))
        <div class="bx-in bx-stack" wire:key="telegram-{{ isset($ways['telegram']) ? 'on' : 'off' }}">
            <div class="bx-row is-apart"><div class="bx-stack is-close"><p style="font-weight: 600">{{ __('bxletters::w.w_telegram') }}</p>@if (isset($ways['telegram'])) <p class="bx-state is-good">{{ __('bxletters::w.w_on') }}@if ($ways['telegram']->name), <bdi>{{ $ways['telegram']->name }}</bdi>@endif</p> @endif</div>
                @if (isset($ways['telegram'])) <button type="button" class="bx-link" wire:click="turnOff('telegram')">{{ __('bxletters::w.w_off') }}</button>
                @elseif ($door === '') <div class="bx-fit"><x-button.secondary type="button" wire:click="connect" wire:loading.attr="disabled">{{ __('bxletters::w.w_connect') }}</x-button.secondary></div> @endif
            </div>
            @if ($door !== '' && ! isset($ways['telegram']))
                <p class="bx-quiet">{{ __('bxletters::w.w_how') }}</p>
                <div class="bx-row"><div class="bx-fit"><a href="{{ $door }}" target="_blank" rel="noopener noreferrer"><x-button.primary type="button" tabindex="-1">{{ __('bxletters::w.w_open') }}</x-button.primary></a></div><div class="bx-fit"><x-button.secondary type="button" wire:click="started" wire:loading.attr="disabled">{{ __('bxletters::w.w_done') }}</x-button.secondary></div></div>
            @endif
            @error('door') <p role="alert" class="bx-state is-bad">{{ $message }}</p> @enderror
        </div>
    @endif
    @if ($has('sms'))
        <div class="bx-in bx-stack" wire:key="sms-{{ isset($ways['sms']) ? 'on' : ($sentTo === '' ? 'off' : 'code') }}">
            <div class="bx-row is-apart"><div class="bx-stack is-close"><p style="font-weight: 600">{{ __('bxletters::w.w_sms') }}</p>@if (isset($ways['sms'])) <p class="bx-state is-good">{{ __('bxletters::w.w_on') }}, <bdi dir="ltr">{{ $ways['sms']->name }}</bdi></p> @else <p class="bx-quiet">{{ __('bxletters::w.w_sms_about') }}</p> @endif</div>
                @if (isset($ways['sms'])) <button type="button" class="bx-link" wire:click="turnOff('sms')">{{ __('bxletters::w.w_off') }}</button> @endif
            </div>
            @if (! isset($ways['sms']) && $sentTo === '')
                <form wire:submit="sendCode" class="bx-stack">
                    <x-form.input name="phone" type="tel" :label="__('bxletters::w.w_phone')" wire:model="phone" autocomplete="tel" dir="ltr" maxlength="40" placeholder="+43 660 1234567" />
                    <div class="bx-fit"><x-button.secondary type="submit" wire:loading.attr="disabled">{{ __('bxletters::w.w_send') }}</x-button.secondary></div>
                </form>
            @elseif (! isset($ways['sms']))
                <form wire:submit="checkCode" class="bx-stack">
                    <p><bdi dir="ltr">{{ $sentTo }}</bdi></p>
                    <x-form.input name="code" :label="__('bxletters::w.w_code')" wire:model="code" inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="20" />
                    <div class="bx-row"><div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxletters::w.w_check') }}</x-button.primary></div><button type="button" class="bx-link" wire:click="otherNumber">{{ __('bxletters::w.w_other') }}</button></div>
                </form>
            @endif
        </div>
    @endif
</section>

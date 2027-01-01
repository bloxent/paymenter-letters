<div class="bx bx-page">
    @include('bxletters::kit')
    <h1 class="bx-title">{{ __('bxletters::t.title') }}</h1>
    <section class="bx-box bx-stack" style="max-width: 40rem">
        @if (session('bxletters') === 'welcome') <p role="status" class="bx-state is-good">{{ __('bxletters::t.welcome') }}</p> @endif
        @if ($sure)
            <p>{{ __('bxletters::t.about', ['shop' => config('app.name')]) }}</p>
            <p class="bx-row is-apart"><span dir="ltr">{{ auth()->user()->email }}</span><span class="bx-state {{ $reads ? 'is-good' : '' }}">{{ __($reads ? 'bxletters::t.on' : 'bxletters::t.off') }}</span></p>
            <div class="bx-fit">@if ($reads) <x-button.secondary type="button" wire:click="leave" wire:loading.attr="disabled">{{ __('bxletters::t.stop') }}</x-button.secondary> @else <x-button.primary type="button" wire:click="join" wire:loading.attr="disabled">{{ __('bxletters::t.join') }}</x-button.primary> @endif</div>
            <p class="bx-quiet">{{ __('bxletters::t.bills_stay') }}</p>
        @elseif (session('bxletters') !== 'welcome')
            <livewire:bxletters.join />
        @endif
    </section>
    @if (auth()->check() && Paymenter\Extensions\Others\BloxentLetters\Ways::any()) <livewire:bxletters.phone /> @endif
</div>

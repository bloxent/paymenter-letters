<div class="bx">
    @include('bxletters::kit')
    @if ($done) <p role="status" class="bx-state is-good">{{ __('bxletters::t.look') }}</p>
    @else
    <form wire:submit="join" class="bx-stack is-close">
        <p>{{ __('bxletters::t.about', ['shop' => config('app.name')]) }}</p>
        <div class="bx-row" style="align-items: end">
            <div style="flex: 1 1 14rem"><x-form.input name="mail" type="email" autocomplete="email" :label="__('bxletters::t.mail')" wire:model="mail" required /></div>
            <x-button.primary type="submit" class="bx-fit" wire:loading.attr="disabled">{{ __('bxletters::t.join') }}</x-button.primary>
        </div>
    </form>
    @endif
</div>

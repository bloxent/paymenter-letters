<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\TextResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\TextResource;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;
use Paymenter\Extensions\Others\BloxentLetters\Refused;
use Paymenter\Extensions\Others\BloxentLetters\Ways;

class ListTexts extends ListRecords
{
    protected static string $resource = TextResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bot')->label('Ask the bot')->color('gray')->authorize('create', Letter::class)->visible(fn (): bool => Ways::has('telegram'))->action(function (): void {
                $name = Ways::bot();
                $name ? Notification::make()->title("It works: @$name")->success()->send() : Notification::make()->title('Telegram does not know this key')->body('Copy it again from @BotFather.')->danger()->send();
            }),
            Action::make('sms')->label('Send a test SMS')->color('gray')->authorize('create', Letter::class)->visible(fn (): bool => Ways::has('sms'))->modalSubmitActionLabel('Send')
                ->schema([TextInput::make('phone')->label('To this number')->tel()->required()->maxLength(40)->placeholder('+43 660 1234567')->helperText('Costs what every message costs.')])
                ->action(function (array $data): void {
                    try {
                        RateLimiter::attempt('bxletters:test:'.auth()->id(), 10, fn (): bool => true, 3600) || throw new Refused('Ten in an hour are enough.');
                        Ways::sms(Ways::phone($data['phone']), 'Test. '.config('app.name'));
                        Notification::make()->title('It is on its way')->success()->send();
                    } catch (Refused $e) {
                        $why = ['w_bad_phone' => 'Write the number with its country code.', 'w_no_country' => 'This country is not among the ones you allow.'][$e->getMessage()] ?? $e->getMessage();
                        Notification::make()->title('It was not sent')->body($why)->danger()->send();
                    }
                }),
        ];
    }
}

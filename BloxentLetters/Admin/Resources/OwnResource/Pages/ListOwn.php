<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\OwnResource\Pages;

use App\Models\NotificationTemplate;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\OwnResource;
use Paymenter\Extensions\Others\BloxentLetters\Models\Design;
use Paymenter\Extensions\Others\BloxentLetters\Own;
use Paymenter\Extensions\Others\BloxentLetters\Ready;

class ListOwn extends ListRecords
{
    protected static string $resource = OwnResource::class;

    protected function getHeaderActions(): array
    {
        $open = fn () => NotificationTemplate::whereIn('key', array_keys(Own::KNOWN))->whereNotIn('key', Design::select('key'))->get();

        return [
            Action::make('ready')->label('Put in ready letters')->color('gray')->modalSubmitActionLabel('Put in')
                ->modalDescription('The letters of Paymenter, written anew in one language. Letters you have designed stay as they are, and every one can go back to what it said before.')
                ->schema([Select::make('tongue')->label('Language')->options(Ready::TONGUES)->default(fn (): string => Ready::tongue(app()->getLocale()))->required()->selectablePlaceholder(false)])
                ->visible(fn (): bool => $open()->contains(fn (NotificationTemplate $one): bool => OwnResource::canEdit($one)))
                ->action(function (array $data) use ($open): void {
                    $put = 0;
                    foreach ($open()->filter(fn (NotificationTemplate $one): bool => OwnResource::canEdit($one)) as $one) {
                        Own::keep($one, ['tongue' => $data['tongue']] + Ready::own($one->key, $data['tongue']));
                        $put++;
                    }
                    Notification::make()->title("$put letters are written anew.")->success()->send();
                }),
        ];
    }
}

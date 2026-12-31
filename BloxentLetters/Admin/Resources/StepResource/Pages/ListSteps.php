<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\StepResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\StepResource;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;
use Paymenter\Extensions\Others\BloxentLetters\Ready;

class ListSteps extends ListRecords
{
    protected static string $resource = StepResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ready')->label('Put in ready letters')->color('gray')->authorize('create', Letter::class)->requiresConfirmation()->modalDescription('One for each occasion, in the language you use here, all turned off. Read them, change them, turn them on.')
                ->visible(fn (): bool => Ready::missing() !== [])->action(fn () => Notification::make()->title(Ready::put().' letters are here.')->success()->send()),
            CreateAction::make()->label('New letter'),
        ];
    }
}

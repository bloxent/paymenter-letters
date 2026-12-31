<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource;

class ListLetters extends ListRecords
{
    protected static string $resource = LetterResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New letter')];
    }
}

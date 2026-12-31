<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource;

class EditLetter extends EditRecord
{
    protected static string $resource = LetterResource::class;

    protected function getHeaderActions(): array
    {
        return [...LetterResource::both(), DeleteAction::make()];
    }
}

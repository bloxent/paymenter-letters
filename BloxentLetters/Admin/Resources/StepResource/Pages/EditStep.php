<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\StepResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\StepResource;

class EditStep extends EditRecord
{
    protected static string $resource = StepResource::class;

    protected function getHeaderActions(): array
    {
        return [...LetterResource::both(), DeleteAction::make()];
    }
}

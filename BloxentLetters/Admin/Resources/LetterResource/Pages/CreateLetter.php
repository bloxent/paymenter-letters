<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\LetterResource;

class CreateLetter extends CreateRecord
{
    protected static string $resource = LetterResource::class;

    protected static ?string $title = 'New letter';
}

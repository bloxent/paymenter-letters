<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\StepResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\StepResource;

class CreateStep extends CreateRecord
{
    protected static string $resource = StepResource::class;

    protected static ?string $title = 'New letter';
}

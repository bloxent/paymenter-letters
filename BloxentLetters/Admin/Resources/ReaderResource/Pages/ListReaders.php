<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\ReaderResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\ReaderResource;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

class ListReaders extends ListRecords
{
    protected static string $resource = ReaderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('Download the list')->color('gray')->action(fn () => response()->streamDownload(function (): void {
                echo "address,since\n";
                // A sign at the beginning would be a formula in a table program.
                Reader::wants()->lazyById(500)->each(fn (Reader $one) => print ((preg_match('/^[=+@-]/', $one->mail) ? "'" : '').str_replace([',', '"', "\n"], '', $one->mail).','.$one->confirmed_at->toDateString()."\n"));
            }, 'readers.csv', ['Content-Type' => 'text/csv'])),
            Action::make('add')->label('Add addresses')->authorize('create', Reader::class)->schema([
                Textarea::make('mails')->label('One in each line')->validationAttribute('list')->rows(10)->required()->maxLength(500000),
                Checkbox::make('asked')->label('Each of them has asked for our letters, and I can prove it')->validationAttribute('box')->accepted()->required(),
            ])->action(function (array $data): void {
                $new = $no = 0;
                foreach (array_unique(array_map(Reader::clean(...), preg_split('/[\s,;]+/', $data['mails']) ?: [])) as $mail) {
                    if (! filter_var($mail, FILTER_VALIDATE_EMAIL) || strlen($mail) > 190 || ($one = Reader::for($mail))->said() !== 'silent') {
                        $mail === '' || $no++;

                        continue;
                    }
                    $one->update(['confirmed_at' => now()]);
                    $new++;
                }
                Notification::make()->title("$new added")->body($no ? "$no left out: not an address, there already, or it has said no." : null)->success()->send();
            }),
        ];
    }
}

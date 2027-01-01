<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\OwnResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\OwnResource;
use Paymenter\Extensions\Others\BloxentLetters\Models\Design;
use Paymenter\Extensions\Others\BloxentLetters\Own;
use Paymenter\Extensions\Others\BloxentLetters\Refused;

class EditOwn extends EditRecord
{
    protected static string $resource = OwnResource::class;

    public function getTitle(): string|Htmlable
    {
        return Own::of($this->getRecord())['about'];
    }

    public function getSubheading(): ?string
    {
        return Design::where('key', $this->getRecord()->key)->exists() ? null : 'This is a suggestion. Until you save it, the shop sends what it has sent so far.';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return Own::form($this->getRecord());
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            Own::keep($record, $data);
        } catch (Refused $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }

        return $record->refresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('look')->label('Look')->color('gray')->modalHeading('How it looks')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(function () {
                    $now = $this->form->getRawState();
                    // What is being written stands in the form in another shape than what is kept.
                    $now['parts'] = array_map(function (array $part): array {
                        is_array($part['data']['text'] ?? null) && $part['data']['text'] = RichContentRenderer::make($part['data']['text'])->toHtml();
                        is_array($part['data']['picture'] ?? null) && $part['data']['picture'] = collect($part['data']['picture'])->first(fn ($one): bool => is_string($one));

                        return $part;
                    }, array_values($now['parts'] ?? []));
                    $one = Own::sample($this->getRecord(), $now);

                    return view('bxletters::look', ['title' => $one->title, 'html' => $one->whole()]);
                }),
        ];
    }
}

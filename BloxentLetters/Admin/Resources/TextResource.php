<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources;

use App\Models\NotificationTemplate;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentLetters\Models\Text;
use Paymenter\Extensions\Others\BloxentLetters\Own;

/** What went to phones, and what did not get there. */
class TextResource extends Resource
{
    protected static ?string $model = Text::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-smartphone-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Letters';

    protected static ?string $modelLabel = 'message to a phone';

    protected static ?string $pluralModelLabel = 'messages to phones';

    protected static ?string $navigationLabel = 'To phones';

    protected static ?string $slug = 'bloxent-letters-texts';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $about = fn () => once(fn () => NotificationTemplate::all()->keyBy('key')->map(fn (NotificationTemplate $one): string => Own::of($one)['about']));

        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with('user'))->emptyStateHeading('Nothing has gone to a phone yet')->emptyStateDescription('Enter a Telegram bot or somebody who sends SMS in the settings of the extension. Your customers then turn it on for themselves, under News in their account.')
            ->columns([
                TextColumn::make('user.email')->label('Who')->searchable(),
                TextColumn::make('kind')->label('How')->formatStateUsing(fn (string $state): string => ['telegram' => 'Telegram', 'sms' => 'SMS'][$state] ?? $state),
                TextColumn::make('about')->label('About')->placeholder('A notice')->formatStateUsing(fn (string $state): string => $state === 'code' ? 'The code for a number' : ($about()[$state] ?? $state))->wrap(),
                TextColumn::make('state')->label('State')->formatStateUsing(fn (string $state): string => Text::STATES[$state] ?? $state)->color(fn (string $state): string => ['sent' => 'success', 'failed' => 'danger'][$state] ?? 'gray')->description(fn (Text $record): ?string => $record->error)->wrap(),
                TextColumn::make('created_at')->label('When')->since(),
            ])
            ->filters([SelectFilter::make('state')->options(Text::STATES), SelectFilter::make('kind')->label('How')->options(['telegram' => 'Telegram', 'sms' => 'SMS'])]);
    }

    public static function getPages(): array
    {
        return ['index' => TextResource\Pages\ListTexts::route('/')];
    }
}

<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;

/** Letters that go out by themselves. */
class StepResource extends Resource
{
    protected static ?string $model = Letter::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-mail-settings-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Letters';

    protected static ?string $modelLabel = 'letter by itself';

    protected static ?string $pluralModelLabel = 'letters by themselves';

    protected static ?string $navigationLabel = 'By themselves';

    protected static ?string $slug = 'bloxent-letters-steps';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('trigger');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([Grid::make(['default' => 1, 'lg' => 3])->schema([
            LetterResource::inside(),
            Section::make('When')->columnSpan(['lg' => 1])->schema([
                Select::make('trigger')->label('It goes out when')->options(Letter::TRIGGERS)->required()->live()->selectablePlaceholder(false),
                TextInput::make('hours')->label('Hours after that')->integer()->required()->minValue(1)->maxValue(8784)->default(24)->helperText('For a bill that is due soon: hours before. 24 is a day, 168 a week. Several letters for the same thing are fine.'),
                Toggle::make('is_active')->label('On')->helperText('Counts from the moment you turn it on. Nobody gets a letter about something older.'),
                Select::make('to')->label('Written to')->options(['readers' => 'Who asked for letters', 'customers' => 'Also who bought something and has not said no'])->default('readers')->required()->selectablePlaceholder(false)->hidden(fn (Get $get): bool => in_array($get('trigger'), Letter::NEEDED, true))->helperText('What is allowed differs by country. Ask somebody who knows the law where you are.'),
                ...LetterResource::coupon(),
            ]),
        ])]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('trigger')->modifyQueryUsing(fn ($query) => $query->withCount(['sent as sent_count' => fn ($q) => $q->where('state', 'sent'), 'sent as lost_count' => fn ($q) => $q->where('state', 'failed')]))
            ->columns([
                TextColumn::make('title')->searchable()->description(fn (Letter $record): string => $record->subject)->wrap(),
                TextColumn::make('trigger')->label('When')->formatStateUsing(fn (string $state): string => Letter::TRIGGERS[$state] ?? $state)->description(fn (Letter $record): string => "$record->hours hours")->wrap(),
                TextColumn::make('sent_count')->label('Sent')->description(fn (Letter $record): ?string => $record->lost_count ? "$record->lost_count failed" : null),
                TextColumn::make('presses')->label('Links pressed'),
                ToggleColumn::make('is_active')->label('On')->disabled(fn (Letter $record): bool => ! auth()->user()->can('update', $record)),
            ])
            ->recordActions([...LetterResource::both(), EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => StepResource\Pages\ListSteps::route('/'), 'create' => StepResource\Pages\CreateStep::route('/create'), 'edit' => StepResource\Pages\EditStep::route('/{record}/edit')];
    }
}

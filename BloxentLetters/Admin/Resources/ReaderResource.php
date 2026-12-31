<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

class ReaderResource extends Resource
{
    private const array SAID = ['reads' => 'Reads', 'left' => 'Said no', 'silent' => 'Has not confirmed'];

    protected static ?string $model = Reader::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-user-heart-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Letters';

    protected static ?string $modelLabel = 'reader';

    protected static ?string $slug = 'bloxent-letters-readers';

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('mail')->label('Address')->searchable(),
                TextColumn::make('said')->label('State')->state(fn (Reader $record): string => self::SAID[$record->said()])->color(fn (Reader $record): string => ['reads' => 'success', 'left' => 'danger', 'silent' => 'gray'][$record->said()]),
                TextColumn::make('confirmed_at')->label('Since')->date()->sortable(),
            ])
            ->filters([SelectFilter::make('said')->label('State')->options(self::SAID)->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                'reads' => $query->wants(),
                'left' => $query->whereNotNull('left_at'),
                'silent' => $query->whereNull('confirmed_at')->whereNull('left_at'),
                default => $query,
            })])
            ->recordActions([DeleteAction::make()->label('Forget')->modalHeading('Forget this address')->modalDescription('Also that it said no. Only when its owner asks for that.')]);
    }

    public static function getPages(): array
    {
        return ['index' => ReaderResource\Pages\ListReaders::route('/')];
    }
}

<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources;

use App\Models\NotificationTemplate;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder as Blocks;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use Paymenter\Extensions\Others\BloxentLetters\Models\Design;
use Paymenter\Extensions\Others\BloxentLetters\Own;
use Paymenter\Extensions\Others\BloxentLetters\Parts;
use Paymenter\Extensions\Others\BloxentLetters\Ready;
use Throwable;

/** What the shop itself sends: bills, servers, answers. Built of parts instead of code. */
class OwnResource extends Resource
{
    protected static ?string $model = NotificationTemplate::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-store-2-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Letters';

    protected static ?string $modelLabel = 'letter of the shop';

    protected static ?string $pluralModelLabel = 'letters of the shop';

    protected static ?string $navigationLabel = 'Of the shop';

    protected static ?string $slug = 'bloxent-letters-own';

    protected static ?int $navigationSort = 3;

    /** The rights of Paymenter for these letters count as well. */
    public static function canViewAny(): bool
    {
        return parent::canViewAny() && auth()->user()->hasPermission('admin.bxletters.view');
    }

    public static function canEdit($record): bool
    {
        return parent::canEdit($record) && auth()->user()->hasPermission('admin.bxletters.update');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        $one = $schema->getRecord();
        $spec = $one instanceof NotificationTemplate ? Own::of($one) : ['words' => [], 'link' => null, 'has' => []];
        $words = collect(Own::labels($spec))->map(fn (string $what, string $word): string => '{'.$word.'} '.lcfirst($what))->implode(', ');

        return $schema->columns(1)->components([Grid::make(['default' => 1, 'lg' => 3])->schema([
            Section::make('The letter')->columnSpan(['lg' => 2])->schema([
                TextInput::make('subject')->label('Subject')->required()->maxLength(200)->helperText("Filled in by the shop: $words."),
                Blocks::make('parts')->label('Parts')->blocks(Parts::ownBlocks($spec))->required()->collapsible()->cloneable()->addActionLabel('Add a part')->blockNumbers(false),
            ]),
            Section::make('Under the bell')->description('The same news in the account of the customer, and on their phone if they want that.')->columnSpan(['lg' => 1])->schema([
                TextInput::make('title')->label('Title')->maxLength(150)->placeholder('As it was'),
                TextInput::make('words')->label('Words')->maxLength(600)->placeholder('As they were'),
                Select::make('tongue')->label('Days are written in')->options(Ready::TONGUES)->required()->selectablePlaceholder(false),
            ]),
        ])]);
    }

    public static function table(Table $table): Table
    {
        $designs = fn () => once(fn () => Design::all()->keyBy('key'));
        $state = fn (NotificationTemplate $one): string => ! isset($designs()[$one->key]) ? 'As it came' : (Own::isOurs($one, $designs()[$one->key]) ? 'Your design' : 'Changed elsewhere');

        return $table->defaultSort('id')->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('key')->label('When')->formatStateUsing(fn (NotificationTemplate $record): string => Own::of($record)['about'])->searchable()->wrap()->description(fn (NotificationTemplate $record): ?string => $record->enabled ? null : 'Turned off'),
                TextColumn::make('state')->label('State')->state($state)->color(fn (string $state): string => ['Your design' => 'success', 'Changed elsewhere' => 'warning'][$state] ?? 'gray'),
            ])
            ->recordActions([EditAction::make(), ActionGroup::make([
                Action::make('look')->label('Look')->icon('ri-eye-line')->visible(fn (NotificationTemplate $record): bool => $state($record) === 'Your design')->modalHeading('How it looks')->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalContent(fn (NotificationTemplate $record) => view('bxletters::look', ['title' => ($one = Own::sample($record, Own::form($record)))->title, 'html' => $one->whole()])),
                Action::make('try')->label('Send it to me')->icon('ri-mail-line')->visible(fn (NotificationTemplate $record): bool => $state($record) === 'Your design' && static::canEdit($record))->action(function (NotificationTemplate $record): void {
                    try {
                        Mail::to(auth()->user()->email)->send(Own::sample($record, Own::form($record)));
                        Notification::make()->title('On its way to '.auth()->user()->email)->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('It could not be sent')->body(mb_substr($e->getMessage(), 0, 300))->danger()->send();
                    }
                }),
                Action::make('back')->label('As it was before')->icon('ri-history-line')->color('danger')->visible(fn (NotificationTemplate $record): bool => isset($designs()[$record->key]) && static::canEdit($record))->requiresConfirmation()
                    ->modalDescription(fn (NotificationTemplate $record): string => $state($record) === 'Changed elsewhere' ? 'Somebody changed this letter elsewhere since then. That stays, only your design here is forgotten.' : 'Your design is deleted, and the letter says again what it said before.')
                    ->action(fn (NotificationTemplate $record) => Own::back($record)),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => OwnResource\Pages\ListOwn::route('/'), 'edit' => OwnResource\Pages\EditOwn::route('/{record}/edit')];
    }
}

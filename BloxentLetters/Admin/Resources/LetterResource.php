<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Admin\Resources;

use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\Builder as Blocks;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;
use Paymenter\Extensions\Others\BloxentLetters\Models\Sent;
use Paymenter\Extensions\Others\BloxentLetters\Parts;
use Paymenter\Extensions\Others\BloxentLetters\Post;
use Throwable;

/** Letters to many. */
class LetterResource extends Resource
{
    protected static ?string $model = Letter::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-mail-send-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Letters';

    protected static ?string $modelLabel = 'letter';

    protected static ?string $navigationLabel = 'News';

    protected static ?string $slug = 'bloxent-letters';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('trigger');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([Grid::make(['default' => 1, 'lg' => 3])->schema([
            self::inside(),
            Section::make('Who gets it')->columnSpan(['lg' => 1])->schema([
                Select::make('to')->label('Written to')->options(['readers' => 'Who asked for letters', 'customers' => 'Who bought something and has not said no'])->default('readers')->required()->selectablePlaceholder(false)
                    ->helperText('The second is allowed in many countries only for offers like what they bought. Ask somebody who knows the law where you are.'),
                Select::make('who')->label('Of them')->options(Letter::WHO)->default('all')->required()->selectablePlaceholder(false),
                Select::make('products')->label('Only with a running service of')->multiple()->options(fn () => Product::orderBy('name')->pluck('name', 'id')),
                ...self::coupon(),
            ]),
        ])]);
    }

    public static function inside(): Section
    {
        return Section::make('The letter')->columnSpan(['lg' => 2])->schema([
            TextInput::make('title')->label('Name for yourself')->required()->maxLength(150),
            TextInput::make('subject')->label('Subject')->required()->maxLength(200)->helperText('Filled in for each person: '.collect(Parts::WORDS)->map(fn (string $what, string $word): string => '{'.$word.'} '.lcfirst($what))->implode(', ').'.'),
            Blocks::make('parts')->label('Parts')->blocks(Parts::blocks())->required()->collapsible()->cloneable()->addActionLabel('Add a part')->blockNumbers(false),
        ]);
    }

    public static function coupon(): array
    {
        return [
            TextInput::make('percent')->label('A coupon for each person, percent')->integer()->minValue(1)->maxValue(100)->placeholder('None')->helperText('Made when the letter goes out, good once, for the first bill. Show it with the part "Their own coupon".'),
            TextInput::make('percent_days')->label('Good for days')->integer()->minValue(1)->maxValue(365)->default(7),
        ];
    }

    /** @return list<Action> */
    public static function both(): array
    {
        return [
            Action::make('look')->label('Look')->icon('ri-eye-line')->color('gray')->modalHeading('How it looks')->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalContent(fn (Letter $record) => view('bxletters::look', ['title' => ($one = Post::sample($record, auth()->user()))->title, 'html' => $one->whole()])),
            Action::make('try')->label('Send it to me')->icon('ri-mail-line')->color('gray')->authorize('create', Letter::class)->action(function (Letter $record): void {
                try {
                    Post::try($record, auth()->user());
                    Notification::make()->title('On its way to '.auth()->user()->email)->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('It could not be sent')->body(mb_substr($e->getMessage(), 0, 300))->danger()->send();
                }
            }),
        ];
    }

    public static function table(Table $table): Table
    {
        $made = fn (array $states) => fn (Builder $q) => $q->whereIn('state', $states);

        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->withCount(['sent as all_count', 'sent as sent_count' => $made(['sent']), 'sent as lost_count' => $made(['failed'])]))
            ->columns([
                TextColumn::make('title')->searchable()->description(fn (Letter $record): string => $record->subject)->wrap(),
                TextColumn::make('state')->formatStateUsing(fn (string $state): string => Letter::STATES[$state] ?? $state)->color(fn (string $state): string => ['sent' => 'success', 'sending' => 'warning', 'planned' => 'warning'][$state] ?? 'gray')->description(fn (Letter $record): ?string => $record->send_at?->isoFormat('lll')),
                TextColumn::make('sent_count')->label('Sent')->formatStateUsing(fn (Letter $record): string => $record->state === 'draft' ? '-' : "$record->sent_count of $record->all_count")->description(fn (Letter $record): ?string => $record->lost_count ? "$record->lost_count failed" : null),
                TextColumn::make('presses')->label('Links pressed'),
            ])
            ->recordActions([
                ...self::both(),
                Action::make('send')->label('Send')->icon('ri-send-plane-line')->authorize('update')->visible(fn (Letter $record): bool => $record->state === 'draft')
                    ->modalHeading('Send this letter')->modalDescription(function (Letter $record): string {
                        $n = $record->count();

                        return $n.($n === 1 ? ' person gets it. ' : ' people get it. ').'It takes about '.max(1, (int) ceil($n / Post::$settings['pace'])).' minutes. What has gone out cannot be taken back.';
                    })
                    ->schema([DateTimePicker::make('send_at')->label('When')->default(fn () => now())->required()])
                    ->action(function (Letter $record, array $data): void {
                        if (config('settings.mail_disable')) {
                            Notification::make()->title('E-mail is turned off in the settings of the shop')->danger()->send();

                            return;
                        }
                        $record->update(['state' => 'planned', 'send_at' => $data['send_at']]);
                        Notification::make()->title('It goes out by itself from '.$record->send_at->isoFormat('lll'))->success()->send();
                    }),
                Action::make('stop')->label('Stop')->color('danger')->authorize('create', Letter::class)->visible(fn (Letter $record): bool => in_array($record->state, ['planned', 'sending'], true))->requiresConfirmation()->modalDescription('Who has it already keeps it. Nobody else gets it.')
                    ->action(function (Letter $record): void {
                        if ($record->state === 'planned') {
                            $record->update(['state' => 'draft', 'send_at' => null]);

                            return;
                        }
                        $record->update(['state' => 'stopped']);
                        Sent::where('letter_id', $record->id)->where('state', 'waiting')->update(['state' => 'left']);
                    }),
                EditAction::make(),
                ReplicateAction::make()->label('Copy')->authorize('create', Letter::class)->excludeAttributes(['all_count', 'sent_count', 'lost_count'])->beforeReplicaSaved(function (Letter $replica): void {
                    $replica->state = 'draft';
                    $replica->send_at = null;
                    $replica->presses = 0;
                    $replica->title = mb_substr($replica->title, 0, 140).' (copy)';
                }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => LetterResource\Pages\ListLetters::route('/'), 'create' => LetterResource\Pages\CreateLetter::route('/create'), 'edit' => LetterResource\Pages\EditLetter::route('/{record}/edit')];
    }
}

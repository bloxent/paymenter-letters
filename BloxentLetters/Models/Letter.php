<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Models;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A letter to many (no trigger), or one that goes out by itself when something happens. */
class Letter extends Model
{
    public const array TRIGGERS = [
        'cart' => 'Something was left in the cart',
        'bought' => 'The first bill was paid',
        'silent' => 'An account was made, and nothing bought',
        'over' => 'The last service ended',
        'soon' => 'A bill is due soon (hours before)',
        'late' => 'A bill is late (hours after)',
    ];

    /** About a bill of one's own: nobody has to ask for that. */
    public const array NEEDED = ['soon', 'late'];

    public const array WHO = ['all' => 'Everybody of them', 'active' => 'With a running service', 'former' => 'Who had one and has none now', 'never' => 'Who never bought anything'];

    public const array STATES = ['draft' => 'Draft', 'planned' => 'Planned', 'sending' => 'Going out', 'sent' => 'Sent', 'stopped' => 'Stopped'];

    protected $table = 'ext_bloxent_letters';

    protected $guarded = ['id'];

    protected $attributes = ['state' => 'draft', 'to' => 'readers', 'who' => 'all', 'is_active' => false, 'is_news' => true, 'presses' => 0, 'hours' => 24];

    protected $casts = ['parts' => 'array', 'products' => 'array', 'send_at' => 'datetime', 'since' => 'datetime', 'is_active' => 'boolean', 'is_news' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $one): void {
            $one->is_news = ! in_array($one->trigger, self::NEEDED, true);
            // Turned on, it looks forward only: nobody gets a letter about last year.
            if ($one->trigger && $one->is_active && (! $one->getOriginal('is_active') || $one->isDirty('trigger'))) {
                $one->since = now();
            }
        });
    }

    public function sent(): HasMany
    {
        return $this->hasMany(Sent::class);
    }

    /** The accounts it goes to. Readers without an account come on top, see Post. */
    public function people(): Builder
    {
        $running = fn ($q) => $q->where('status', Service::STATUS_ACTIVE);
        $products = array_map(intval(...), $this->products ?? []);

        return User::query()->whereNotNull('email_verified_at')
            ->when($this->to === 'readers', fn ($q) => $q->whereIn('email', Reader::wants()->select('mail')))
            // Those who bought here may be written about the same kind of thing, as long as they have not said no.
            ->when($this->to !== 'readers', fn ($q) => $q->whereHas('invoices', fn ($i) => $i->where('status', 'paid'))->whereNotIn('email', Reader::whereNotNull('left_at')->select('mail')))
            ->when($this->who === 'active' || $products, fn ($q) => $q->whereHas('services', fn ($s) => $running($s)->when($products, fn ($p) => $p->whereIn('product_id', $products))))
            ->when($this->who === 'former', fn ($q) => $q->whereHas('services')->whereDoesntHave('services', $running))
            ->when($this->who === 'never', fn ($q) => $q->whereDoesntHave('invoices', fn ($i) => $i->where('status', 'paid')));
    }

    /** Addresses that only asked for letters. */
    public function others(): ?Builder
    {
        return $this->to === 'readers' && $this->who === 'all' && ! $this->products ? Reader::wants()->whereNotIn('mail', User::select('email')) : null;
    }

    public function count(): int
    {
        return $this->people()->count() + ($this->others()?->count() ?? 0);
    }
}

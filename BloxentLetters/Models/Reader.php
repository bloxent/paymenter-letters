<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** An address, and what its owner said about letters: yes, no, or nothing yet. */
class Reader extends Model
{
    protected $table = 'ext_bloxent_letters_readers';

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected $casts = ['confirmed_at' => 'datetime', 'left_at' => 'datetime', 'asked_at' => 'datetime'];

    public static function for(string $mail): self
    {
        return self::createOrFirst(['mail' => self::clean($mail)], ['token' => Str::random(48)]);
    }

    public static function clean(string $mail): string
    {
        return mb_strtolower(trim($mail));
    }

    public function scopeWants(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('left_at');
    }

    public function leave(): void
    {
        $this->update(['left_at' => $this->left_at ?? now()]);
        Sent::where('mail', $this->mail)->where('state', 'waiting')->whereIn('letter_id', Letter::where('is_news', true)->select('id'))->update(['state' => 'left']);
    }

    public function said(): string
    {
        return $this->left_at ? 'left' : ($this->confirmed_at ? 'reads' : 'silent');
    }
}

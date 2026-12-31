<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One letter to one person. waiting -> queued -> sent, failed or left (not wanted any more when its turn came). */
class Sent extends Model
{
    protected $table = 'ext_bloxent_letters_sent';

    protected $guarded = ['id'];

    protected $casts = ['sent_at' => 'datetime'];

    public function letter(): BelongsTo
    {
        return $this->belongsTo(Letter::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

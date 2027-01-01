<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That something went to a phone, without the words. */
class Text extends Model
{
    public const array STATES = ['waiting' => 'Waits', 'sent' => 'Sent', 'left' => 'Left out', 'failed' => 'Failed'];

    protected $table = 'ext_bloxent_letters_texts';

    protected $guarded = [];

    protected $attributes = ['state' => 'waiting'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

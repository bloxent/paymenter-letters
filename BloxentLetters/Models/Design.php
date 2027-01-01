<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Models;

use Illuminate\Database\Eloquent\Model;

/** How the shop wants one of its own letters, and what stood there before. */
class Design extends Model
{
    protected $table = 'ext_bloxent_letters_designs';

    protected $guarded = [];

    protected $casts = ['made' => 'array', 'old' => 'array'];
}

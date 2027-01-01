<?php

namespace Paymenter\Extensions\Others\BloxentLetters\Models;

use Illuminate\Database\Eloquent\Model;

/** Where one person wants to hear from the shop besides the mailbox. */
class Way extends Model
{
    protected $table = 'ext_bloxent_letters_ways';

    protected $guarded = [];

    protected $hidden = ['goes_to'];

    protected $casts = ['goes_to' => 'encrypted'];
}

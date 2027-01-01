<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use RuntimeException;

/** Too many at once. The other side says how many seconds to wait. */
class Later extends RuntimeException
{
    public function __construct(public int $seconds)
    {
        parent::__construct("Again in $seconds seconds");
    }
}

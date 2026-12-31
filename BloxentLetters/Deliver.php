<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Paymenter\Extensions\Others\BloxentLetters\Models\Sent;
use Throwable;

class Deliver implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // Never by itself a second time: the same letter twice is worse than one that is missing.
    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $sent) {}

    public function handle(): void
    {
        $one = Sent::with(['letter', 'user'])->find($this->sent);
        $one?->state === 'queued' && Post::deliver($one);
    }

    public function failed(?Throwable $e): void
    {
        Sent::whereKey($this->sent)->where('state', 'queued')->update(['state' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 240)]);
    }
}

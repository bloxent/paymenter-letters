<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Paymenter\Extensions\Others\BloxentLetters\Models\Text;
use Throwable;

class TextOut implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // More than once only when the other side asked us to wait.
    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(public int $text, public string $words) {}

    public function handle(): void
    {
        $text = Text::find($this->text);
        if ($text?->state !== 'waiting') {
            return;
        }
        try {
            Ways::out($text, $this->words);
        } catch (Later $e) {
            $this->attempts() < $this->tries && $this->job ? $this->release($e->seconds) : $text->update(['state' => 'failed', 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $text->update(['state' => 'failed', 'error' => $e instanceof Refused ? mb_substr($e->getMessage(), 0, 240) : $e::class]);
        }
    }
}

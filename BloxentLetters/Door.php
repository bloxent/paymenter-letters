<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Paymenter\Extensions\Others\BloxentLetters\Models\Letter;
use Paymenter\Extensions\Others\BloxentLetters\Models\Reader;

/** The addresses that stand in letters. */
class Door
{
    /** Pressed in the first letter: now it is sure that the mailbox belongs to whoever asked. */
    public function yes(string $token): RedirectResponse
    {
        $reader = Reader::where('token', $token)->firstOrFail();
        $reader->update(['confirmed_at' => $reader->confirmed_at ?? now(), 'left_at' => null]);

        return redirect()->route('bxletters.index')->with('bxletters', 'welcome');
    }

    /** Opening it changes nothing: programs that look at links beforehand would sign everybody out. */
    public function ask(string $token): View
    {
        return view('bxletters::leave', ['reader' => Reader::where('token', $token)->firstOrFail(), 'done' => false]);
    }

    public function no(Request $request, string $token): Response
    {
        $reader = Reader::where('token', $token)->firstOrFail();
        $reader->leave();

        return response()->view('bxletters::leave', ['reader' => $reader, 'done' => true]);
    }

    /** Counts that a link was pressed, not by whom. The signature makes sure that it only leads where the shop has sent people. */
    public function go(Request $request, int $letter): RedirectResponse
    {
        $to = (string) $request->query('to');
        abort_unless(preg_match('~^https?://~i', $to) === 1, 404);
        Letter::whereKey($letter)->increment('presses');

        return redirect()->away($to);
    }
}

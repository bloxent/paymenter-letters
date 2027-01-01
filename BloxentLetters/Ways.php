<?php

namespace Paymenter\Extensions\Others\BloxentLetters;

use App\Models\Invoice;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentLetters\Models\Text;
use Paymenter\Extensions\Others\BloxentLetters\Models\Way;
use Throwable;

/** What stands under the bell goes to the phone as well: by Telegram, and by SMS when it is urgent. */
final class Ways
{
    public const array MAKERS = ['none' => 'Nobody', 'twilio' => 'Twilio', 'seven' => 'seven.io', 'vonage' => 'Vonage', 'own' => 'An address of your own'];

    /** @var array{telegram: string, maker: string, id: string, key: string, from: string, url: string, about: list<string>, most: int, paid: bool, begin: list<string>} */
    public static array $settings = ['telegram' => '', 'maker' => 'none', 'id' => '', 'key' => '', 'from' => '', 'url' => '', 'about' => [], 'most' => 5, 'paid' => true, 'begin' => []];

    /** Which letter is being sent right now: the notice itself does not say it. */
    public static ?string $about = null;

    public static function has(string $kind): bool
    {
        return $kind === 'telegram' ? self::$settings['telegram'] !== '' : match (self::$settings['maker']) {
            'twilio', 'vonage' => self::$settings['id'] !== '' && self::$settings['key'] !== '' && self::$settings['from'] !== '',
            'seven' => self::$settings['key'] !== '',
            'own' => str_starts_with(self::$settings['url'], 'https://'),
            default => false,
        };
    }

    public static function any(): bool
    {
        return self::has('telegram') || self::has('sms');
    }

    /** A notice was written for somebody. */
    public static function tell(Notification $notice): void
    {
        [$about, self::$about] = [self::$about, null];
        if (! self::any()) {
            return;
        }
        $line = fn (?string $text): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5)));
        [$title, $body] = [$line($notice->title), $line($notice->body)];
        $url = preg_match('~^https?://~i', (string) $notice->url) ? (string) $notice->url : '';
        foreach (Way::where('user_id', $notice->user_id)->get() as $way) {
            if (! self::has($way->kind) || ($way->kind === 'sms' && ! in_array($about, self::$settings['about'], true))) {
                continue;
            }
            $text = Text::create(['user_id' => $notice->user_id, 'kind' => $way->kind, 'about' => $about]);
            $words = $way->kind === 'sms' ? Str::limit("$title. $body", 240, '') : Str::limit(trim("$title\n$body"), 3000);
            TextOut::dispatch($text->id, trim($words."\n".$url))->afterCommit();
        }
    }

    /** @throws Refused */
    public static function out(Text $text, string $words): void
    {
        $way = Way::where(['user_id' => $text->user_id, 'kind' => $text->kind])->first();
        // A day has room for so many: a shop that goes wild costs nobody a fortune.
        if (! $way || ($text->kind === 'sms' && Text::where(['user_id' => $text->user_id, 'kind' => 'sms', 'state' => 'sent'])->where('created_at', '>', now()->subDay())->count() >= self::$settings['most'])) {
            $text->update(['state' => 'left']);

            return;
        }
        if ($text->kind === 'sms') {
            self::sms($way->goes_to, $words);
        } else {
            $answer = self::telegram('sendMessage', ['chat_id' => $way->goes_to, 'text' => $words, 'link_preview_options' => ['is_disabled' => true]]);
            if ($answer['code'] === 403) {
                // They blocked the bot there, and that is an answer.
                $way->delete();
                $text->update(['state' => 'left', 'error' => 'They stopped the bot']);

                return;
            }
            $answer['code'] === 429 && throw new Later(max(5, min(900, (int) ($answer['wait'] ?? 30))));
            $answer['ok'] || throw new Refused('Telegram said no: '.$answer['why']);
        }
        $text->update(['state' => 'sent']);
    }

    /** @return array{ok: bool, code: int, why: string, wait: ?int, result: mixed} The key of the bot stands in the address, so no error ever shows it. */
    public static function telegram(string $what, array $with = []): array
    {
        try {
            $answer = Http::timeout(15)->connectTimeout(5)->withoutRedirecting()->asJson()->acceptJson()->post('https://api.telegram.org/bot'.self::$settings['telegram']."/$what", $with);
        } catch (Throwable) {
            return ['ok' => false, 'code' => 0, 'why' => 'no answer', 'wait' => null, 'result' => null];
        }

        return ['ok' => $answer->json('ok') === true, 'code' => $answer->status(), 'why' => Str::limit(is_string($answer->json('description')) ? $answer->json('description') : 'error '.$answer->status(), 150), 'wait' => $answer->json('parameters.retry_after'), 'result' => $answer->json('result')];
    }

    /** The name of the bot, or null when the key is not good. */
    public static function bot(): ?string
    {
        $place = 'bxletters:bot:'.hash('sha256', self::$settings['telegram']);
        if ($name = Cache::get($place)) {
            return $name;
        }
        $name = self::telegram('getMe')['result']['username'] ?? null;
        is_string($name) && preg_match('/^\w{3,64}$/', $name) ? Cache::put($place, $name, 86400) : $name = null;

        return $name;
    }

    /** The address that opens the bot and says who comes, good once for a quarter of an hour. */
    public static function door(User $user): ?string
    {
        if (! $bot = self::bot()) {
            return null;
        }
        Cache::put('bxletters:tg:'.hash('sha256', $word = Str::random(40)), ['user' => $user->id, 'tongue' => app()->getLocale()], 900);
        Cache::put('bxletters:tg-waits', true, 960);

        return "https://t.me/$bot?start=$word";
    }

    /** What people wrote to the bot. Asked by us, so it works for shops that nobody can reach from outside too. */
    public static function listen(): void
    {
        if (! self::has('telegram') || ! (Cache::has('bxletters:tg-waits') || Way::where('kind', 'telegram')->exists())) {
            return;
        }
        Cache::lock('bxletters:tg-ask', 40)->get(function (): void {
            $mark = 'bxletters:tg-last:'.hash('sha256', self::$settings['telegram']);
            for ($round = 0; $round < 5; $round++) {
                $answer = self::telegram('getUpdates', ['offset' => (int) Cache::get($mark, 0), 'limit' => 100, 'timeout' => 0, 'allowed_updates' => ['message']]);
                $all = $answer['ok'] && is_array($answer['result']) ? $answer['result'] : [];
                foreach ($all as $one) {
                    is_int($one['update_id'] ?? null) && Cache::forever($mark, $one['update_id'] + 1);
                    is_array($one['message'] ?? null) && self::heard($one['message']);
                }
                if (count($all) < 100) {
                    return;
                }
            }
        });
    }

    private static function heard(array $message): void
    {
        $chat = $message['chat']['id'] ?? null;
        $said = trim((string) (is_string($message['text'] ?? null) ? $message['text'] : ''));
        // A group is not a person.
        if (! is_int($chat) || ($message['chat']['type'] ?? '') !== 'private') {
            return;
        }
        if (preg_match('~^/start ([A-Za-z0-9]{40})$~', $said, $m) && is_array($who = Cache::pull('bxletters:tg:'.hash('sha256', $m[1]))) && User::whereKey($who['user'])->exists()) {
            Way::updateOrCreate(['user_id' => $who['user'], 'kind' => 'telegram'], ['goes_to' => (string) $chat, 'name' => mb_substr((string) ($message['chat']['first_name'] ?? ''), 0, 80) ?: null]);
            self::telegram('sendMessage', ['chat_id' => $chat, 'text' => __('bxletters::w.w_hello', ['shop' => config('app.name')], $who['tongue'])]);
        } elseif (preg_match('~^/stop\b~i', $said)) {
            $gone = Way::where('kind', 'telegram')->get()->filter(fn (Way $one): bool => $one->goes_to === (string) $chat)->each->delete();
            $gone->isNotEmpty() && self::telegram('sendMessage', ['chat_id' => $chat, 'text' => __('bxletters::w.w_bye', [], Ready::tongue((string) ($message['from']['language_code'] ?? 'en')))]);
        }
    }

    /** "+43 660 / 123" as "+43660123". */
    public static function phone(string $typed): string
    {
        $typed = strtr(trim($typed), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $phone = (string) preg_replace(['/[\s().\/\-\x{200e}\x{200f}]+/u', '/^00/'], ['', '+'], $typed);
        preg_match('/^\+[1-9]\d{7,14}$/', $phone) || throw new Refused('w_bad_phone');
        $begin = self::$settings['begin'];
        $begin && ! Str::startsWith($phone, $begin) && throw new Refused('w_no_country');

        return $phone;
    }

    /** A code to a number that somebody says is theirs. Each one costs money, so there are many walls before it. */
    public static function code(User $user, string $typed): string
    {
        $phone = self::phone($typed);
        if (self::$settings['paid'] && ! Invoice::where(['user_id' => $user->id, 'status' => Invoice::STATUS_PAID])->exists()) {
            throw new Refused('w_no_bill');
        }
        foreach ([["user:$user->id", 3, 86400], ['phone:'.hash('sha256', $phone), 3, 86400], ['all', 60, 3600]] as [$who, $most, $time]) {
            RateLimiter::attempt("bxletters:sms:$who", $most, fn (): bool => true, $time) || throw new Refused('w_slow');
        }
        $code = (string) random_int(100000, 999999);
        try {
            self::sms($phone, __('bxletters::w.w_sms_code', ['shop' => config('app.name'), 'code' => $code]));
        } catch (Refused $e) {
            Text::create(['user_id' => $user->id, 'kind' => 'sms', 'about' => 'code', 'state' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 240)]);
            throw new Refused('w_not_sent');
        }
        Text::create(['user_id' => $user->id, 'kind' => 'sms', 'about' => 'code', 'state' => 'sent']);
        Cache::put("bxletters:code:$user->id", ['phone' => encrypt($phone), 'code' => Hash::make($code)], 600);
        RateLimiter::clear("bxletters:guess:$user->id");

        return $phone;
    }

    public static function prove(User $user, string $typed): void
    {
        $now = Cache::get("bxletters:code:$user->id");
        $code = preg_replace('/\D/', '', strtr($typed, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        if (! $now || ! RateLimiter::attempt("bxletters:guess:$user->id", 5, fn (): bool => true, 600) || ! Hash::check((string) $code, $now['code'])) {
            throw new Refused('w_wrong');
        }
        Cache::forget("bxletters:code:$user->id");
        $phone = decrypt($now['phone']);
        Way::updateOrCreate(['user_id' => $user->id, 'kind' => 'sms'], ['goes_to' => $phone, 'name' => '… '.substr($phone, -3)]);
    }

    /** @throws Refused */
    public static function sms(string $phone, string $words): void
    {
        ['maker' => $maker, 'id' => $id, 'key' => $key, 'from' => $from, 'url' => $url] = self::$settings;
        self::has('sms') || throw new Refused('Nobody is entered who sends text messages.');
        $ask = fn () => Http::timeout(20)->connectTimeout(6)->withoutRedirecting()->acceptJson();
        try {
            [$fine, $why] = match ($maker) {
                'twilio' => self::read($ask()->withBasicAuth($id, $key)->asForm()->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($id).'/Messages.json', ['To' => $phone, 'Body' => $words] + (str_starts_with($from, 'MG') ? ['MessagingServiceSid' => $from] : ['From' => $from])), fn (Response $r): bool => $r->successful() && is_string($r->json('sid')), 'message'),
                'seven' => self::read($ask()->withHeaders(['X-Api-Key' => $key])->asForm()->post('https://gateway.seven.io/api/sms', array_filter(['to' => $phone, 'text' => $words, 'from' => $from])), fn (Response $r): bool => $r->successful() && (string) $r->json('success') === '100', 'success'),
                'vonage' => self::read($ask()->withBasicAuth($id, $key)->asForm()->post('https://rest.nexmo.com/sms/json', ['from' => $from, 'to' => ltrim($phone, '+'), 'text' => $words] + (preg_match('/[^\x00-\x7f]/', $words) ? ['type' => 'unicode'] : [])), fn (Response $r): bool => $r->successful() && (string) $r->json('messages.0.status') === '0', 'messages.0.error-text'),
                'own' => self::read($ask()->withToken($key)->asJson()->post($url, ['to' => $phone, 'from' => $from, 'text' => $words]), fn (Response $r): bool => $r->successful(), 'message'),
            };
        } catch (Throwable) {
            throw new Refused(self::MAKERS[$maker].' did not answer.');
        }
        $fine || throw new Refused(self::MAKERS[$maker].' said no: '.$why);
    }

    /** @return array{bool, string} */
    private static function read(Response $answer, callable $fine, string $where): array
    {
        $why = is_array($answer->json()) ? $answer->json($where) : null;

        return [$fine($answer), Str::limit(is_scalar($why) ? (string) $why : 'error '.$answer->status(), 150)];
    }
}

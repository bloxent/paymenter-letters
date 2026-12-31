<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! class_exists(PHPUnit\Framework\Assert::class)) require '/tmp/bx-assert.php';
use App\Models\{Cart, Category, Coupon, Currency, Invoice, Order, Product, Role, Service, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Event, Mail, RateLimiter, Route, Schema, URL};
use Illuminate\Support\{Carbon, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentLetters\{Ask, BloxentLetters, Deliver, LetterMail, Look, Parts, Post, Ready};
use Paymenter\Extensions\Others\BloxentLetters\Admin\Resources\{LetterResource, ReaderResource, StepResource};
use Paymenter\Extensions\Others\BloxentLetters\Livewire\{Join, Subscribe};
use Paymenter\Extensions\Others\BloxentLetters\Models\{Letter, Reader, Sent};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what: wanted ".json_encode($want).', got '.Str::limit(json_encode($got), 300)."\n";
}
function has(string $what, string $needle, string $in, bool $yes = true): void { is($what, $yes, str_contains($in, $needle)); }

if (! Schema::hasTable('ext_bloxent_letters_sent')) { echo "Turn the extension on first.\n"; exit(1); }
$code = 1;
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
// What waits for the end of an answer runs once, as in a real shop, and not again after each of the next ones.
Illuminate\Support\Facades\Event::listen(Illuminate\Foundation\Events\Terminating::class, fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app()));
try {
    Mail::fake(); $cur = Currency::first()->code; $css = '.mine{color:red}';
    config($ours = ['queue.default' => 'sync', 'settings.default_currency' => $cur, 'settings.mail_disable' => false, 'settings.mail_css' => $css]); Event::listen(Illuminate\Routing\Events\RouteMatched::class, fn () => config($ours));
    foreach (['127.0.0.1', ''] as $ip) RateLimiter::clear("bxletters:$ip");
    Letter::query()->delete(); Reader::query()->delete();
    if (! Route::has('bxletters.index')) (new BloxentLetters([]))->boot();
    Route::getRoutes()->refreshNameLookups(); Post::$settings = ['address' => 'House, Street 1', 'pace' => 100, 'quiet' => 0];
    $person = fn (?int $role = null, bool $sure = true) => tap(User::create(['first_name' => '<b>Ana</b>', 'last_name' => 'T', 'email' => Str::random(12).'@Example.com', 'password' => Str::random(30)]), fn ($u) => $u->forceFill(['role_id' => $role, 'email_verified_at' => $sure ? now() : null])->save())->fresh();
    $category = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]); $p = Product::create(['name' => 'Box & Co', 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => $category->id]); $plan = $p->plans()->create(['name' => 'm', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']); $plan->prices()->create(['currency_code' => $cur, 'price' => 9]);
    $service = function (User $u, string $state = 'active') use ($p, $plan, $cur) { $o = Order::create(['user_id' => $u->id, 'currency_code' => $cur]); $s = Service::withoutEvents(fn () => $o->services()->create(['user_id' => $u->id, 'currency_code' => $cur, 'product_id' => $p->id, 'plan_id' => $plan->id, 'price' => 9, 'quantity' => 1])); DB::table('services')->where('id', $s->id)->update(['status' => $state]); return $s->fresh(); };
    $bill = function (User $u, string $state, ?Service $s = null, $due = null) use ($cur) { $i = Invoice::withoutEvents(fn () => Invoice::create(['user_id' => $u->id, 'currency_code' => $cur, 'due_at' => $due])); $i->items()->create(['price' => 9, 'quantity' => 1, 'description' => 'x', 'reference_type' => $s ? Service::class : null, 'reference_id' => $s?->id]); DB::table('invoices')->where('id', $i->id)->update(['status' => $state, 'created_at' => now()->subDays(5), 'updated_at' => now()]); return $i->fresh(); };
    $reads = fn (User $u) => tap(Reader::for($u->email))->update(['confirmed_at' => now()]);
    $letter = fn (array $w = []) => Letter::create($w + ['title' => 'T', 'subject' => 'Hi {name}', 'parts' => [['type' => 'text', 'data' => ['text' => '<p>Hello {name} at {shop}</p>']]]])->fresh();
    $mails = fn (?string $to = null) => Mail::sent(LetterMail::class, fn ($m) => $to === null || $m->hasTo(Reader::clean($to))); $states = fn (Letter $l) => $l->sent()->orderBy('id')->pluck('state')->countBy()->all();
    $go = function (Letter $l) { $l->update(['state' => 'planned', 'send_at' => now()]); Post::run(); Post::run(); return $l->fresh(); }; $hours = fn (float $n) => Carbon::setTestNow(now()->addMinutes((int) round($n * 60)));
    $kernel = fn (string $url, string $how = 'GET') => $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($url, $how));

    // Asking for letters.
    $l = Livewire::test(Join::class)->set('mail', 'New@Example.com')->call('join'); is('asked', true, $l->get('done')); is('one letter', 1, $mails('new@example.com')->count()); $r = Reader::where('mail', 'new@example.com')->first(); is('not a reader yet', 'silent', $r->said()); has('the address to press', route('bxletters.yes', $r->token), $mails('new@example.com')->first()->whole());
    $l = Livewire::test(Join::class)->set('mail', 'new@example.com')->call('join'); is('same answer, no second letter', [true, 1], [$l->get('done'), $mails('new@example.com')->count()]); Livewire::test(Join::class)->set('mail', 'nonsense')->call('join')->assertHasErrors('mail');
    is('pressed', true, $kernel(route('bxletters.yes', $r->token))->isRedirect(route('bxletters.index'))); is('now a reader', 'reads', $r->fresh()->said()); $l = Livewire::test(Join::class)->set('mail', 'new@example.com')->call('join'); is('a reader gets the same answer', [true, 1], [$l->get('done'), $mails('new@example.com')->count()]);
    foreach (range(1, 6) as $n) $l = Livewire::test(Join::class)->set('mail', "m$n@example.com")->call('join'); is('not without end', [false, true], [$l->get('done'), $l->errors()->isNotEmpty()]); is('wrong key', 404, $kernel(route('bxletters.yes', 'x'))->getStatusCode());
    // Saying no.
    $page = $kernel(route('bxletters.no', $r->token)); is('looking changes nothing', [200, 'reads'], [$page->getStatusCode(), $r->fresh()->said()]); has('a button', '<button', $page->getContent()); $page = $kernel(route('bxletters.leave', $r->token), 'POST'); is('one press, without a form of ours', [200, 'left'], [$page->getStatusCode(), $r->fresh()->said()]); $r->fresh()->update(['left_at' => null]);
    $a = $person(); $l = Livewire::actingAs($a)->test(Subscribe::class); $l->call('join'); is('in the account', 'reads', Reader::for($a->email)->said()); $l->call('leave'); is('and out', 'left', Reader::for($a->email)->said()); $l->call('join'); $b = $person(null, false); $x = Livewire::actingAs($b)->test(Subscribe::class); try { $x->call('join'); } catch (Throwable) {} is('not with an address that is not proven', 0, Reader::where('mail', Reader::clean($b->email))->count()); Auth::logout();

    // To many. new@ and Ana read.
    $n = $go($one = $letter(['title' => 'News', 'parts' => [['type' => 'text', 'data' => ['text' => '<p onclick="x()">Hello {name} at {shop} <a href="https://x.example/?a=1&amp;b=2">go</a><script>bad()</script> {{ 7*7 }} @php echo 1; @endphp</p>']], ['type' => 'button', 'data' => ['label' => 'Cart', 'url' => '/cart']], ['type' => 'products', 'data' => ['products' => [$p->id]]], ['type' => 'button', 'data' => ['label' => 'Bad', 'url' => 'javascript:alert(1)']]]]));
    is('two got it', ['sent' => 2], $states($one)); is('done', 'sent', $n->state); Post::run(); is('nobody twice', 1, $mails($a->email)->filter(fn ($m) => str_starts_with($m->title, 'Hi '))->count()); $m = $mails($a->email)->last(); $html = $m->whole();
    is('subject', 'Hi <b>Ana</b>', $m->title); has('name is text', '&lt;b&gt;Ana&lt;/b&gt;', $html); has('no script', '<script>bad', $html, false); has('no handler', 'onclick', $html, false); has('not a template', ' 49 ', Parts::html($one, ['name' => 'x', 'shop' => 'y']), false); has('left as written', '{{ 7*7 }}', html_entity_decode($html)); has('no bad address', 'javascript:', $html, false); has('product', 'Box &amp; Co', $html); has('price', '9', $html); has('who writes', 'House, Street 1', $html); has('a way out', route('bxletters.no', Reader::for($a->email)->token), $html); is('and for the mail program', ['<'.route('bxletters.leave', Reader::for($a->email)->token).'>', 'List-Unsubscribe=One-Click'], array_values($m->headers()->text)); has('text for a guest without a name', 'Hello  at', $mails('new@example.com')->last()->inside);
    preg_match_all('~href="([^"]*/letters/go/[^"]*)"~', $html, $h); $h = array_map(fn ($u) => html_entity_decode($u), $h[1]); is('counted links', 3, count($h)); $to = $kernel($h[0]); is('leads there', ['https://x.example/?a=1&b=2', 1], [$to->headers->get('Location'), $one->fresh()->presses]); is('not somewhere else', 403, $kernel(str_replace('x.example', 'evil.example', $h[0]))->getStatusCode());
    // Who.
    $buyer = $person(); $s = $service($buyer); $bill($buyer, 'paid', $s); $was = $person(); $bill($was, 'paid', $service($was, 'cancelled')); foreach ([$buyer, $was] as $u) $reads($u); $not = $person(); $bill($not, 'paid', $service($not)); Reader::for($not->email)->leave(); $quiet = $person(); $bill($quiet, 'paid', $service($quiet));
    is('everybody', 4, $letter()->count()); is('active', 1, $letter(['who' => 'active'])->count()); is('former', 1, $letter(['who' => 'former'])->count()); is('never', 1, $letter(['who' => 'never'])->count()); is('of a product', 1, $letter(['products' => [$p->id]])->count()); $mine = $letter(['to' => 'customers', 'products' => [$p->id]]); is('customers who said nothing too, never those who said no', [true, true, false], [$mine->people()->whereKey($buyer->id)->exists(), $mine->people()->whereKey($quiet->id)->exists(), $mine->people()->whereKey($not->id)->exists()]);
    // Said no in between, stopped, planned, pace.
    $w = $letter(); $w->update(['state' => 'planned', 'send_at' => now()]); Post::address($w); Reader::for($was->email)->leave(); Post::run(); is('no letter after a no', ['sent' => 3, 'left' => 1], collect($states($w))->sortDesc()->all()); Reader::for($was->email)->update(['left_at' => null]);
    $w = $letter(['state' => 'planned', 'send_at' => now()->addHours(2)]); Post::run(); is('not before its time', 0, $w->sent()->count()); $hours(2.1); Post::$settings['pace'] = 3; Post::run(); is('at a pace', ['sent' => 3, 'waiting' => 1], $states($w)); is('still going', 'sending', $w->fresh()->state); Post::run(); is('and the rest', [['sent' => 4], 'sent'], [$states($w), $w->fresh()->state]); Post::$settings['pace'] = 100;
    // One coupon each.
    $w = $go($letter(['percent' => 20, 'percent_days' => 5, 'parts' => [['type' => 'code', 'data' => ['words' => 'For you']]]])); $codes = Coupon::where('value', 20)->where('max_uses', 1)->where('created_at', '>=', now()->subMinute())->pluck('code'); is('a coupon each', [4, 4], [$codes->count(), $codes->unique()->count()]); has('in the letter', $mails($a->email)->last()->inside, $mails($a->email)->last()->inside); is('its own', true, $codes->contains(fn ($c) => str_contains($mails($a->email)->last()->inside, $c)));
    // The provider refuses.
    $w = $letter(['state' => 'planned', 'send_at' => now()]); Post::address($w); $id = $w->sent()->value('id'); Sent::whereKey($id)->update(['state' => 'queued']); (new Deliver($id))->failed(new Exception('refused')); is('said, not hidden', ['failed', 'refused'], [Sent::find($id)->state, Sent::find($id)->error]); Post::run(); is('not tried again', 'failed', Sent::find($id)->state); config(['settings.mail_disable' => true]); $w = $letter(['state' => 'planned', 'send_at' => now()]); Post::run(); is('mail turned off: nothing', 0, $w->sent()->count()); config(['settings.mail_disable' => false]); $w->delete();

    // By themselves.
    $step = fn (string $t, int $h, array $w = []) => $letter($w + ['trigger' => $t, 'hours' => $h, 'is_active' => true, 'subject' => $t, 'parts' => [['type' => 'text', 'data' => ['text' => '<p>{name} {bill} {amount} {service}</p>']], ['type' => 'cart', 'data' => []]]]); $got = fn (User $u, string $t) => $mails($u->email)->filter(fn ($m) => $m->title === $t)->count();
    $cart = function (User $u) use ($p, $plan, $cur) { $c = Cart::create(['user_id' => $u->id, 'currency_code' => $cur]); $c->items()->create(['product_id' => $p->id, 'plan_id' => $plan->id, 'quantity' => 2, 'config_options' => [], 'checkout_config' => []]); return $c; };
    $old = $cart($a); $hours(1); $c1 = $step('cart', 4); $new = $cart($a); $bought = $cart($buyer); $silent = $cart($quiet); $hours(3); Post::run(); is('too early', 0, $got($a, 'cart')); $bought->items()->delete(); $bought->delete(); $hours(1.5); Post::run(); Post::run(); is('once, and not for the one from before', 1, $got($a, 'cart')); has('what is in it', 'Box &amp; Co x 2', $mails($a->email)->last()->inside); is('bought it: nothing', 0, $got($buyer, 'cart')); is('has not asked for letters: nothing', 0, $got($quiet, 'cart'));
    $c1->update(['is_active' => false]); $cart($a); $hours(5); Post::run(); is('turned off', 1, $got($a, 'cart'));
    $step('soon', 48); $step('late', 24); $i = $bill($quiet, 'pending', null, $due = today()->addDays(5)); $at = fn (int $n) => Carbon::setTestNow($due->copy()->addHours($n)); $at(-49); Post::run(); is('not yet', 0, $got($quiet, 'soon')); $at(-47); Post::run(); Post::run(); is('a bill needs no permission', 1, $got($quiet, 'soon')); has('how much', (string) $i->formattedRemaining, $mails($quiet->email)->last()->inside); is('no way out of bills', [], $mails($quiet->email)->last()->headers()->text); $j = $bill($a, 'pending', null, $due);
    $at(20); Post::run(); is('on its day it is not late', 0, $got($quiet, 'late')); $at(47); Post::run(); is('late: not yet', 0, $got($quiet, 'late')); $at(49); DB::table('invoices')->where('id', $j->id)->update(['status' => 'paid']); Post::run(); is('late', [1, 0], [$got($quiet, 'late'), $got($a, 'late')]);
    $step('bought', 2); $step('silent', 2); $step('over', 2); $n1 = $person(); $reads($n1); $bill($n1, 'paid', $service($n1)); $n2 = $person(); $reads($n2); $n3 = $person(); $reads($n3); $s3 = $service($n3, 'cancelled'); $bill($n3, 'paid', $s3); DB::table('services')->where('id', $s3->id)->update(['updated_at' => now()]); DB::table('services')->where('id', $s->id)->update(['status' => 'cancelled', 'updated_at' => now()]); $service($buyer); $hours(2.2); Post::run(); Post::run(); is('first bill paid', [1, 0], [$got($n1, 'bought'), $got($n2, 'bought')]); is('never bought', [0, 1], [$got($n1, 'silent'), $got($n2, 'silent')]); is('ended', [1, 0], [$got($n3, 'over'), $got($buyer, 'over')]);
    Post::$settings['quiet'] = 3; $step('silent', 3, ['subject' => 'again']); $n4 = $person(); $reads($n4); Letter::where('subject', 'silent')->update(['hours' => 1]); $hours(1.2); Post::run(); $hours(2); Post::run(); is('not two in three days', [1, 0], [$got($n4, 'silent'), $got($n4, 'again')]);
    $hours(24 * 91); Letter::whereNotNull('trigger')->update(['is_active' => false]); Post::run(); is('forgotten after 90 days, but not that it went out', [0, true], [Sent::whereNotNull('mail')->count(), Sent::count() > 10]);

    // Looks.
    \App\Providers\SettingsProvider::getSettings(true); $was = config('settings'); $whole = Post::sample($one, $a)->whole(); is('settings of the shop stay', [true, []], [$was instanceof Illuminate\Support\Collection, array_diff_key($was->all(), collect(config('settings'))->all())]); has('in the frame of the shop', '<html', $whole); has('and its end', 'All rights reserved', $whole); config($ours);
    Look::$is = ['on' => true, 'accent' => 'hsl(80, 100%, 60%)', 'ground' => '#101418', 'paper' => '#fff', 'corner' => 14]; Look::wear(); Look::wear(); $now = config('settings.mail_css'); is('what the shop has stays, ours once', [true, 1], [str_starts_with($now, $css), substr_count($now, 'bxletters')]); has('dark words on a light button', 'color:#101216', $now); has('a light link is not used on white', '.inner-body a:not(.button){color:#16181d', $now); Look::$is['on'] = false; Look::wear(); is('and off again', $css, config('settings.mail_css'));
    is('colours', [[255, 0, 0], [0, 255, 0], [10, 20, 30], null], [Look::rgb('#f00'), Look::rgb('hsl(120,100%,50%)'), Look::rgb('rgb(10, 20, 30)'), Look::rgb('red;}')]); Look::$is = ['on' => true, 'accent' => '#2563eb', 'ground' => null, 'paper' => null, 'corner' => 12];
    has('the letters of Paymenter as well', 'bxletters', view('components.mail.base', ['body' => 'Hello', 'data' => []])->render().config('settings.mail_css'));

    // Words, ready letters.
    Letter::whereNotNull('trigger')->delete(); foreach (['ar', 'de', 'es', 'fr', 'ru', 'zh', 'en'] as $lang) { app()->setLocale($lang); has("words in $lang", 'bxletters::t.', Livewire::actingAs($a)->test(Subscribe::class)->html().Livewire::test(Join::class)->html().$kernel(route('bxletters.no', $r->token))->getContent(), false); }
    app()->setLocale('ar'); is('ready ones', 6, Ready::put()); is('not twice', 0, Ready::put()); is('all off', 0, Letter::where('is_active', true)->count()); $all = Letter::whereNotNull('trigger')->get()->map(fn ($x) => Post::sample($x, $a)->title.Post::sample($x, $a)->whole())->implode(''); has('no words missing', 'bxletters::t.', $all, false); is('all filled in', 0, preg_match('/\{(name|shop|bill|amount|due|service|code)\}/', $all)); has('from the right', 'dir="rtl"', $all); app()->setLocale('en');

    // The admin area.
    $role = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['*']]); $none = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['admin.orders.view']]); $see = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['admin.bxletters.view']]); $boss = $person($role->id); $clerk = $person($none->id); $eye = $person($see->id);
    filament()->setCurrentPanel(filament()->getPanel('admin')); Auth::login($clerk); is('closed without the right', [false, false, false], [LetterResource::canViewAny(), StepResource::canViewAny(), ReaderResource::canViewAny()]); is('what is sent stays as it was', [false, true], [$boss->can('update', $one->fresh()), $boss->can('update', $letter())]);
    Auth::login($eye); $d = $letter(['title' => 'Draft']); Livewire::test(LetterResource\Pages\ListLetters::class)->assertTableActionHidden('send', $d)->assertTableActionHidden('try', $d); Auth::login($boss);
    foreach ([LetterResource\Pages\ListLetters::class, LetterResource\Pages\CreateLetter::class, StepResource\Pages\ListSteps::class, StepResource\Pages\CreateStep::class, ReaderResource\Pages\ListReaders::class] as $c) is(class_basename($c), true, strlen(Livewire::test($c)->html()) > 500); is('edit', true, strlen(Livewire::test(LetterResource\Pages\EditLetter::class, ['record' => $d->id])->html()) > 500);
    $k = $mails()->count(); $t = Livewire::test(LetterResource\Pages\ListLetters::class); $t->callTableAction('try', $d); is('sent to myself', $k + 1, $mails()->count()); $t->mountTableAction('look', $d); $t->unmountTableAction(); $t->callTableAction('send', $d, ['send_at' => now()->toDateTimeString()]); is('planned', 'planned', $d->fresh()->state); $t->callTableAction('stop', $d); is('back to a draft', 'draft', $d->fresh()->state); Post::address($go($d)); $t->callTableAction('replicate', $d->fresh()); is('a copy begins anew', 'draft', Letter::latest('id')->first()->state);
    $t = Livewire::test(ReaderResource\Pages\ListReaders::class)->mountAction('add'); foreach (['mails' => "one@example.org\nnonsense\n".Reader::clean($not->email)."\nONE@example.org", 'asked' => true] as $key => $value) $t->set("mountedActions.0.data.$key", $value); $t->callMountedAction(); is('added, but nobody who said no', ['reads', 'left', 0], [Reader::for('one@example.org')->said(), Reader::for($not->email)->said(), Reader::where('mail', 'nonsense')->count()]);
    // The whole pages.
    Auth::logout(); $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite { public function __invoke($entrypoints, $buildDirectory = null) { return new Illuminate\Support\HtmlString(''); } });
    is('page for guests', 200, $kernel(route('bxletters.index'))->getStatusCode()); $home = $kernel(route('home'))->getContent(); is('the field stands once at the foot', 1, substr_count($home, 'wire:submit="join"')); $foot = fn () => count(array_filter(Event::dispatch('roost.foot'), fn ($x) => is_array($x) && $x['view']->name() === 'bxletters::foot')); Auth::login($a); Reader::for($a->email)->leave(); is('and in an account that does not read', 1, $foot()); Reader::for($a->email)->update(['left_at' => null, 'confirmed_at' => now()]); is('not for who reads them', 0, $foot());
    $code = $bad ? 1 : 0;
} catch (Throwable $e) {
    $code = 1; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1200)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($code);

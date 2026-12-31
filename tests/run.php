<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! class_exists(PHPUnit\Framework\Assert::class)) require '/tmp/bx-assert.php';
use App\Models\{Category, Currency, Invoice, Order, Product, Role, Service, Ticket, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Cache, DB, Event, Mail, Schema};
use Illuminate\Support\{Carbon, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentInsights\{BloxentInsights, Numbers, Week};
use Paymenter\Extensions\Others\BloxentInsights\Admin\Pages\Insights;

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what: wanted ".json_encode($want, 256).', got '.Str::limit(json_encode($got, 256), 300)."\n";
}
function has(string $what, string $needle, string $in, bool $yes = true): void { is($what, $yes, str_contains($in, $needle)); }

if (! Schema::hasTable('ext_bloxent_insights_days')) { echo "Turn the extension on first.\n"; exit(1); }
DB::beginTransaction();
// What waits for the end of an answer runs once, as in a real shop, and not again after each of the next ones.
Illuminate\Support\Facades\Event::listen(Illuminate\Foundation\Events\Terminating::class, fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app()));
try {
    config(['cache.default' => 'array']); Mail::fake(); config($ours = ['settings.mail_disable' => true, 'settings.mail_must_verify' => false, 'settings.tax_enabled' => false]); Event::listen(Illuminate\Routing\Events\RouteMatched::class, fn () => config($ours));
    if (! Illuminate\Support\Facades\View::exists('bxinsights::page')) (new BloxentInsights([]))->boot();
    // A Wednesday at noon, in a currency of its own, so that nothing of the shop is counted.
    Carbon::setTestNow($now = Carbon::parse('2030-05-15 12:00:00')); $cur = 'QQQ'; Currency::unguarded(fn () => Currency::create(['code' => $cur, 'name' => 'Q', 'prefix' => 'Q', 'suffix' => '', 'format' => '1,000.00'])); $n = new Numbers($cur);
    $person = fn (?int $role = null) => tap(User::create(['first_name' => 'T'.Str::random(4), 'last_name' => 'T', 'email' => Str::random(12).'@example.com', 'password' => Str::random(30)]), fn ($u) => $u->forceFill(['role_id' => $role, 'email_verified_at' => now()])->save())->fresh();
    $cat = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]); $plans = []; $thing = function (string $name, string $type = 'recurring', int $every = 1, string $unit = 'month') use ($cat, &$plans) { $p = Product::create(['name' => $name, 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => $cat->id]); $plans[$p->id] = $p->plans()->create(['name' => 'm', 'type' => $type, 'billing_period' => $every, 'billing_unit' => $unit]); return $p; };
    $service = function (User $u, Product $p, float $price, int $many = 1, string $state = 'active', float $days = 10) use ($cur, &$plans) { $o = Order::create(['user_id' => $u->id, 'currency_code' => $cur]); $s = Service::withoutEvents(fn () => $o->services()->create(['user_id' => $u->id, 'currency_code' => $cur, 'product_id' => $p->id, 'plan_id' => $plans[$p->id]->id, 'price' => $price, 'quantity' => $many])); DB::table('services')->where('id', $s->id)->update(['status' => $state, 'expires_at' => $plans[$p->id]->type === 'recurring' ? now()->addHours((int) ($days * 24)) : null]); return $s->fresh(); };
    $bill = function (User $u, float $price, string $state = 'paid', ?Service $s = null, int $due = 0, int $many = 1) use ($cur) { $i = Invoice::withoutEvents(fn () => Invoice::create(['user_id' => $u->id, 'currency_code' => $cur, 'status' => $state, 'due_at' => now()->addDays($due)])); DB::table('invoice_items')->insert(['invoice_id' => $i->id, 'price' => $price, 'quantity' => $many, 'description' => 'x', 'reference_type' => $s ? Service::class : null, 'reference_id' => $s?->id]); return $i; };
    $pay = fn (Invoice $i, float $sum, string $at, array $more = []) => DB::table('invoice_transactions')->insert($more + ['invoice_id' => $i->id, 'amount' => $sum, 'status' => 'succeeded', 'created_at' => $at, 'updated_at' => $at, 'is_credit_transaction' => false]);

    // An empty shop.
    $e = $n->all(30); is('empty', [0.0, 0.0, 0, 0.0, 0, []], [$e['income'], $e['running']['monthly'], $e['running']['services'], $e['open']['sum'], $e['left']['many'], $e['may']]); is('thirty columns, the last is today', [30, '2030-04-16', '2030-05-15'], [count($e['course']), $e['course'][0]['at'], $e['course'][29]['at']]);

    [$a, $b, $c] = [$person(), $person(), $person()]; $month = $thing('Month'); $year = $thing('Year', 'recurring', 1, 'year'); $two = $thing('Two weeks', 'recurring', 2, 'week'); $once = $thing('Once', 'one-time');
    $s1 = $service($a, $month, 10, 2); $s2 = $service($b, $year, 120, 1, 'active', 200); $s3 = $service($b, $two, 7, 1, 'active', 3); $s4 = $service($c, $once, 99); $service($c, $month, 50, 1, 'suspended'); $service($c, $month, 50, 1, 'cancelled');
    is('by the month', [round(20 + 10 + 7 * 4.348214 / 2, 2), 0.0, 4, 3], array_values((fn ($r) => [$r['monthly'], $r['leaving'], $r['services'], $r['people']])($n->running())));
    // In 30 days: 20 once, the year not, two weeks on day 3 and 17 and not on day 31.
    is('ahead', 34.0, $n->ahead()); is('ahead a year', 20 * 12.0 + 120 + 7 * 26, $n->ahead(365));
    $s1->cancellation()->getRelated()::withoutEvents(fn () => DB::table('service_cancellations')->insert([['service_id' => $s1->id, 'reason' => 'Too  slow', 'type' => 'end_of_period', 'created_at' => now()->subDays(2), 'updated_at' => now()]])); is('leaving apart', [round(10 + 7 * 4.348214 / 2, 2), 20.0], [$n->running()['monthly'], $n->running()['leaving']]); is('not ahead', 14.0, $n->ahead());

    // Payments.
    $i1 = $bill($a, 10, 'paid', $s1, 0, 2); $pay($i1, 20, '2030-05-15 09:00:00', ['fee' => 0.5]); $i2 = $bill($b, 120, 'paid', $s2); $pay($i2, 120, '2030-05-01 23:59:59', ['refunded_amount' => 20]); $i3 = $bill($b, 7, 'paid', $s3); $pay($i3, 7, '2030-04-10 10:00:00'); $i4 = $bill($c, 5); $pay($i4, 5, '2030-05-14 00:00:00', ['is_credit_transaction' => true]); $i5 = $bill($c, 5, 'pending'); $pay($i5, 5, '2030-05-14 10:00:00', ['status' => 'failed']);
    $from = Carbon::parse('2030-04-16'); is('income less refunds, no credit, nothing failed', 120.0, $n->income($from, now())); is('the time before', 7.0, $n->income(Carbon::parse('2030-03-17'), $from->copy()->subSecond()));
    $e = $n->all(30); is('on their days', [20.0, 100.0, 120.0], [$e['course'][29]['sum'], $e['course'][15]['sum'], round(array_sum(array_column($e['course'], 'sum')), 2)]); is('compared', 7.0, $e['income_before']);
    $e = $n->all(7); is('before ends at the same hour', [7, 100.0 * 0], [count($e['course']), $e['income_before']]); $pay($bill($b, 1), 1, '2030-05-08 11:00:00'); $pay($bill($b, 1), 1, '2030-05-08 13:00:00'); is('half a day against half a day', 1.0, $n->all(7)['income_before']);
    $w = $n->all(90); is('weeks', ['week', true, 128.0 + 1], [$w['step'], count($w['course']) <= 14, round(array_sum(array_column($w['course'], 'sum')), 2)]); $y = $n->all(365); is('months', ['month', 13, '2030-05-01', '2030-05-15'], [$y['step'], count($y['course']), end($y['course'])['at'], end($y['course'])['to']]);
    is('new customers: only a and b', 1, $n->newcomers($from, now())); is('b came before', 1, $n->newcomers(Carbon::parse('2030-04-01'), $from));
    is('products', [['Year', 120.0, 1], ['Month', 20.0, 1], ['Not a product', 7.0, 3]], array_map(fn ($x) => array_values($x), $n->products($from, now()))); is('few fit, the rest together', [['name' => 'Year', 'sum' => 120.0, 'many' => 1], ['name' => '2 more', 'sum' => 27.0, 'many' => 4]], $n->products($from, now(), 2));
    is('ways', [['name' => 'By hand', 'sum' => 122.0, 'many' => 4, 'fee' => 0.5]], $n->ways($from, now()));

    // Open.
    $late = $bill($b, 30, 'pending', null, -3, 2); $pay($late, 10, now()->toDateTimeString(), ['is_credit_transaction' => true]); DB::table('adjustment_notes')->insert([['invoice_id' => $late->id, 'type' => 'credit', 'amount' => -5, 'status' => 'active', 'description' => 'x', 'created_at' => now(), 'updated_at' => now()], ['invoice_id' => $late->id, 'type' => 'credit', 'amount' => -9, 'status' => 'voided', 'description' => 'x', 'created_at' => now(), 'updated_at' => now()]]); $bill($b, 3, 'draft'); $bill($b, 3, 'cancelled');
    is('open', ['sum' => 50.0, 'many' => 2, 'late' => 45.0, 'late_many' => 1], $n->open()); is('due today is not late', 1, $n->open()['late_many']); is('as Paymenter counts', (float) $late->fresh()->remaining, $n->open()['late']);

    // Leaving.
    DB::table('service_cancellations')->insert([['service_id' => $s3->id, 'reason' => 'too slow', 'type' => 'immediate', 'created_at' => now()->subDays(40), 'updated_at' => now()], ['service_id' => $s2->id, 'reason' => 'TOO SLOW', 'type' => 'end_of_period', 'created_at' => now(), 'updated_at' => now()]]);
    is('left', [2, 30.0, 2], (fn ($l) => [$l['many'], $l['monthly'], $l['words'][0]['many']])($n->left($from, now()))); is('reasons once', 1, count($n->left($from, now())['words']));
    $t = Ticket::withoutEvents(fn () => Ticket::create(['subject' => 'x', 'status' => 'open', 'priority' => 'low', 'user_id' => $c->id])); DB::table('tickets')->where('id', $t->id)->update(['updated_at' => now()->subHours(73)]);
    $may = collect($n->mayLeave())->keyBy('id'); is('who', [true, true, true], [isset($may[$a->id]), isset($may[$b->id]), isset($may[$c->id])]); is('signs of a', ['has cancelled a service'], $may[$a->id]['signs']); is('signs of b', ['has cancelled 2 services', 'has not paid for 3 days'], $may[$b->id]['signs']); is('signs of c', ['a payment failed', 'waits for an answer for 3 days'], $may[$c->id]['signs']); is('who pays most first', $b->id, $n->mayLeave()[0]['id']); is('not more than asked', 1, count($n->mayLeave(1)));
    DB::table('services')->where('user_id', $c->id)->update(['status' => 'cancelled']); is('no running service, no word', false, collect($n->mayLeave())->contains('id', $c->id)); DB::table('tickets')->where('id', $t->id)->update(['status' => 'replied']);

    // Two currencies.
    Currency::unguarded(fn () => Currency::create(['code' => 'QQR', 'name' => 'R', 'prefix' => 'R', 'suffix' => '', 'format' => '1,000.00'])); $x = $bill($a, 1000); DB::table('invoices')->where('id', $x->id)->update(['currency_code' => 'QQR']); $pay($x, 1000, now()->toDateTimeString()); is('never added up', [122.0, 1000.0], [$n->income($from, now()), (new Numbers('QQR'))->income($from, now())]); is('both known', true, ! array_diff([$cur, 'QQR'], Numbers::currencies()));

    // Kept each day.
    Numbers::keep(); Numbers::keep(); is('one line a day', 1, DB::table('ext_bloxent_insights_days')->where('currency_code', $cur)->count()); Carbon::setTestNow($now->copy()->addDay()); Numbers::keep(); is('history', ['2030-05-15', '2030-05-16'], array_column($n->history(Carbon::parse('2030-05-01')), 'at')); Carbon::setTestNow($now);

    // The letter.
    Week::$readers = ['me@example.com', 'you@example.com']; is('mail is off', 0, Week::post()); config(['settings' => collect(config('settings'))->put('mail_disable', false)]); config(['settings.mail_disable' => false]); is('sent to both', 2, Week::post()); Mail::assertSent(Week::class, 2);
    Carbon::setTestNow(Carbon::parse('2030-05-20 08:00:00')); $html = Week::inside(); has('its week', 'May 13, 2030 to May 19, 2030', $html); has('sum of that week and the one before', 'Q20.00, the week before Q2.00', $html); DB::table('users')->where('id', $b->id)->update(['first_name' => '<script>']); has('names are text', '<script>', Week::inside(), false); has('whole letter', 'All numbers', (new Week)->render()); Carbon::setTestNow($now);

    // The page.
    $role = fn (array $p) => Role::create(['name' => 't'.Str::random(5), 'permissions' => $p])->id; $chief = $person($role(['admin.bxinsights.view'])); $other = $person($role(['admin.tickets.view'])); $all = $person($role(['*']));
    foreach (['chief' => [$chief, true], 'other staff' => [$other, false], 'customer' => [$a, false]] as $who => [$u, $can]) { Auth::login($u); is("$who may", $can, Insights::canAccess()); }
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin')); Auth::login($other); is('refused', false, (function () { try { return str_contains(Livewire::test(Insights::class)->html(), 'Came in'); } catch (Throwable) { return false; } })());
    Auth::login($chief); $l = Livewire::test(Insights::class)->set('in', $cur); foreach (['Q122.00', 'by day', 'Year', 'By hand', 'TOO SLOW', 'has not paid for 3 days', '$', 'As a table'] as $x) if ($x !== '$') has("shows $x", $x, $l->html()); has('no way to people without the right', '/edit"', $l->html(), false); has('names are text here too', '<script> T', $l->html(), false);
    foreach ([7, 90, 365] as $d) has("in $d days", $d === 7 ? 'by day' : ($d === 90 ? 'by week' : 'by month'), $l->set('days', $d)->html()); has('a wrong time is thirty days', 'by day', $l->set('days', 100000)->html()); $l->set('in', "x' or 1=1"); has('a wrong currency is the first', 'Came in', $l->html()); $l->set('in', $cur)->set('days', 30);
    $pay($bill($b, 500), 500, now()->toDateTimeString()); has('kept for five minutes', 'Q122.00', $l->call('$refresh')->html()); $l->callAction('again'); has('counted again', 'Q622.00', $l->html());
    $l->callAction('list'); $csv = base64_decode($l->effects['download']['content'] ?? ''); has('list', 'from;to;came_in_QQQ', $csv); has('its rows', '2030-05-15;2030-05-15;520.00', $csv); Auth::login($all); has('way to people with the right', '/edit"', Livewire::test(Insights::class)->set('in', $cur)->html());
    Carbon::setTestNow();
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 700)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);

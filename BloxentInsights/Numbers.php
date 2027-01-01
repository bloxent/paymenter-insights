<?php

namespace Paymenter\Extensions\Others\BloxentInsights;

use App\Models\Service;
use App\Models\ServiceUpgrade;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** All numbers of one currency. Two currencies are never added up. */
class Numbers
{
    private const string DAYS = 'ext_bloxent_insights_days';

    /** How often a unit fits into a month of 30.44 days. */
    private const array MONTH = ['hour' => 730.5, 'day' => 30.4375, 'week' => 4.348214, 'month' => 1.0, 'year' => 1 / 12];

    public static int $late = 48;

    public function __construct(private readonly string $currency) {}

    /** Currencies in which something was sold, the one with most payments first. @return list<string> */
    public static function currencies(): array
    {
        return DB::table('invoices')->select('currency_code')->groupBy('currency_code')->orderByRaw('count(*) desc')->pluck('currency_code')->all() ?: [(string) config('settings.default_currency')];
    }

    private function payments(Carbon $from, Carbon $to): Builder
    {
        return $this->money()->whereBetween('t.created_at', [$from, $to]);
    }

    /** Money that came from outside. Paying with credit is not income a second time. */
    private function money(): Builder
    {
        return DB::table('invoice_transactions as t')->join('invoices as i', 'i.id', '=', 't.invoice_id')->where('i.currency_code', $this->currency)->where('t.status', 'succeeded')->where('t.is_credit_transaction', false);
    }

    /** What came in, less what was given back. */
    public function income(Carbon $from, Carbon $to): float
    {
        return round((float) $this->payments($from, $to)->sum(DB::raw('t.amount - t.refunded_amount')), 2);
    }

    /** For each day, week or month from the first to the last, also the empty ones. @return list<array{at: string, to: string, sum: float}> */
    public function course(Carbon $from, Carbon $to, string $step): array
    {
        $days = $this->payments($from, $to)->selectRaw('date(t.created_at) as day, sum(t.amount - t.refunded_amount) as sum')->groupByRaw('date(t.created_at)')->pluck('sum', 'day');

        return self::steps($days, $from, $to, $step);
    }

    /** @param Collection<string, mixed> $days day => sum @return list<array{at: string, to: string, sum: float}> */
    public static function steps(Collection $days, Carbon $from, Carbon $to, string $step): array
    {
        $start = fn (Carbon $day): string => (match ($step) { 'week' => $day->copy()->startOfWeek(Carbon::MONDAY), 'month' => $day->copy()->startOfMonth(), default => $day->copy() })->toDateString();
        $sums = [];
        for ($day = $from->copy()->startOfDay(); $day <= $to; $day->addDay()) {
            $sums[$start($day)]['sum'] = ($sums[$start($day)]['sum'] ?? 0) + (float) ($days[$day->toDateString()] ?? 0);
            $sums[$start($day)]['at'] ??= $day->toDateString();
            $sums[$start($day)]['to'] = $day->toDateString();
        }

        return array_values(array_map(fn (array $one): array => ['at' => $one['at'], 'to' => $one['to'], 'sum' => round($one['sum'], 2)], $sums));
    }

    /** What running services bring in a month, whatever their period; those already cancelled apart. @return array{monthly: float, leaving: float, services: int, people: int} */
    public function running(): array
    {
        $all = ['monthly' => 0.0, 'leaving' => 0.0, 'services' => 0, 'people' => (int) $this->active()->distinct()->count('s.user_id')];
        $rows = $this->active()->leftJoin('plans as p', 'p.id', '=', 's.plan_id')->selectRaw("p.type, p.billing_unit as unit, p.billing_period as period, exists(select 1 from service_cancellations c where c.service_id = s.id) as goes, sum(s.price * s.quantity) as sum, count(*) as many")->groupBy('p.type', 'p.billing_unit', 'p.billing_period', 'goes')->get();
        foreach ($rows as $row) {
            $all['services'] += (int) $row->many;
            if ($row->type === 'recurring' && isset(self::MONTH[$row->unit])) {
                $all[$row->goes ? 'leaving' : 'monthly'] += (float) $row->sum * self::MONTH[$row->unit] / max(1, (int) $row->period);
            }
        }

        return ['monthly' => round($all['monthly'], 2), 'leaving' => round($all['leaving'], 2)] + $all;
    }

    private function active(): Builder
    {
        return DB::table('services as s')->where('s.currency_code', $this->currency)->where('s.status', 'active');
    }

    /** What will be asked for in the next days, if nobody leaves. Services that renew more than once in this time count each time. */
    public function ahead(int $days = 30): float
    {
        $sum = 0.0;
        $end = now()->addDays($days);
        foreach ($this->active()->join('plans as p', 'p.id', '=', 's.plan_id')->where('p.type', 'recurring')->whereNotNull('s.expires_at')->where('s.expires_at', '<=', $end)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('service_cancellations as c')->whereColumn('c.service_id', 's.id'))->selectRaw('s.expires_at, s.price * s.quantity as sum, p.billing_unit as unit, p.billing_period as period')->cursor() as $one) {
            $length = isset(self::MONTH[$one->unit]) ? max(1, (int) $one->period) * 30.4375 / self::MONTH[$one->unit] : 0;
            $left = max(0, now()->diffInHours(Carbon::parse($one->expires_at), false) / 24);
            $sum += (float) $one->sum * ($length > 0 ? 1 + floor(($days - $left) / $length) : 1);
        }

        return round($sum, 2);
    }

    /** Bills that wait for money. @return array{sum: float, many: int, late: float, late_many: int} */
    public function open(): array
    {
        $rows = DB::table('invoices as i')->where('i.currency_code', $this->currency)->where('i.status', 'pending')->selectRaw("i.due_at,
            coalesce((select sum(round(n.price * n.quantity, 2)) from invoice_items n where n.invoice_id = i.id), 0)
            + coalesce((select sum(a.amount) from adjustment_notes a where a.invoice_id = i.id and a.status = 'active'), 0)
            - coalesce((select sum(t.amount - t.refunded_amount) from invoice_transactions t where t.invoice_id = i.id and t.status = 'succeeded'), 0) as rest")->get();
        $late = $rows->filter(fn ($one): bool => $one->due_at && Carbon::parse($one->due_at)->lt(today()));

        return ['sum' => round((float) $rows->sum('rest'), 2), 'many' => $rows->count(), 'late' => round((float) $late->sum('rest'), 2), 'late_many' => $late->count()];
    }

    /** What was sold on bills whose last payment came in this time. @return list<array{name: string, sum: float, many: int}> */
    public function products(Carbon $from, Carbon $to, int $most = 8): array
    {
        $rows = DB::table('invoice_items as n')->join('invoices as i', 'i.id', '=', 'n.invoice_id')->where('i.currency_code', $this->currency)->where('i.status', 'paid')
            ->whereBetween(DB::raw("(select max(t.created_at) from invoice_transactions t where t.invoice_id = i.id and t.status = 'succeeded')"), [$from, $to])
            ->leftJoin('services as s', fn ($join) => $join->on('s.id', '=', 'n.reference_id')->where('n.reference_type', Service::class))
            ->leftJoin('service_upgrades as u', fn ($join) => $join->on('u.id', '=', 'n.reference_id')->where('n.reference_type', ServiceUpgrade::class))
            ->leftJoin('products as p', 'p.id', '=', DB::raw('coalesce(s.product_id, u.product_id)'))
            ->selectRaw('p.id, p.name, sum(n.price * n.quantity) as sum, count(*) as many')->groupBy('p.id', 'p.name')->orderByDesc('sum')->get();
        $all = $rows->map(fn ($one): array => ['name' => $one->id ? (string) $one->name : 'Not a product', 'sum' => round((float) $one->sum, 2), 'many' => (int) $one->many]);

        return $this->short($all, $most);
    }

    /** By which way people pay. @return list<array{name: string, sum: float, many: int, fee: float}> */
    public function ways(Carbon $from, Carbon $to): array
    {
        return $this->payments($from, $to)->leftJoin('extensions as e', 'e.id', '=', 't.gateway_id')->selectRaw('e.id, e.name, sum(t.amount - t.refunded_amount) as sum, count(*) as many, sum(coalesce(t.fee, 0)) as fee')->groupBy('e.id', 'e.name')->orderByDesc('sum')->get()
            ->map(fn ($one): array => ['name' => $one->id ? (string) $one->name : 'By hand', 'sum' => round((float) $one->sum, 2), 'many' => (int) $one->many, 'fee' => round((float) $one->fee, 2)])->all();
    }

    /** @param Collection<int, array{name: string, sum: float, many: int}> $all */
    private function short(Collection $all, int $most): array
    {
        if ($all->count() <= $most) {
            return $all->values()->all();
        }
        $rest = $all->slice($most - 1);

        return [...$all->take($most - 1)->values(), ['name' => $rest->count().' more', 'sum' => round($rest->sum('sum'), 2), 'many' => $rest->sum('many')]];
    }

    /** People whose first payment ever came in this time. */
    public function newcomers(Carbon $from, Carbon $to): int
    {
        return DB::query()->fromSub($this->money()->whereNotNull('i.user_id')->selectRaw('i.user_id, min(t.created_at) as first')->groupBy('i.user_id'), 'x')->whereBetween('first', [$from, $to])->count();
    }

    /** Cancellations asked for in this time, and the words people gave. @return array{many: int, monthly: float, words: list<array{word: string, many: int}>} */
    public function left(Carbon $from, Carbon $to): array
    {
        $rows = DB::table('service_cancellations as c')->join('services as s', 's.id', '=', 'c.service_id')->leftJoin('plans as p', 'p.id', '=', 's.plan_id')->where('s.currency_code', $this->currency)->whereBetween('c.created_at', [$from, $to])
            ->selectRaw('c.reason, s.price * s.quantity as sum, p.type, p.billing_unit as unit, p.billing_period as period')->orderByDesc('c.id')->get();
        $words = $rows->map(fn ($one): string => trim(preg_replace('/\s+/u', ' ', (string) $one->reason) ?? ''))->filter()->groupBy(fn (string $one): string => mb_strtolower($one))->map(fn (Collection $same): array => ['word' => $same->first(), 'many' => $same->count()])->sortByDesc('many')->take(6)->values()->all();

        return ['many' => $rows->count(), 'monthly' => round($rows->sum(fn ($one): float => $one->type === 'recurring' && isset(self::MONTH[$one->unit]) ? $one->sum * self::MONTH[$one->unit] / max(1, (int) $one->period) : 0), 2), 'words' => $words];
    }

    /**
     * People with running services who show signs of leaving. Each sign is a fact one can look at, there is no score.
     *
     * @return list<array{id: int, name: string, monthly: float, signs: list<string>}>
     */
    public function mayLeave(int $most = 10): array
    {
        $signs = [];
        $say = function (iterable $rows, callable $words) use (&$signs): void {
            foreach ($rows as $row) {
                $signs[$row->user_id][] = $words($row);
            }
        };
        $days = fn (int $n): string => $n === 1 ? '1 day' : "$n days";
        $say(DB::table('services as s')->join('service_cancellations as c', 'c.service_id', '=', 's.id')->where('s.status', 'active')->where('s.currency_code', $this->currency)->groupBy('s.user_id')->selectRaw('s.user_id, count(distinct s.id) as many')->get(), fn ($one): string => $one->many > 1 ? "has cancelled $one->many services" : 'has cancelled a service');
        $say(DB::table('invoices')->where('status', 'pending')->where('currency_code', $this->currency)->where('due_at', '<', today())->whereNotNull('user_id')->groupBy('user_id')->selectRaw('user_id, min(due_at) as due')->get(), fn ($one): string => 'has not paid for '.$days((int) Carbon::parse($one->due)->diffInDays(today())));
        $say(DB::table('invoice_transactions as t')->join('invoices as i', 'i.id', '=', 't.invoice_id')->where('i.currency_code', $this->currency)->where('i.status', 'pending')->where('t.status', 'failed')->where('t.created_at', '>', now()->subDays(14))->whereNotNull('i.user_id')->distinct()->get(['i.user_id']), fn (): string => 'a payment failed');
        $say(DB::table('tickets')->where('status', 'open')->where('updated_at', '<', now()->subHours(self::$late))->groupBy('user_id')->selectRaw('user_id, min(updated_at) as since')->get(), fn ($one): string => 'waits for an answer for '.$days(max(1, (int) Carbon::parse($one->since)->diffInDays(now()))));
        if ($signs === []) {
            return [];
        }
        $worth = [];
        foreach (array_chunk(array_keys($signs), 500) as $some) {
            foreach ($this->active()->leftJoin('plans as p', 'p.id', '=', 's.plan_id')->whereIn('s.user_id', $some)->get(['s.user_id', 's.price', 's.quantity', 'p.type', 'p.billing_unit', 'p.billing_period']) as $one) {
                $worth[$one->user_id] = ($worth[$one->user_id] ?? 0) + ($one->type === 'recurring' && isset(self::MONTH[$one->billing_unit]) ? $one->price * $one->quantity * self::MONTH[$one->billing_unit] / max(1, (int) $one->billing_period) : 0);
            }
        }
        arsort($worth);
        $worth = array_slice($worth, 0, $most, true);
        $names = DB::table('users')->whereIn('id', array_keys($worth))->get(['id', 'first_name', 'last_name', 'email'])->keyBy('id');

        return array_values(array_map(fn (int $id): array => ['id' => $id, 'name' => trim(($names[$id]->first_name ?? '').' '.($names[$id]->last_name ?? '')) ?: (string) ($names[$id]->email ?? "#$id"), 'monthly' => round($worth[$id], 2), 'signs' => $signs[$id]], array_keys($worth)));
    }

    /** One line for today, for each currency. */
    public static function keep(): void
    {
        foreach (self::currencies() as $currency) {
            $now = (new self($currency))->running();
            DB::table(self::DAYS)->upsert([['day' => today()->toDateString(), 'currency_code' => $currency, 'services' => $now['services'], 'people' => $now['people'], 'monthly' => $now['monthly']]], ['day', 'currency_code'], ['services', 'people', 'monthly']);
        }
    }

    /** How the monthly sum went, as far as it was written down. @return list<array{at: string, to: string, sum: float}> */
    public function history(Carbon $from): array
    {
        return DB::table(self::DAYS)->where('currency_code', $this->currency)->where('day', '>=', $from->toDateString())->orderBy('day')->get()->map(fn ($one): array => ['at' => substr((string) $one->day, 0, 10), 'to' => substr((string) $one->day, 0, 10), 'sum' => (float) $one->monthly])->all();
    }

    public static function step(int $days): string
    {
        return $days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month');
    }

    /** The time itself and the one before it. @return array{0: Carbon, 1: Carbon, 2: array{0: Carbon, 1: Carbon}} */
    public static function times(int $days): array
    {
        $to = now();
        $from = today()->subDays($days - 1);
        $before = [$from->copy()->subDays($days), $from->copy()->subSecond()];
        // The part of the time before that has passed as well, so that today, half over, is not held against a whole day.
        $before[1] = $before[0]->copy()->addSeconds((int) $from->diffInSeconds($to));

        return [$from, $to, $before];
    }

    /** @return array<string, mixed> */
    public function all(int $days): array
    {
        [$from, $to, $before] = self::times($days);

        return [
            'income' => $this->income($from, $to), 'income_before' => $this->income(...$before), 'step' => $step = self::step($days), 'course' => $this->course($from, $to, $step),
            'running' => $this->running(), 'ahead' => $this->ahead(), 'open' => $this->open(), 'products' => $this->products($from, $to), 'ways' => $this->ways($from, $to),
            'new' => $this->newcomers($from, $to), 'new_before' => $this->newcomers(...$before), 'left' => $this->left($from, $to), 'left_before' => $this->left(...$before)['many'], 'may' => $this->mayLeave(), 'history' => $this->history($from), 'made' => now()->toIso8601String(),
        ];
    }
}

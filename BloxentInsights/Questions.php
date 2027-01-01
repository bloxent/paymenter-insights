<?php

namespace Paymenter\Extensions\Others\BloxentInsights;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The numbers of the tickets. All times are medians: one forgotten ticket does not spoil them, and does not hide either. */
class Questions
{
    /** Whether the page says who answered. In many countries a team has to agree to that first. */
    public static bool $team = false;

    private static function tickets(Carbon $from, Carbon $to): Builder
    {
        return DB::table('tickets as t')->whereBetween('t.created_at', [$from, $to]);
    }

    public static function median(array $all): ?int
    {
        if ($all === []) {
            return null;
        }
        sort($all);
        $half = intdiv(count($all), 2);

        return (int) round(count($all) % 2 ? $all[$half] : ($all[$half - 1] + $all[$half]) / 2);
    }

    /** "3 hours", in two parts at most. */
    public static function span(?int $seconds): string
    {
        if ($seconds === null) {
            return 'none yet';
        }
        if ($seconds < 60) {
            return 'under a minute';
        }
        $minutes = intdiv($seconds, 60);
        [$days, $hours, $rest] = [intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60];
        $say = fn (int $n, string $word): string => $n ? "$n $word".($n === 1 ? '' : 's') : '';

        return trim($days ? $say($days, 'day').' '.($days < 7 ? $say($hours, 'hour') : '') : $say($hours, 'hour').' '.($hours < 12 ? $say($rest, 'minute') : ''));
    }

    /**
     * What was written in the tickets of this time. A ticket that the team itself has begun has no first answer.
     *
     * @return array{many: int, first: ?int, next: ?int, soon: ?int, answered: int, without: int, once: ?int, team: list<array{id: int, tickets: int, answers: int, first: ?int}>}
     */
    public static function talk(Carbon $from, Carbon $to): array
    {
        $tickets = self::tickets($from, $to)->get(['t.id', 't.user_id', 't.status', 't.created_at'])->keyBy('id');
        $first = $next = $team = $answers = $begun = [];
        [$id, $asked] = [0, null];
        foreach (DB::table('ticket_messages as m')->join('tickets as t', 't.id', '=', 'm.ticket_id')->whereBetween('t.created_at', [$from, $to])->orderBy('m.ticket_id')->orderBy('m.id')->select(['m.ticket_id', 'm.user_id', 'm.created_at'])->cursor() as $one) {
            if (! $ticket = $tickets[$one->ticket_id] ?? null) {
                continue;
            }
            $new = $one->ticket_id !== $id;
            [$id, $at, $own] = [$one->ticket_id, strtotime((string) $one->created_at), $one->user_id === $ticket->user_id];
            if ($new) {
                $asked = null;
                $begun[$id] = ! $own;
            }
            if ($own) {
                // Three messages in a row are one question: it waits from the first of them.
                $asked ??= $at;

                continue;
            }
            $answers[$id] = ($answers[$id] ?? 0) + 1;
            $who = (int) $one->user_id;
            $team[$who]['tickets'][$id] = true;
            $team[$who]['answers'] = ($team[$who]['answers'] ?? 0) + 1;
            if ($asked !== null) {
                $took = max(0, $at - $asked);
                $next[] = $took;
                if ($answers[$id] === 1) {
                    $first[] = $took;
                    $team[$who]['first'][] = $took;
                }
                $asked = null;
            }
        }
        $closed = $tickets->where('status', 'closed')->filter(fn ($one): bool => isset($answers[$one->id]) && ! $begun[$one->id]);
        $list = [];
        foreach ($team as $who => $one) {
            $list[] = ['id' => $who, 'tickets' => count($one['tickets']), 'answers' => $one['answers'], 'first' => self::median($one['first'] ?? [])];
        }
        usort($list, fn (array $a, array $b): int => [$b['tickets'], $b['answers'], $a['id']] <=> [$a['tickets'], $a['answers'], $b['id']]);

        return [
            'many' => $tickets->count(), 'first' => self::median($first), 'next' => self::median($next), 'answered' => count($first),
            'soon' => $first ? (int) round(count(array_filter($first, fn (int $one): bool => $one <= Numbers::$late * 3600)) / count($first) * 100) : null,
            'without' => $tickets->filter(fn ($one): bool => $one->status === 'closed' && ! isset($answers[$one->id]))->count(),
            'once' => $closed->count() ? (int) round($closed->filter(fn ($one): bool => $answers[$one->id] === 1)->count() / $closed->count() * 100) : null,
            'team' => $list,
        ];
    }

    /** What was closed in this time, and how long it took from the question. Paymenter writes the day of closing only into its log. @return array{many: int, took: ?int} */
    public static function closed(Carbon $from, Carbon $to): array
    {
        $took = [];
        foreach (DB::table('audits as a')->join('tickets as t', 't.id', '=', 'a.auditable_id')->where('a.auditable_type', (new \App\Models\Ticket)->getMorphClass())->where('a.event', 'updated')->where('a.new_values', 'like', '%"status":"closed"%')->whereBetween('a.created_at', [$from, $to])->orderBy('a.id')->get(['t.id', 't.created_at as asked', 'a.created_at as done']) as $one) {
            // Opened again and closed again: the last time counts.
            $took[$one->id] = max(0, strtotime((string) $one->done) - strtotime((string) $one->asked));
        }

        return ['many' => count($took), 'took' => self::median(array_values($took))];
    }

    /** New tickets for each step, also the empty ones. @return list<array{at: string, to: string, sum: float}> */
    public static function course(Carbon $from, Carbon $to, string $step): array
    {
        return Numbers::steps(self::tickets($from, $to)->selectRaw('date(t.created_at) as day, count(*) as sum')->groupByRaw('date(t.created_at)')->pluck('sum', 'day'), $from, $to, $step);
    }

    /** When customers write: for each day of the week, from Monday, its 24 hours. @return array{rows: list<list<int>>, top: int, best: ?string} */
    public static function hours(Carbon $from, Carbon $to): array
    {
        $rows = array_fill(0, 7, array_fill(0, 24, 0));
        $when = DB::table('ticket_messages as m')->join('tickets as t', fn ($join) => $join->on('t.id', '=', 'm.ticket_id')->on('t.user_id', '=', 'm.user_id'))->whereBetween('m.created_at', [$from, $to])->selectRaw('substr(m.created_at, 1, 13) as hour, count(*) as many')->groupByRaw('substr(m.created_at, 1, 13)')->pluck('many', 'hour');
        foreach ($when as $hour => $many) {
            $rows[Carbon::parse(substr((string) $hour, 0, 10))->dayOfWeekIso - 1][(int) substr((string) $hour, 11, 2)] += (int) $many;
        }
        $top = max(array_map(max(...), $rows));
        // The three hours in a row of the whole week in which most is written.
        $flat = array_merge(...$rows);
        [$most, $at] = [0, null];
        foreach (array_keys($flat) as $i) {
            $sum = $flat[$i] + $flat[($i + 1) % 168] + $flat[($i + 2) % 168];
            $flat[$i] && $sum > $most && [$most, $at] = [$sum, $i];
        }
        $best = $at === null ? null : Carbon::parse('2024-01-01')->addHours($at)->format('l, H:00').' to '.sprintf('%02d:00', ($at + 3) % 24);

        return ['rows' => $rows, 'top' => $top, 'best' => $best];
    }

    /** Which products bring questions, held against how many of them run. @return list<array{name: string, many: int, running: int, each: ?float}> */
    public static function products(Carbon $from, Carbon $to, int $most = 8): array
    {
        $many = self::tickets($from, $to)->join('services as s', 's.id', '=', 't.service_id')->join('products as p', 'p.id', '=', 's.product_id')->selectRaw('p.id, p.name, count(*) as many')->groupBy('p.id', 'p.name')->orderByDesc('many')->orderBy('p.id')->limit($most)->get();
        $running = DB::table('services')->where('status', 'active')->whereIn('product_id', $many->pluck('id'))->selectRaw('product_id, sum(quantity) as many')->groupBy('product_id')->pluck('many', 'product_id');

        return $many->map(fn ($one): array => ['name' => (string) $one->name, 'many' => (int) $one->many, 'running' => $run = (int) ($running[$one->id] ?? 0), 'each' => $run ? round($one->many / $run * 100, 1) : null])->all();
    }

    /** @return list<array{name: string, many: int}> */
    public static function departments(Carbon $from, Carbon $to): array
    {
        $all = [];
        foreach (self::tickets($from, $to)->selectRaw('t.department, count(*) as many')->groupBy('t.department')->pluck('many', 'department') as $name => $many) {
            $name = trim((string) $name) ?: 'No department';
            $all[$name] = ['name' => $name, 'many' => ($all[$name]['many'] ?? 0) + (int) $many];
        }

        return collect($all)->sortBy([['many', 'desc'], ['name', 'asc']])->take(8)->values()->all();
    }

    /** Who waits for an answer right now, the longest first. It waits from the first message after the last answer. @return array{many: int, late: int, list: list<array{id: int, subject: string, waits: int}>} */
    public static function waiting(int $most = 6): array
    {
        $answers = DB::table('ticket_messages as a')->join('tickets as b', 'b.id', '=', 'a.ticket_id')->whereColumn('a.user_id', '!=', 'b.user_id')->where('b.status', 'open')->selectRaw('a.ticket_id, max(a.id) as last')->groupBy('a.ticket_id');
        $all = DB::table('tickets as t')->where('t.status', 'open')->leftJoinSub($answers, 'x', 'x.ticket_id', '=', 't.id')
            ->leftJoin('ticket_messages as m', fn ($join) => $join->on('m.ticket_id', '=', 't.id')->whereRaw('m.id > coalesce(x.last, 0)'))
            ->selectRaw('t.id, t.subject, coalesce(min(m.created_at), max(t.updated_at)) as since')->groupBy('t.id', 't.subject')->orderBy('since')->orderBy('t.id')->get()
            ->map(fn ($one): array => ['id' => (int) $one->id, 'subject' => (string) $one->subject, 'waits' => max(0, now()->getTimestamp() - strtotime((string) $one->since))]);

        return ['many' => $all->count(), 'late' => $all->where('waits', '>', Numbers::$late * 3600)->count(), 'list' => $all->take($most)->values()->all()];
    }

    /** @return array<string, mixed> */
    public static function all(int $days): array
    {
        [$from, $to, $before] = Numbers::times($days);
        $talk = self::talk($from, $to);
        $names = DB::table('users')->whereIn('id', self::$team ? array_column($talk['team'], 'id') : [])->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($one): array => [$one->id => trim("$one->first_name $one->last_name")]);
        // Names are not even kept in the memory of the page when they are not wanted.
        $talk['team'] = self::$team ? array_map(fn (array $one): array => $one + ['name' => ($names[$one['id']] ?? '') ?: 'Somebody'], $talk['team']) : [];
        $was = self::talk(...$before);

        return [
            'step' => $step = Numbers::step($days), 'talk' => $talk, 'was' => ['many' => $was['many'], 'first' => $was['first'], 'next' => $was['next']], 'closed' => self::closed($from, $to), 'closed_before' => self::closed(...$before),
            'course' => self::course($from, $to, $step), 'hours' => self::hours($from, $to), 'products' => self::products($from, $to), 'departments' => self::departments($from, $to), 'waiting' => self::waiting(), 'made' => now()->toIso8601String(),
        ];
    }
}

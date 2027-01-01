@php
    $than = function (float $now, float $was, bool $less = false): ?array { if ($was <= 0) return null; $p = (int) round(($now - $was) / $was * 100); return [$p === 0 ? 'the same as before' : abs($p).'% '.($p > 0 ? 'more' : 'less').' than before', $p === 0 ? '' : (($p > 0) !== $less ? 'is-good' : 'is-bad')]; };
    $people = \App\Admin\Resources\UserResource::class; $rows = fn (array $all) => max(1, ...(array_column($all, 'sum') ?: [1]));
@endphp
<x-filament-panels::page>
<style>
.bxi { --ink: var(--gray-950); --soft: var(--gray-600); --box: #fff; --line: var(--gray-200); --track: var(--gray-100); --go: var(--primary-600); --good: #157347; --bad: #b02a37; display: grid; gap: 1rem; color: var(--ink); }
.dark .bxi { --ink: #fff; --soft: var(--gray-400); --box: var(--gray-900); --line: var(--gray-800); --track: var(--gray-800); --go: var(--primary-400); --good: #6cd49a; --bad: #ff9aa2; }
.bxi-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; } .bxi-set { display: flex; flex-wrap: wrap; gap: .25rem; }
.bxi-key { padding: .4rem .8rem; border-radius: .5rem; font-size: .875rem; font-weight: 600; color: var(--soft); cursor: pointer; } .bxi-key:hover { color: var(--ink); background: var(--track); } .bxi-key[aria-pressed='true'] { background: var(--track); color: var(--ink); box-shadow: inset 0 -2px var(--go); }
.bxi-box { background: var(--box); border: 1px solid var(--line); border-radius: .75rem; padding: 1.25rem; min-width: 0; } .bxi-box h2 { font-weight: 600; font-size: 1rem; } .bxi-soft { color: var(--soft); font-size: .8125rem; line-height: 1.45; }
.bxi-four, .bxi-pair { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); } @media (min-width: 40rem) { .bxi-four { grid-template-columns: 1fr 1fr; } } @media (min-width: 75rem) { .bxi-four { grid-template-columns: repeat(4, 1fr); } } .bxi-side { display: grid; gap: 1rem; min-width: 0; } .bxi-two { display: grid; gap: 1rem; align-items: start; } @media (min-width: 64rem) { .bxi-two { grid-template-columns: 1fr 1fr; } }
.bxi-num { font-size: 1.75rem; line-height: 1.2; font-weight: 700; margin: .35rem 0 .3rem; overflow-wrap: anywhere; } .bxi .is-good { color: var(--good); } .bxi .is-bad { color: var(--bad); }
.bxi-chart { margin-top: 1.25rem; } .bxi-plot { position: relative; height: 15rem; margin-inline-start: 4.75rem; } .bxi-grid span { position: absolute; inset-inline: 0; border-top: 1px solid var(--line); } .bxi-grid i { position: absolute; inset-inline-end: calc(100% + .6rem); top: -.6rem; font-style: normal; font-size: .75rem; color: var(--soft); white-space: nowrap; }
.bxi-cols { position: absolute; inset: 0; display: flex; } .bxi-col { position: relative; flex: 1 1 0; min-width: 0; height: 100%; display: flex; align-items: flex-end; justify-content: center; cursor: default; outline: none; } .bxi-fill { width: min(calc(100% - 2px), 1.75rem); background: var(--go); border-radius: 4px 4px 0 0; } .bxi-cols:hover .bxi-fill { opacity: .55; } .bxi-cols .bxi-col:is(:hover, :focus-visible) .bxi-fill { opacity: 1; } .bxi-col:focus-visible { box-shadow: 0 0 0 2px var(--go); border-radius: 4px; }
.bxi-tip { position: absolute; z-index: 2; top: 0; inset-inline-start: 100%; background: var(--ink); color: var(--box); border-radius: .5rem; padding: .45rem .7rem; font-size: .8125rem; white-space: nowrap; text-align: start; pointer-events: none; display: grid; } .bxi-tip.is-late { inset-inline: auto 100%; }
.bxi-days { display: flex; margin-inline-start: 4.75rem; margin-top: .5rem; height: 1rem; } .bxi-days span { flex: 1 1 0; min-width: 0; font-size: .75rem; color: var(--soft); white-space: nowrap; }
.bxi-list { display: grid; gap: .9rem; margin-top: 1rem; } .bxi-list li > div:first-child { display: flex; justify-content: space-between; gap: 1rem; font-size: .9rem; } .bxi-list b { font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; } .bxi-list span:first-child { min-width: 0; overflow-wrap: anywhere; } .bxi-track { height: .5rem; border-radius: 4px; background: var(--track); margin-top: .4rem; } .bxi-track i { display: block; height: 100%; min-width: 2px; border-radius: 4px; background: var(--go); }
.bxi a { color: var(--go); font-weight: 600; } .bxi a:hover { text-decoration: underline; } .bxi details { margin-top: 1rem; } .bxi summary { cursor: pointer; font-size: .875rem; color: var(--soft); } .bxi table { width: 100%; margin-top: .75rem; font-size: .875rem; font-variant-numeric: tabular-nums; } .bxi th, .bxi td { text-align: start; padding: .35rem 0; border-bottom: 1px solid var(--line); } .bxi :is(th, td):last-child { text-align: end; }
.bxi-week { display: grid; gap: 3px; margin-top: 1rem; } .bxi-hours { display: grid; grid-template-columns: 2.5rem repeat(24, minmax(0, 1fr)); gap: 3px; align-items: center; } .bxi-hours span, .bxi-hours i { font-size: .75rem; font-style: normal; color: var(--soft); white-space: nowrap; } .bxi-hours b { height: 1.35rem; border-radius: 4px; background: color-mix(in srgb, var(--go) var(--much), var(--track)); } .bxi-hours b:hover { box-shadow: 0 0 0 2px var(--ink); } @media (max-width: 40rem) { .bxi-hours { gap: 1px; } .bxi-week { gap: 2px; } .bxi-hours b { border-radius: 2px; } }
</style>
<div class="bxi">
    <div class="bxi-row">
        <div class="bxi-set" role="group" aria-label="About">@foreach (['money' => 'Money', 'tickets' => 'Tickets'] as $key => $word)<button type="button" class="bxi-key" wire:key="about-{{ $key }}" wire:click="$set('about', '{{ $key }}')" aria-pressed="{{ ($key === 'tickets') === $tickets ? 'true' : 'false' }}">{{ $word }}</button>@endforeach</div>
        <div class="bxi-set" role="group" aria-label="Time">@foreach (\Paymenter\Extensions\Others\BloxentInsights\Admin\Pages\Insights::SPANS as $many => $word)<button type="button" class="bxi-key" wire:click="$set('days', {{ $many }})" aria-pressed="{{ $span === $many ? 'true' : 'false' }}">{{ $word }}</button>@endforeach</div>
        @if (count($currencies) > 1 && ! $tickets) <div class="bxi-set" role="group" aria-label="Currency">@foreach ($currencies as $one)<button type="button" class="bxi-key" wire:click="$set('in', '{{ $one }}')" aria-pressed="{{ $currency === $one ? 'true' : 'false' }}">{{ $one }}</button>@endforeach</div> @endif
    </div>
    @if ($tickets) @include('bxinsights::tickets') @else
    <div class="bxi-four">
        <div class="bxi-box"><h2>Came in</h2><p class="bxi-num">{{ $money($n['income']) }}</p><p class="bxi-soft">@if ($t = $than($n['income'], $n['income_before']))<span class="{{ $t[1] }}">{{ $t[0] }}</span>@else Nothing in the time before @endif</p></div>
        <div class="bxi-box"><h2>Every month</h2><p class="bxi-num">{{ $money($n['running']['monthly']) }}</p><p class="bxi-soft">From {{ $n['running']['services'] }} running services of {{ $n['running']['people'] }} people.@if ($n['running']['leaving'] > 0) {{ $money($n['running']['leaving']) }} more is cancelled and ends.@endif</p></div>
        <div class="bxi-box"><h2>Next 30 days</h2><p class="bxi-num">{{ $money($n['ahead']) }}</p><p class="bxi-soft">Renewals, if nobody leaves</p></div>
        <div class="bxi-box"><h2>Not paid yet</h2><p class="bxi-num">{{ $money($n['open']['sum']) }}</p><p class="bxi-soft">{{ $n['open']['many'] }} open bills.@if ($n['open']['late_many']) <span class="is-bad">{{ $n['open']['late_many'] }} late, {{ $money($n['open']['late']) }}</span>@endif</p></div>
    </div>
    <section class="bxi-box">
        <h2>What came in, by {{ $n['step'] }}</h2><p class="bxi-soft">Payments less refunds. A refund counts on the day of its payment. Paying with credit is not counted again.</p>
        @include('bxinsights::bars', ['rows' => $n['course'], 'label' => 'What came in'])
        <details><summary>As a table</summary><table><thead><tr><th>From</th><th>To</th><th>Came in</th></tr></thead><tbody>@foreach (array_reverse($n['course']) as $one)<tr><td>{{ $one['at'] }}</td><td>{{ $one['to'] }}</td><td>{{ $money($one['sum']) }}</td></tr>@endforeach</tbody></table></details>
    </section>
    <div class="bxi-two">
        @foreach (['Best products' => [$n['products'], 'sold'], 'How people pay' => [$n['ways'], 'payments']] as $name => [$list, $unit])
        <div class="bxi-side">
        <section class="bxi-box"><h2>{{ $name }}</h2>
            @if ($list) <ul class="bxi-list">@foreach ($list as $one)<li><div><span>{{ $one['name'] }} <span class="bxi-soft">{{ $one['many'] }} {{ $unit }}@if (($one['fee'] ?? 0) > 0), {{ $money($one['fee']) }} fees @endif</span></span><b>{{ $money($one['sum']) }}</b></div><div class="bxi-track"><i style="width: {{ round(max(0, $one['sum']) / $rows($list) * 100, 1) }}%"></i></div></li>@endforeach</ul>
            @else <p class="bxi-soft" style="margin-top: .75rem">Nothing in this time.</p> @endif
        </section>
        @if ($loop->first)
        <section class="bxi-box"><h2>Who came, who left</h2>
            <div class="bxi-pair" style="margin-top: .5rem"><div><p class="bxi-num">{{ $n['new'] }}</p><p class="bxi-soft">new customers, {{ $n['new_before'] }} in the time before</p></div><div><p class="bxi-num">{{ $n['left']['many'] }}</p><p class="bxi-soft">cancellations, {{ $n['left_before'] }} in the time before.@if ($n['left']['monthly'] > 0) Worth {{ $money($n['left']['monthly']) }} a month.@endif</p></div></div>
            @if ($n['left']['words']) <p class="bxi-soft" style="margin-top: 1rem">What they said</p><ul class="bxi-list" style="margin-top: .5rem">@foreach ($n['left']['words'] as $one)<li><div><span>{{ $one['word'] }}</span>@if ($one['many'] > 1)<b>{{ $one['many'] }} times</b>@endif</div></li>@endforeach</ul> @endif
        </section>
        @else
        <section class="bxi-box"><h2>Worth a friendly word</h2><p class="bxi-soft">People with running services who show a sign of leaving, those who pay most first.</p>
            @if ($n['may']) <ul class="bxi-list">@foreach ($n['may'] as $one)<li><div><span>@if (auth()->user()->hasPermission('admin.users.update'))<a href="{{ $people::getUrl('edit', ['record' => $one['id']]) }}">{{ $one['name'] }}</a>@else{{ $one['name'] }}@endif</span><b>{{ $money($one['monthly']) }} a month</b></div><p class="bxi-soft">{{ ucfirst(implode(', ', $one['signs'])) }}</p></li>@endforeach</ul>
            @else <p class="bxi-soft" style="margin-top: .75rem">Nobody at the moment.</p> @endif
        </section>
        @endif
        </div>
        @endforeach
    </div>
    @if (count($n['history']) > 1)
    <section class="bxi-box"><h2>Every month, day by day</h2><p class="bxi-soft">Written down each evening since Insights was turned on. Paymenter keeps no history of its own.</p>@include('bxinsights::bars', ['rows' => $n['history'], 'label' => 'Monthly sum'])</section>
    @endif
    @endif
    <p class="bxi-soft">Counted {{ \Illuminate\Support\Carbon::parse($n['made'])->diffForHumans() }}. Kept for five minutes.</p>
</div>
</x-filament-panels::page>

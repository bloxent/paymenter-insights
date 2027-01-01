@php
    use Paymenter\Extensions\Others\BloxentInsights\Questions;
    $talk = $n['talk']; $plain = fn (float $many): string => number_format($many); $late = \Paymenter\Extensions\Others\BloxentInsights\Numbers::$late;
    $faster = function (?int $now, ?int $was): ?array { if ($now === null || ! $was) return null; $p = (int) round(($now - $was) / $was * 100); return [$p === 0 ? 'as fast as before' : abs($p).'% '.($p > 0 ? 'slower' : 'faster').' than before', $p === 0 ? '' : ($p > 0 ? 'is-bad' : 'is-good')]; };
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']; $may = auth()->user()->hasPermission('admin.tickets.viewAny') && auth()->user()->hasPermission('admin.tickets.update'); $top = fn (array $all): int => max(1, ...(array_column($all, 'many') ?: [1]));
@endphp
<div class="bxi-four">
    <div class="bxi-box"><h2>New tickets</h2><p class="bxi-num">{{ $plain($talk['many']) }}</p><p class="bxi-soft">{{ $plain($n['was']['many']) }} in the time before</p></div>
    <div class="bxi-box"><h2>First answer after</h2><p class="bxi-num">{{ Questions::span($talk['first']) }}</p><p class="bxi-soft">@if ($t = $faster($talk['first'], $n['was']['first']))<span class="{{ $t[1] }}">{{ $t[0] }}</span>.@endif @if ($talk['soon'] !== null) {{ $talk['soon'] }}% within {{ $late }} {{ $late === 1 ? 'hour' : 'hours' }}.@endif</p></div>
    <div class="bxi-box"><h2>Closed</h2><p class="bxi-num">{{ $plain($n['closed']['many']) }}</p><p class="bxi-soft">@if ($n['closed']['took'] !== null) {{ Questions::span($n['closed']['took']) }} after the question. @endif {{ $plain($n['closed_before']['many']) }} in the time before.</p></div>
    <div class="bxi-box"><h2>Waiting now</h2><p class="bxi-num">{{ $plain($n['waiting']['many']) }}</p><p class="bxi-soft">@if ($n['waiting']['late'])<span class="is-bad">{{ $n['waiting']['late'] }} for more than {{ $late }} {{ $late === 1 ? 'hour' : 'hours' }}</span>@else Nobody waits too long @endif</p></div>
</div>
<section class="bxi-box">
    <h2>New tickets, by {{ $n['step'] }}</h2>
    @include('bxinsights::bars', ['rows' => $n['course'], 'label' => 'New tickets', 'money' => $plain, 'whole' => true])
    <details><summary>As a table</summary><table><thead><tr><th>From</th><th>To</th><th>Tickets</th></tr></thead><tbody>@foreach (array_reverse($n['course']) as $one)<tr><td>{{ $one['at'] }}</td><td>{{ $one['to'] }}</td><td>{{ $plain($one['sum']) }}</td></tr>@endforeach</tbody></table></details>
</section>
<section class="bxi-box" x-data="{ now: '' }">
    <h2>When customers write</h2>
    <p class="bxi-soft">@if ($n['hours']['best']) Most on {{ $n['hours']['best'] }}. @else Nobody wrote in this time. @endif Every message of a customer counts, in the time zone of your shop.</p>
    <div class="bxi-week" x-on:mouseleave="now = ''">
        <div class="bxi-hours" aria-hidden="true"><span></span>@for ($h = 0; $h < 24; $h++)<i>@if ($h % 3 === 0){{ sprintf('%02d', $h) }}@endif</i>@endfor</div>
        @foreach ($n['hours']['rows'] as $d => $row)
        <div class="bxi-hours"><span aria-hidden="true">{{ substr($days[$d], 0, 3) }}</span>@foreach ($row as $h => $many)<b role="img" aria-label="{{ $say = $days[$d].', '.sprintf('%02d:00', $h).': '.$many.($many === 1 ? ' message' : ' messages') }}" style="--much: {{ $many ? round(18 + 82 * $many / max(1, $n['hours']['top'])) : 0 }}%" x-on:mouseenter="now = {{ json_encode($say) }}"></b>@endforeach</div>
        @endforeach
    </div>
    <p class="bxi-soft" style="min-height: 1.3rem; margin-top: .6rem" x-text="now"></p>
</section>
<div class="bxi-two">
    <div class="bxi-side">
        <section class="bxi-box"><h2>Waiting the longest</h2>
            @if ($n['waiting']['list']) <ul class="bxi-list">@foreach ($n['waiting']['list'] as $one)<li><div><span>@if ($may)<a href="{{ \App\Admin\Resources\TicketResource::getUrl('edit', ['record' => $one['id']]) }}">{{ $one['subject'] }}</a>@else Ticket {{ $one['id'] }} @endif</span><b @class(['is-bad' => $one['waits'] > $late * 3600])>{{ Questions::span($one['waits']) }}</b></div></li>@endforeach</ul>
            @else <p class="bxi-soft" style="margin-top: .75rem">Everybody has an answer.</p> @endif
        </section>
        <section class="bxi-box"><h2>How it goes on</h2>
            <div class="bxi-pair" style="margin-top: .5rem"><div><p class="bxi-num">{{ $talk['once'] === null ? 'none yet' : $talk['once'].'%' }}</p><p class="bxi-soft">of what is closed needed a single answer</p></div><div><p class="bxi-num">{{ Questions::span($talk['next']) }}</p><p class="bxi-soft">until any answer, also the later ones</p></div></div>
            @if ($talk['without']) <p class="bxi-soft" style="margin-top: 1rem">{{ $talk['without'] }} {{ $talk['without'] === 1 ? 'was' : 'were' }} closed without an answer.</p> @endif
        </section>
    </div>
    <div class="bxi-side">
        <section class="bxi-box"><h2>What they ask about</h2><p class="bxi-soft">Tickets for a product, held against how many of it run.</p>
            @if ($n['products']) <ul class="bxi-list">@foreach ($n['products'] as $one)<li><div><span>{{ $one['name'] }} <span class="bxi-soft">@if ($one['running'] >= 20) {{ rtrim(rtrim(number_format($one['each'], 1), '0'), '.') }} for every 100 @elseif ($one['running']) {{ $one['running'] }} running @else none of it runs any more @endif</span></span><b>{{ $one['many'] }}</b></div><div class="bxi-track"><i style="width: {{ round($one['many'] / $top($n['products']) * 100, 1) }}%"></i></div></li>@endforeach</ul>
            @else <p class="bxi-soft" style="margin-top: .75rem">No ticket of this time belongs to a product.</p> @endif
        </section>
        <section class="bxi-box"><h2>Departments</h2>
            @if ($n['departments']) <ul class="bxi-list">@foreach ($n['departments'] as $one)<li><div><span>{{ $one['name'] }}</span><b>{{ $one['many'] }}</b></div><div class="bxi-track"><i style="width: {{ round($one['many'] / $top($n['departments']) * 100, 1) }}%"></i></div></li>@endforeach</ul>
            @else <p class="bxi-soft" style="margin-top: .75rem">Nothing in this time.</p> @endif
        </section>
    </div>
</div>
@if ($talk['team'])
<section class="bxi-box"><h2>Who answered</h2><p class="bxi-soft">Tickets of this time. Hard ones take longer, so this is no ranking.</p>
    <table><thead><tr><th>Name</th><th>Tickets</th><th>Answers</th><th>First answer after</th></tr></thead><tbody>@foreach ($talk['team'] as $one)<tr><td>{{ $one['name'] }}</td><td>{{ $one['tickets'] }}</td><td>{{ $one['answers'] }}</td><td>{{ Questions::span($one['first']) }}</td></tr>@endforeach</tbody></table>
</section>
@endif

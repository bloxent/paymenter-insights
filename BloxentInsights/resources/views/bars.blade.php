{{-- One series, one colour. Each column can be reached by hand and by key, and says its day and sum. $rows, $money, $label, $line --}}
@php
    $top = max(1, ...array_column($rows, 'sum')); $size = 10 ** floor(log10($top)); $top = ceil($top / $size * 2) / 2 * $size; if ($whole ?? false) $top = ceil($top / 2) * 2; $count = count($rows);
    $day = fn (string $d, string $as = 'j M') => \Illuminate\Support\Carbon::parse($d)->translatedFormat($as);
    $name = fn (array $one) => $one['at'] === $one['to'] ? $day($one['at'], 'D j M') : $day($one['at']).' to '.$day($one['to'], 'j M Y');
    $every = max(1, (int) ceil($count / 7));
@endphp
<figure class="bxi-chart" x-data="{ now: null }" x-on:mouseleave="now = null">
    <div class="bxi-plot">
        <div class="bxi-grid" aria-hidden="true">@foreach ([1, .5, 0] as $at)<span style="bottom: {{ $at * 100 }}%"><i>{{ $money($top * $at) }}</i></span>@endforeach</div>
        <div class="bxi-cols" role="list" aria-label="{{ $label }}">
            @foreach ($rows as $i => $one)
            <button type="button" role="listitem" class="bxi-col" x-on:mouseenter="now = {{ $i }}" x-on:focus="now = {{ $i }}" x-on:blur="now = null" aria-label="{{ $name($one) }}: {{ $money($one['sum']) }}">
                <span class="bxi-fill" style="height: {{ round(max(0, $one['sum']) / $top * 100, 2) }}%"></span>
                <span class="bxi-tip" x-show="now === {{ $i }}" x-cloak @class(['is-late' => $i > $count / 2])><strong>{{ $money($one['sum']) }}</strong><span>{{ $name($one) }}</span></span>
            </button>
            @endforeach
        </div>
    </div>
    <div class="bxi-days" aria-hidden="true">@foreach ($rows as $i => $one)<span>@if ($i % $every === 0){{ $day($one['at'], $count <= 13 && $span > 120 ? 'M y' : 'j M') }}@endif</span>@endforeach</div>
</figure>

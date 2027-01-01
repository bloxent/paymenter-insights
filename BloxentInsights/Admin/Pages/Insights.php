<?php

namespace Paymenter\Extensions\Others\BloxentInsights\Admin\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentInsights\Numbers;
use Paymenter\Extensions\Others\BloxentInsights\Questions;
use Paymenter\Extensions\Others\BloxentInsights\Week;

class Insights extends Page
{
    public const array SPANS = [7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => 'A year'];

    protected string $view = 'bxinsights::page';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-line-chart-line';

    protected static ?string $title = 'Insights';

    protected static ?string $slug = 'bloxent-insights';

    protected static ?int $navigationSort = -1;

    #[Url]
    public int $days = 30;

    #[Url]
    public string $about = 'money';

    #[Url]
    public string $in = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxinsights.view');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('again')->label('Count again')->color('gray')->icon('ri-refresh-line')->action(fn () => Cache::forget($this->key())),
            Action::make('list')->label('Download')->color('gray')->icon('ri-download-line')->action(function () {
                $n = $this->numbers();
                [$name, $digits] = $this->tickets() ? ['tickets', 0] : ['came_in_'.$this->currency(), 2];

                return response()->streamDownload(function () use ($n, $name, $digits): void {
                    $out = fopen('php://output', 'w');
                    fputcsv($out, ['from', 'to', $name], ';', '"', '');
                    foreach ($n['course'] as $one) {
                        fputcsv($out, [$one['at'], $one['to'], number_format($one['sum'], $digits, '.', '')], ';', '"', '');
                    }
                }, ($this->tickets() ? 'tickets' : 'income-'.$this->currency()).'-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
            }),
        ];
    }

    private function tickets(): bool
    {
        return $this->about === 'tickets';
    }

    private function span(): int
    {
        return isset(self::SPANS[$this->days]) ? $this->days : 30;
    }

    private function currency(): string
    {
        $all = Numbers::currencies();

        return in_array($this->in, $all, true) ? $this->in : $all[0];
    }

    private function key(): string
    {
        return 'bxinsights.'.($this->tickets() ? 'tickets'.(Questions::$team ? '+' : '') : $this->currency()).'.'.$this->span();
    }

    /** Kept for five minutes: a large shop has much to count. */
    private function numbers(): array
    {
        return Cache::remember($this->key(), 300, fn (): array => $this->tickets() ? Questions::all($this->span()) : (new Numbers($this->currency()))->all($this->span()));
    }

    protected function getViewData(): array
    {
        return ['n' => $this->numbers(), 'tickets' => $this->tickets(), 'span' => $this->span(), 'currency' => $this->currency(), 'currencies' => Numbers::currencies(), 'money' => Week::money($this->currency())];
    }
}

<?php

namespace Paymenter\Extensions\Others\BloxentInsights;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;

#[ExtensionMeta(
    name: 'Insights',
    description: 'What comes in, what is still open, what comes in every month, who may leave and why others did. And how fast tickets are answered and when customers write.',
    version: '1.1.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-insights',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSIxMiIgeT0iNzIiIHdpZHRoPSIyOCIgaGVpZ2h0PSI0NCIgcng9IjEwIiBmaWxsPSIjNTc1MTk5Ii8+PHJlY3QgeD0iNTAiIHk9IjQ2IiB3aWR0aD0iMjgiIGhlaWdodD0iNzAiIHJ4PSIxMCIgZmlsbD0iIzhFODdFMCIvPjxyZWN0IHg9Ijg4IiB5PSIxNCIgd2lkdGg9IjI4IiBoZWlnaHQ9IjEwMiIgcng9IjEwIiBmaWxsPSIjRjJBQjYyIi8+PC9zdmc+',
)]
class BloxentInsights extends Extension
{
    private const string PATH = 'extensions/Others/BloxentInsights/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'letter', 'type' => 'text', 'label' => 'A letter every Monday to', 'required' => false, 'placeholder' => 'me@example.com, you@example.com', 'description' => 'The week in ten lines. Leave empty for none.'],
            ['name' => 'late', 'type' => 'number', 'label' => 'A question waits too long after (hours)', 'default' => 48, 'min_value' => 1, 'max_value' => 720, 'required' => true],
            ['name' => 'team', 'type' => 'checkbox', 'label' => 'Say who of the team answered', 'default' => false, 'required' => false, 'description' => 'With names, for everybody who may see the numbers. In many countries your team has to agree to this first.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxinsights', __DIR__.'/resources/views');
        Numbers::$late = max(1, (int) ($this->config('late') ?: 48));
        Questions::$team = (bool) $this->config('team');
        Week::$readers = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $this->config('letter')) ?: []), fn (string $one): bool => (bool) filter_var($one, FILTER_VALIDATE_EMAIL)));
        Event::listen('permissions', fn (): array => ['admin.bxinsights.view' => 'See the numbers of the shop']);
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Numbers::keep())->name('bxinsights-day')->dailyAt('23:50')->withoutOverlapping(60)->onOneServer();
            Schedule::call(fn () => Week::post())->name('bxinsights-week')->weeklyOn(1, '08:00')->withoutOverlapping(60)->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
        Numbers::keep();
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}

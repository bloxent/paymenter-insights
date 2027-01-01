<?php

namespace Paymenter\Extensions\Others\BloxentInsights;

use App\Classes\Price;
use App\Models\Currency;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** The week in ten lines, on Monday morning. */
class Week extends Mailable
{
    /** @var list<string> */
    public static array $readers = [];

    public static function post(): int
    {
        if (config('settings.mail_disable')) {
            return 0;
        }
        $sent = 0;
        foreach (self::$readers as $one) {
            try {
                Mail::to($one)->send(new self);
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'The week at '.config('app.name'));
    }

    public function content(): Content
    {
        $frame = fn (string $which): string => Blade::render((string) config("settings.mail_$which"));

        return new Content(htmlString: $frame('header').self::inside().$frame('footer'));
    }

    public static function inside(): string
    {
        [$from, $to] = [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()];
        [$was, $end] = [$from->copy()->subWeek(), $to->copy()->subWeek()];
        $html = '<h1>The week at '.e(config('app.name')).'</h1><p>'.e($from->isoFormat('LL').' to '.$to->isoFormat('LL')).'</p>';
        $talk = Questions::talk($from, $to);
        $waits = Questions::waiting(0);
        if ($talk['many'] || $waits['many']) {
            $html .= self::lines('Tickets', ['New' => "$talk[many], the week before ".Questions::talk($was, $end)['many'], 'First answer after' => Questions::span($talk['first']), 'Waiting now' => $waits['many'].($waits['late'] ? ", of this $waits[late] too long" : '')]);
        }
        foreach (Numbers::currencies() as $currency) {
            $n = new Numbers($currency);
            $money = self::money($currency);
            [$running, $open, $left, $may] = [$n->running(), $n->open(), $n->left($from, $to), $n->mayLeave(3)];
            $lines = [
                'Came in' => $money($n->income($from, $to)).', the week before '.$money($n->income($was, $end)),
                'New customers' => (string) $n->newcomers($from, $to),
                'Every month' => $money($running['monthly']).' from '.$running['services'].' running services',
                'Next 30 days' => $money($n->ahead()).' if nobody leaves',
                'Not paid yet' => $money($open['sum']).($open['late_many'] ? ', of this '.$money($open['late']).' late' : ''),
                'Cancelled' => $left['many'] ? $left['many'].', worth '.$money($left['monthly']).' a month' : 'nobody',
            ];
            $html .= self::lines($currency, $lines);
            if ($may) {
                $html .= '<p>Worth a friendly word:</p><ul>'.implode('', array_map(fn (array $one): string => '<li><strong>'.e($one['name']).'</strong>: '.e(implode(', ', $one['signs'])).'</li>', $may)).'</ul>';
            }
        }

        return $html.'<p><a href="'.e(url('/admin/bloxent-insights')).'">All numbers</a></p>';
    }

    private static function lines(string $name, array $lines): string
    {
        return '<h2>'.e($name).'</h2><table width="100%" cellpadding="0" cellspacing="0">'.implode('', array_map(fn (string $name, string $value): string => '<tr><td style="padding:6px 16px 6px 0;vertical-align:top">'.e($name).'</td><td style="padding:6px 0;vertical-align:top"><strong>'.e($value).'</strong></td></tr>', array_keys($lines), $lines)).'</table>';
    }

    /** @return callable(float): string */
    public static function money(string $currency): callable
    {
        $of = Currency::find($currency);

        return fn (float $sum): string => $of ? (string) (new Price(['price' => 1, 'currency' => $of]))->format($sum) : number_format($sum, 2)." $currency";
    }
}

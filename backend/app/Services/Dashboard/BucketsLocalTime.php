<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Groups UTC timestamps by the restaurant's local time in SQL. */
trait BucketsLocalTime
{
    /**
     * SQL expression grouping a UTC timestamp column into the restaurant's local calendar days, months or
     * hours of the day. Each row
     * is shifted by the UTC offset in force at its own moment (the timezone's transitions between $from and $to,
     * e.g. Europe/Vienna's summer time), so a sale at 00:30 local time stays on its day whatever today's offset is.
     * Offsets and instants come from the timezone database, never from user input.
     */
    private function dateBucket(string $column, string $timezone, Carbon $from, Carbon $to, string $unit): string
    {
        $transitions = (new DateTimeZone($timezone))->getTransitions($from->getTimestamp(), $to->getTimestamp()) ?: [];
        $initial = $transitions === [] ? $from->utcOffset() * 60 : (int) $transitions[0]['offset'];

        $expression = $this->shifted($column, intdiv($initial, 60), $unit);
        if (count($transitions) < 2) {
            return $expression;
        }

        $case = 'CASE';
        $offset = $initial;
        foreach (array_slice($transitions, 1) as $transition) {
            $at = Carbon::createFromTimestampUTC((int) $transition['ts'])->format('Y-m-d H:i:s');
            $case .= " WHEN {$column} < '{$at}' THEN ".$this->shifted($column, intdiv($offset, 60), $unit);
            $offset = (int) $transition['offset'];
        }

        return $case.' ELSE '.$this->shifted($column, intdiv($offset, 60), $unit).' END';
    }

    private function shifted(string $column, int $offset, string $unit): string
    {
        [$sqlite, $pgsql, $mysql] = match ($unit) {
            'month' => ['%Y-%m', 'YYYY-MM', '%Y-%m'],
            'hour' => ['%H', 'HH24', '%H'],
            default => ['%Y-%m-%d', 'YYYY-MM-DD', '%Y-%m-%d'],
        };

        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('{$sqlite}', {$column}, '".($offset >= 0 ? '+' : '')."{$offset} minutes')",
            'pgsql' => "to_char({$column} + interval '{$offset} minutes', '{$pgsql}')",
            default => "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$offset} MINUTE), '{$mysql}')",
        };
    }
}

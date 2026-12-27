<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Timestamps are stored in UTC; days, weeks and months are the business's own.
 */
class BusinessTime
{
    public static function timezone(): string
    {
        return config('app.business_timezone');
    }

    public static function now(): Carbon
    {
        return now()->setTimezone(self::timezone());
    }

    /** Today's business date, for date-only columns such as payment_date. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /**
     * First and last business date of a filter period.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function dates(?string $period): array
    {
        $now = self::now();

        return match ($period) {
            'today' => [$now->toDateString(), $now->toDateString()],
            'week' => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString()],
            'month' => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            default => [null, null],
        };
    }

    /**
     * UTC instants covering whole business days, for timestamp columns.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function utcRange(string $startDate, string $endDate): array
    {
        return [
            Carbon::parse($startDate, self::timezone())->startOfDay()->utc(),
            Carbon::parse($endDate, self::timezone())->endOfDay()->utc(),
        ];
    }
}

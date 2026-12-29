<?php
/**
 * Ranking day boundaries in Asia/Karachi.
 * Gift timestamps are stored as UTC DATETIME (MySQL NOW() on UTC host).
 * Flutter daily/weekly dates are local Pakistan calendar days.
 */

if (!function_exists('ranking_app_timezone')) {
    function ranking_app_timezone(): string
    {
        return 'Asia/Karachi';
    }
}

if (!function_exists('ranking_normalize_date')) {
    function ranking_normalize_date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $m)) {
            return $m[1];
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d', $ts) : null;
    }
}

if (!function_exists('ranking_calendar_range_utc')) {
    /**
     * @return array{start:string,end:string}|null  UTC datetimes, end exclusive
     */
    function ranking_calendar_range_utc(?string $startDate, ?string $endDate): ?array
    {
        $start = ranking_normalize_date($startDate);
        $end = ranking_normalize_date($endDate);
        if ($start === null && $end === null) {
            return null;
        }
        if ($start === null) {
            $start = $end;
        }
        if ($end === null) {
            $end = $start;
        }
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        $tz = new DateTimeZone(ranking_app_timezone());
        $utc = new DateTimeZone('UTC');
        $from = new DateTime($start . ' 00:00:00', $tz);
        $to = new DateTime($end . ' 00:00:00', $tz);
        $to->modify('+1 day');
        $from->setTimezone($utc);
        $to->setTimezone($utc);

        return [
            'start' => $from->format('Y-m-d H:i:s'),
            'end' => $to->format('Y-m-d H:i:s'),
        ];
    }
}

if (!function_exists('ranking_today_range_utc')) {
    function ranking_today_range_utc(): array
    {
        $now = new DateTime('now', new DateTimeZone(ranking_app_timezone()));
        $day = $now->format('Y-m-d');
        return ranking_calendar_range_utc($day, $day);
    }
}

if (!function_exists('ranking_append_created_at_filter')) {
    function ranking_append_created_at_filter(
        array &$whereConditions,
        array &$params,
        string &$paramTypes,
        $startDate,
        $endDate,
        string $column = 'gt.created_at'
    ): void {
        $range = ranking_calendar_range_utc(
            $startDate !== null ? (string) $startDate : null,
            $endDate !== null ? (string) $endDate : null
        );
        if ($range === null) {
            return;
        }
        $whereConditions[] = "{$column} >= ?";
        $params[] = $range['start'];
        $paramTypes .= 's';
        $whereConditions[] = "{$column} < ?";
        $params[] = $range['end'];
        $paramTypes .= 's';
    }
}

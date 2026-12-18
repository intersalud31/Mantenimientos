<?php

namespace App\Services\Sgi;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OverflowException;

final class ActivityGenerator
{
    public static function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }
        return $date;
    }

    /**
     * Interval: unit=days|weeks|months|years, every=positive integer.
     * Calendar: months=[1..12], slots=[[start day,end day],...].
     * Dates: dates=[YYYY-MM-DD,...]. Window periods retain their precision.
     * @return array<int,array{key:string,start:string,end:string,precision:string}>
     */
    public function generate(string $plan, string $anchor, string $from, string $until, array $rule, ?string $end = null, int $limit = 10000, bool $afterAnchor = false): array
    {
        if (($rule['start_is_first'] ?? false) === true) $afterAnchor = false;
        $origin = self::date($anchor);
        $first = self::date($from);
        $last = self::date($until);
        $expiry = $end === null ? $last : self::date($end);
        if ($plan === '' || $first > $last || $expiry < $origin || $limit < 1 || $limit > 10000
            || (int) $last->format('Y') - (int) $origin->format('Y') > 100) {
            throw new InvalidArgumentException('Invalid generation bounds (maximum 100 years and 10000 results).');
        }
        $result = [];
        $add = function (DateTimeImmutable $start, DateTimeImmutable $finish, string $precision) use (&$result, $plan, $origin, $first, $last, $expiry, $limit): void {
            if ($start < $origin || $start > $expiry || $finish < $first || $start > $last) return;
            $key = hash('sha256', json_encode([$plan, $start->format('Y-m-d'), $finish->format('Y-m-d'), $precision], JSON_THROW_ON_ERROR));
            $result[$key] = ['key' => $key, 'start' => $start->format('Y-m-d'), 'end' => $finish->format('Y-m-d'), 'precision' => $precision];
            if (count($result) > $limit) throw new OverflowException('Generation limit exceeded; no partial proposal returned.');
        };
        $mode = $rule['mode'] ?? 'interval';
        if ($mode === 'dates') {
            if (count($rule['dates'] ?? []) > 10000) throw new OverflowException('Too many explicit dates.');
            foreach ($rule['dates'] ?? [] as $value) {
                $date = self::date($value);
                $add($date, $date, 'date');
            }
        } elseif ($mode === 'calendar') {
            if (($rule['start_is_first'] ?? false) === true) {
                $add($origin,$origin,'date');
                $afterAnchor=true;
            }
            $months = $rule['months'] ?? range(1, 12);
            $slots = $rule['slots'] ?? [[1, 31]];
            if (!$months || !$slots) throw new InvalidArgumentException('Calendar requires months and periods.');
            if (count($slots) > 31 || count($months) > 12) throw new InvalidArgumentException('Too many calendar entries.');
            foreach ($months as $month) {
                if (!is_int($month) || $month < 1 || $month > 12) throw new InvalidArgumentException('Invalid month.');
            }
            foreach ($slots as $slot) {
                if (count($slot) !== 2 || !is_int($slot[0]) || !is_int($slot[1]) || $slot[0] < 1 || $slot[1] > 31 || $slot[0] > $slot[1]) {
                    throw new InvalidArgumentException('Invalid monthly period.');
                }
            }
            $cursor = $origin->modify('first day of this month');
            while ($cursor <= $last) {
                if (in_array((int) $cursor->format('n'), $months, true)) {
                    $days = (int) $cursor->format('t');
                    $occupied = [];
                    foreach ($slots as [$a, $b]) {
                        for ($day = min($a, $days); $day <= min($b, $days); $day++) {
                            if (isset($occupied[$day])) throw new InvalidArgumentException('Monthly periods overlap after end-of-month adjustment.');
                            $occupied[$day] = true;
                        }
                        $start = $cursor->setDate((int) $cursor->format('Y'), (int) $cursor->format('n'), min($a, $days));
                        $finish = $cursor->setDate((int) $cursor->format('Y'), (int) $cursor->format('n'), min($b, $days));
                        if ($afterAnchor && $start <= $origin) continue;
                        $add($start, $finish, $a === $b ? 'date' : ($a === 1 && $b === 31 ? 'month' : 'period'));
                    }
                }
                $cursor = $cursor->modify('+1 month');
            }
        } elseif ($mode === 'interval') {
            $every = $rule['every'] ?? 1;
            $unit = $rule['unit'] ?? 'months';
            if (!is_int($every) || $every < 1 || $every > 1200 || !in_array($unit, ['days', 'weeks', 'months', 'years'], true)) {
                throw new InvalidArgumentException('Invalid interval.');
            }
            for ($i = $afterAnchor ? 1 : 0; ; $i++) {
                $offset = $i * $every;
                if ($unit === 'months' || $unit === 'years') {
                    // Always derive from the original anchor, never from a clamped February date.
                    $month = $origin->modify('first day of this month')->modify('+' . ($unit === 'years' ? $offset * 12 : $offset) . ' months');
                    $date = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min((int) $origin->format('j'), (int) $month->format('t')));
                } else {
                    $date = $origin->modify('+' . $offset . ' ' . $unit);
                }
                if ($date > $last || $date > $expiry) break;
                $add($date, $date, 'date');
            }
        } else {
            throw new InvalidArgumentException('Unknown frequency mode.');
        }
        usort($result, static fn ($a, $b) => [$a['start'], $a['end'], $a['key']] <=> [$b['start'], $b['end'], $b['key']]);
        return array_values($result);
    }
}

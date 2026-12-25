<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Chuẩn bị số liệu để Blade vẽ biểu đồ doanh thu: nhãn tiếng Việt, cột nổi, trục tròn số, nhãn nào hiện trên màn hẹp. */
class SalesChart
{
    /** Dài hơn mức này thì gộp theo tuần, vì điện thoại không còn chỗ cho mỗi ngày một cột. */
    public const MAX_DAYS = 62;

    private const WEEKDAYS = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];

    private const WEEKDAYS_SHORT = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];

    /**
     * @param  array<string, int>  $daily  doanh thu theo ngày Y-m-d
     * @param  ?string  $focus  ngày cần nổi lên, bỏ trống thì lấy ngày cao nhất
     */
    public static function days(array $daily, ?string $focus = null): array
    {
        $today = today()->toDateString();
        // Ngày chưa tới không tính vào trung bình.
        $elapsed = count(array_filter(array_keys($daily), fn (string $day) => $day <= $today)) ?: count($daily);
        $average = array_sum($daily) / $elapsed;
        $few = count($daily) <= 10;
        $rows = [];
        $points = [];
        foreach ($daily as $day => $value) {
            $date = Carbon::parse($day);
            $name = self::dayName($date);
            $rows[] = [$name, $value];
            $isToday = $day === $today;
            $points[$day] = [
                'value' => $value,
                'name' => $isToday ? 'Hôm nay '.$date->format('d/m') : $name,
                'tick' => $few ? ($isToday ? 'Hôm nay' : self::WEEKDAYS_SHORT[$date->dayOfWeek]) : $date->format('d/m'),
                'sub' => $few ? $date->format('d/m') : null,
                'now' => $isToday,
            ];
        }
        $weekly = count($daily) > self::MAX_DAYS;

        return self::build($weekly ? self::weeks($daily) : $points, $weekly ? null : $focus, 10, true) + [
            'rows' => $rows,
            'unit' => 'Ngày',
            'weekly' => $weekly,
            'per_day' => (int) round($average),
            'average' => count($daily) > 1 ? (int) round($average * ($weekly ? 7 : 1)) : null,
        ];
    }

    /** Gộp theo tuần từ thứ Hai. Tuần đầu và tuần cuối chỉ gồm những ngày nằm trong kỳ. */
    private static function weeks(array $daily): array
    {
        $today = today()->toDateString();
        $weeks = [];
        foreach ($daily as $day => $value) {
            $key = Carbon::parse($day)->startOfWeek(CarbonInterface::MONDAY)->toDateString();
            $weeks[$key] ??= ['value' => 0, 'from' => $day, 'to' => $day];
            $weeks[$key]['value'] += $value;
            $weeks[$key]['to'] = $day;
        }

        return array_map(function (array $week) use ($today) {
            [$from, $to] = [Carbon::parse($week['from'])->format('d/m'), Carbon::parse($week['to'])->format('d/m')];

            return [
                'value' => $week['value'],
                'name' => $from === $to ? 'Ngày '.$from : $from.' đến '.$to,
                'tick' => $from,
                'sub' => null,
                'now' => $week['from'] <= $today && $today <= $week['to'],
            ];
        }, $weeks);
    }

    /**
     * @param  array<int, int>  $hourly  doanh thu của 24 giờ
     * @param  array{int, int}  $window  giờ đầu và giờ cuối cần vẽ
     */
    public static function hours(array $hourly, array $window): array
    {
        [$first, $last] = $window;
        $points = [];
        $rows = [];
        foreach (range($first, $last) as $hour) {
            $name = $hour.'h đến '.($hour + 1).'h';
            $rows[] = [$name, $hourly[$hour]];
            $points[$hour] = ['value' => $hourly[$hour], 'name' => $name, 'tick' => $hour.'h', 'sub' => null, 'now' => false];
        }
        $busy = self::busiest($hourly);
        $chart = self::build($points, null, 14, false);
        foreach ($chart['points'] as $hour => $point) {
            $chart['points'][$hour]['focus'] = $busy && $hour >= $busy['from'] && $hour < $busy['to'];
        }

        return $chart + ['rows' => $rows, 'unit' => 'Giờ', 'weekly' => false, 'average' => null, 'busy' => $busy];
    }

    /**
     * Khoảng giờ đáng vẽ: từ giờ đầu tới giờ cuối có doanh thu, nới ra cho đủ giờ mở cửa.
     * Đang xem riêng hôm nay thì không nới quá giờ hiện tại, phần đó chưa diễn ra.
     *
     * @return ?array{int, int}
     */
    public static function window(array $hourly, string $opens, string $closes, ?int $until = null): ?array
    {
        $sold = array_keys(array_filter($hourly));
        if (! $sold) {
            return null;
        }
        [$first, $last] = [min($sold), max($sold)];
        // Quán mở xuyên đêm thì giờ mở cửa không cho một khoảng liền trong ngày.
        if ($opens < $closes) {
            $open = (int) substr($opens, 0, 2);
            // Đóng lúc 22:00 thì giờ bán cuối là 21h.
            $close = (int) substr($closes, 0, 2) - (substr($closes, 3, 2) === '00' ? 1 : 0);
            $first = min($first, $open);
            $last = max($last, min($close, $until ?? 23));
        }
        // Một hai cột đứng trơ giữa khung rất khó đọc.
        while ($last - $first < 5) {
            $last < 23 ? $last++ : $first--;
        }

        return [$first, $last];
    }

    /**
     * Hai giờ liền nhau bán được nhiều nhất.
     *
     * @return ?array{from: int, to: int, value: int, share: int}
     */
    public static function busiest(array $hourly): ?array
    {
        $total = array_sum($hourly);
        if ($total <= 0) {
            return null;
        }
        $from = 0;
        $best = -1;
        for ($hour = 0; $hour < 23; $hour++) {
            if ($best < $hourly[$hour] + $hourly[$hour + 1]) {
                [$from, $best] = [$hour, $hourly[$hour] + $hourly[$hour + 1]];
            }
        }
        $to = $from + 2;
        // Bỏ giờ không bán được gì ra khỏi khung.
        if ($hourly[$from] === 0) {
            $from++;
        } elseif ($hourly[$from + 1] === 0) {
            $to--;
        }

        return ['from' => $from, 'to' => $to, 'value' => $best, 'share' => (int) round($best * 100 / $total)];
    }

    /**
     * Doanh thu cộng dồn trong ngày: hôm nay tới lúc này, và cả ngày hôm qua để so. Tọa độ theo phần trăm khung vẽ.
     *
     * @param  array<string, int>  $slots  doanh thu theo giờ, khóa "Y-m-d H"
     */
    public static function pace(array $slots, CarbonInterface $now, string $opens, string $closes): ?array
    {
        $days = [];
        foreach (['today' => $now->toDateString(), 'yesterday' => $now->copy()->subDay()->toDateString()] as $key => $day) {
            foreach (range(0, 23) as $hour) {
                $days[$key][$hour] = $slots[$day.' '.str_pad((string) $hour, 2, '0', STR_PAD_LEFT)] ?? 0;
            }
        }
        $window = self::window(array_map(fn (int $a, int $b) => $a + $b, $days['today'], $days['yesterday']), $opens, $closes);
        if (! $window) {
            return null;
        }
        [$first, $last] = $window;
        $width = $last + 1 - $first;
        $top = max(array_sum($days['today']), array_sum($days['yesterday']));
        $line = function (array $hours, float $end) use ($first, $width, $top): array {
            $points = [[0, 100]];
            $sum = 0;
            for ($hour = $first; $hour < $first + $width && $hour < $end; $hour++) {
                $sum += $hours[$hour];
                $points[] = [round((min($hour + 1, $end) - $first) * 100 / $width, 2), round(100 - $sum * 100 / $top, 2)];
            }

            return $points;
        };

        return [
            'today' => $line($days['today'], $now->hour + $now->minute / 60),
            'yesterday' => $line($days['yesterday'], 24),
            'yesterday_total' => array_sum($days['yesterday']),
            'from' => $first,
            'to' => $last + 1,
        ];
    }

    public static function dayName(CarbonInterface $date): string
    {
        return self::WEEKDAYS[$date->dayOfWeek].' '.$date->format('d/m');
    }

    /** Số tiền viết gọn cho trục và nhãn cột. */
    public static function short(int|float $value): string
    {
        return match (true) {
            $value >= 1000000 => self::trim($value / 1000000, 2).' tr',
            $value >= 1000 => self::trim($value / 1000, $value < 100000 ? 1 : 0).'k',
            default => number_format($value, 0, ',', '.'),
        };
    }

    /** Tỉ lệ phần trăm kiểu Việt Nam, bỏ số 0 thừa: 61,5% hoặc 25%. */
    public static function percent(int $part, int $whole): string
    {
        return self::trim($whole ? $part * 100 / $whole : 0, 1).'%';
    }

    private static function trim(float $value, int $decimals): string
    {
        $text = number_format($value, $decimals, ',', '.');

        return $decimals ? rtrim(rtrim($text, '0'), ',') : $text;
    }

    /** @param  int  $room  số nhãn trục ngang vừa một khung rộng; khung hẹp hiện một nửa */
    private static function build(array $points, int|string|null $focus, int $room, bool $fromEnd): array
    {
        $values = array_column($points, 'value');
        $max = $values ? max($values) : 0;
        $peak = $max > 0 ? array_search($max, array_combine(array_keys($points), $values), true) : null;
        $count = count($points);
        $every = max(1, (int) ceil($count / $room));
        $i = 0;
        foreach ($points as $key => $point) {
            // Đếm từ cuối về để ngày mới nhất luôn có nhãn.
            $step = $fromEnd ? $count - 1 - $i : $i;
            $points[$key]['label'] = $step % $every === 0 ? ($count > 8 && $step % (2 * $every) !== 0 ? 'wide' : 'always') : null;
            $points[$key]['focus'] = $key === ($focus ?? $peak);
            $points[$key]['cap'] = $key === $peak;
            $i++;
        }
        // Cột nổi không phải cột cao nhất thì cũng ghi số, trừ khi hai nhãn sẽ đè lên nhau.
        if ($focus !== null && $peak !== null && $focus !== $peak && $points[$focus]['value'] > 0) {
            $order = array_flip(array_keys($points));
            $points[$focus]['cap'] = abs($order[$focus] - $order[$peak]) > 1 || $max - $points[$focus]['value'] > $max * .15;
        }

        return ['points' => $points, 'peak' => $peak === null ? null : $points[$peak], 'top' => self::niceTop($max)];
    }

    /** Đỉnh trục tròn số, chọn sao cho vạch giữa cũng dễ đọc. */
    private static function niceTop(int $max): float
    {
        $max = max(1, $max);
        $power = 10 ** floor(log10($max));
        foreach ([1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8] as $step) {
            if ($step * $power >= $max) {
                return $step * $power;
            }
        }

        return 10 * $power;
    }
}

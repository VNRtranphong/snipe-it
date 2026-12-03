<?php

namespace App\Services\MaintenanceForms;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * "Sự cố & cam kết": the yearly commitment on cancelled shows.
 *
 *  - Commitment (per year, entered by an admin): total shows of the year
 *    and the maximum cancelled shows allowed (e.g. 400 / 500 000).
 *  - Only "Số suất hủy tính cho Tech" counts; "tính cho Rạp" is shown
 *    apart. Planned maintenance is never counted.
 *  - Incidents over 24h have no commitment: they are only reported.
 *  - Months / years are taken from the incident start date.
 */
class IncidentKpiService
{
    public const TABLE = 'incident_kpi_targets';

    /** Quota used from this % on: warning colour. */
    public const WARN_PCT = 80;

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::hasTable(self::TABLE);
            } catch (\Throwable $e) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    /** @return array{total_shows: ?int, max_cancelled: ?int, note: string, prepared_by: string, approved_by: string} */
    public function target(int $year): array
    {
        $row = self::ready() ? DB::table(self::TABLE)->where('year', $year)->first() : null;

        return [
            'total_shows' => $row && $row->total_shows !== null ? (int) $row->total_shows : null,
            'max_cancelled' => $row && $row->max_cancelled !== null ? (int) $row->max_cancelled : null,
            'note' => (string) ($row->note ?? ''),
            'prepared_by' => (string) ($row->prepared_by ?? ''),
            'approved_by' => (string) ($row->approved_by ?? ''),
        ];
    }

    /** @param array<string, mixed> $input */
    public function saveTarget(int $year, array $input, ?int $userId): void
    {
        if (! self::ready()) {
            throw new RuntimeException('Chưa chạy migrate cho bảng cam kết trên server.');
        }
        $num = function ($v): ?int {
            $digits = preg_replace('/[^\d]/', '', (string) $v);

            return $digits === '' ? null : (int) $digits;
        };
        $text = fn ($v, $max) => ($t = mb_substr(trim((string) $v), 0, $max)) !== '' ? $t : null;
        $data = [
            'total_shows' => $num($input['total_shows'] ?? ''),
            'max_cancelled' => $num($input['max_cancelled'] ?? ''),
            'note' => $text($input['note'] ?? '', 2000),
            'prepared_by' => $text($input['prepared_by'] ?? '', 191),
            'approved_by' => $text($input['approved_by'] ?? '', 191),
            'updated_by' => $userId,
            'updated_at' => Carbon::now(),
        ];
        if (DB::table(self::TABLE)->where('year', $year)->exists()) {
            DB::table(self::TABLE)->where('year', $year)->update($data);
        } else {
            DB::table(self::TABLE)->insert($data + ['year' => $year, 'created_at' => Carbon::now()]);
        }
    }

    /** @return list<int> years with a commitment */
    public function years(): array
    {
        return self::ready() ? DB::table(self::TABLE)->orderByDesc('year')->pluck('year')->map(fn ($y) => (int) $y)->all() : [];
    }

    /**
     * Everything the page and the export need.
     *
     * @param  list<array<string, mixed>>  $rows  decorated rows (IncidentReportRepository)
     * @param  array{total_shows: ?int, max_cancelled: ?int}  $target
     * @return array<string, mixed>
     */
    public static function build(array $rows, int $year, array $target, Carbon $now): array
    {
        $incidents = array_values(array_filter($rows, fn ($r) => empty($r['is_maintenance'])
            && $r['start_at'] instanceof Carbon && (int) $r['start_at']->format('Y') === $year));

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = ['incidents' => 0, 'over24' => 0, 'cancelled' => 0, 'cancelled_cinema' => 0];
        }
        $sites = [];
        $equipment = [];
        $over24 = [];
        $withCancel = [];
        foreach ($incidents as $r) {
            $m = (int) $r['start_at']->format('n');
            $c = (int) ($r['cancelled_count'] ?? 0);
            $cc = (int) ($r['cancelled_cinema_count'] ?? 0);
            $late = ! empty($r['overdue']);
            $months[$m]['incidents']++;
            $months[$m]['over24'] += $late ? 1 : 0;
            $months[$m]['cancelled'] += $c;
            $months[$m]['cancelled_cinema'] += $cc;

            $site = (string) ($r['site'] ?? '') !== '' ? (string) $r['site'] : '(chưa rõ rạp)';
            $sites[$site] ??= ['name' => $site, 'incidents' => 0, 'over24' => 0, 'cancelled' => 0, 'cancelled_cinema' => 0];
            $sites[$site]['incidents']++;
            $sites[$site]['over24'] += $late ? 1 : 0;
            $sites[$site]['cancelled'] += $c;
            $sites[$site]['cancelled_cinema'] += $cc;

            $eq = (string) ($r['equipment'] ?? '') !== '' ? (string) $r['equipment'] : 'Khác';
            $equipment[$eq] ??= ['name' => $eq, 'incidents' => 0, 'over24' => 0, 'cancelled' => 0, 'cancelled_cinema' => 0];
            $equipment[$eq]['incidents']++;
            $equipment[$eq]['over24'] += $late ? 1 : 0;
            $equipment[$eq]['cancelled'] += $c;
            $equipment[$eq]['cancelled_cinema'] += $cc;

            if ($late) {
                $over24[] = $r;
            }
            if ($c > 0) {
                $withCancel[] = $r;
            }
        }
        $sort = fn ($a, $b) => $b['cancelled'] <=> $a['cancelled'] ?: $b['incidents'] <=> $a['incidents'] ?: strnatcasecmp($a['name'], $b['name']);
        uasort($sites, $sort);
        uasort($equipment, $sort);
        $byStart = fn ($a, $b) => $a['start_at']->getTimestamp() <=> $b['start_at']->getTimestamp();
        usort($over24, $byStart);
        usort($withCancel, fn ($a, $b) => $b['cancelled_count'] <=> $a['cancelled_count'] ?: $byStart($a, $b));

        $cancelled = array_sum(array_column($months, 'cancelled'));
        $max = $target['max_cancelled'] ?? null;
        $shows = $target['total_shows'] ?? null;

        // Share of the year already gone.
        $currentYear = (int) $now->format('Y');
        if ($year < $currentYear) {
            $elapsed = 1.0;
        } elseif ($year > $currentYear) {
            $elapsed = 0.0;
        } else {
            $daysInYear = (int) Carbon::create($year, 12, 31)->format('z') + 1;
            $elapsed = ((int) $now->format('z') + 1) / $daysInYear;
        }

        $usedPct = $max ? round(100 * $cancelled / $max, 1) : null;
        $projection = $elapsed > 0 && $elapsed < 1 ? (int) round($cancelled / $elapsed) : ($elapsed >= 1 ? $cancelled : null);

        $cum = 0;
        $cumulative = [];
        $budget = [];
        $lastMonth = $year === $currentYear ? (int) $now->format('n') : ($year < $currentYear ? 12 : 0);
        for ($m = 1; $m <= 12; $m++) {
            $cum += $months[$m]['cancelled'];
            // months still to come have no cumulative value
            $cumulative[$m] = $m <= $lastMonth ? $cum : null;
            $budget[$m] = $max ? round($max * $m / 12, 1) : null;
        }

        $state = 'none';
        if ($max) {
            $state = $cancelled > $max ? 'over' : ($usedPct >= self::WARN_PCT ? 'warn' : 'ok');
        }

        return [
            'year' => $year,
            'target' => $target,
            'incidents' => count($incidents),
            'over24' => count($over24),
            'over24_pct' => count($incidents) ? round(100 * count($over24) / count($incidents), 1) : 0.0,
            'cancelled' => $cancelled,
            'cancelled_cinema' => array_sum(array_column($months, 'cancelled_cinema')),
            'incidents_with_cancel' => count($withCancel),
            'max' => $max,
            'shows' => $shows,
            'used_pct' => $usedPct,
            'remaining' => $max !== null ? $max - $cancelled : null,
            'rate_actual' => $shows ? 100 * $cancelled / $shows : null,
            'rate_target' => $shows && $max ? 100 * $max / $shows : null,
            'elapsed_pct' => round(100 * $elapsed, 1),
            'projection' => $projection,
            'projection_pct' => $max && $projection !== null ? round(100 * $projection / $max, 1) : null,
            'state' => $state,
            'passed' => $max ? $cancelled <= $max : null,
            'months' => $months,
            'cumulative' => $cumulative,
            'budget' => $budget,
            'sites' => array_values($sites),
            'equipment' => array_values($equipment),
            'over24_rows' => $over24,
            'cancel_rows' => $withCancel,
        ];
    }

    public static function pct(?float $v, int $dec = 1): string
    {
        return $v === null ? '–' : number_format($v, $dec, ',', '.').'%';
    }

    public static function rate(?float $v): string
    {
        return $v === null ? '–' : rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',').'%';
    }

    /**
     * Year-end report: KPI (with signatures), months, cinemas, equipment,
     * incidents over 24h, incidents with cancelled shows.
     *
     * @param  array<string, mixed>  $k  build() result
     * @param  array<int, object>  $docs  maintenance id => incident document (BBSC number)
     */
    public static function export(array $k, array $docs, array $target, string $path): string
    {
        $y = $k['year'];
        $n = fn ($v) => $v === null ? null : (int) $v;
        $kpiRows = [
            ['Tổng số suất chiếu trong năm (cam kết)', $n($k['shows']), ''],
            ['Số suất hủy tối đa theo cam kết', $n($k['max']), $k['rate_target'] !== null ? 'Tỷ lệ cam kết '.self::rate($k['rate_target']) : ''],
            ['Số suất hủy thực tế (tính cho Tech)', $k['cancelled'], $k['rate_actual'] !== null ? 'Tỷ lệ thực tế '.self::rate($k['rate_actual']) : ''],
            ['% hạn mức cam kết đã dùng', self::pct($k['used_pct']), $k['passed'] === null ? 'Chưa nhập cam kết' : ($k['passed'] ? ($k['elapsed_pct'] >= 100 ? 'ĐẠT – trong cam kết' : 'Đang trong cam kết (năm chưa kết thúc)') : 'KHÔNG ĐẠT – vượt '.($k['cancelled'] - $k['max']).' suất')],
            ['Còn lại trong hạn mức', $k['remaining'], ''],
            ['Tổng số sự cố', $k['incidents'], $k['incidents_with_cancel'].' sự cố có hủy suất'],
            ['Số sự cố quá 24h', $k['over24'], self::pct($k['over24_pct']).' tổng số sự cố (không có cam kết, chỉ báo cáo)'],
            ['Số suất hủy tính cho Rạp (không tính cam kết)', $k['cancelled_cinema'], ''],
        ];
        if ($k['elapsed_pct'] < 100) {
            $kpiRows[] = ['Dự báo cả năm (theo tốc độ hiện tại, đã qua '.self::pct($k['elapsed_pct']).' năm)', $n($k['projection']), self::pct($k['projection_pct']).' hạn mức'];
        }

        $w = new SimpleXlsxWriter;
        $w->addSheet('Tổng hợp '.$y, ['Chỉ tiêu', 'Giá trị', 'Ghi chú'], $kpiRows, [
            'title' => 'BÁO CÁO SỰ CỐ & CAM KẾT SUẤT HỦY NĂM '.$y,
            'subtitle' => 'Chỉ tính suất hủy cho Tech, không tính phiếu bảo trì  |  Xuất lúc '.date('d/m/Y H:i').($target['note'] !== '' ? '  |  '.$target['note'] : ''),
            'widths' => [52, 18, 52],
            'rowStyles' => $k['passed'] === false ? [2 => 'red', 3 => 'red'] : [],
            'signatures' => [
                'place' => '........, ngày ..... tháng ..... năm ........',
                'blocks' => [
                    ['title' => 'Người lập', 'name' => $target['prepared_by']],
                    ['title' => 'Phê duyệt', 'name' => $target['approved_by']],
                ],
            ],
        ]);

        $mRows = [];
        $styles = [];
        for ($m = 1; $m <= 12; $m++) {
            $v = $k['months'][$m];
            $mRows[] = [sprintf('%02d/%d', $m, $y), $v['incidents'], $v['over24'], $v['cancelled'], $k['cumulative'][$m],
                $k['budget'][$m] !== null ? (int) round($k['budget'][$m]) : null,
                $k['max'] && $k['cumulative'][$m] !== null ? self::pct(100 * $k['cumulative'][$m] / $k['max']) : '', $v['cancelled_cinema']];
            if ($k['budget'][$m] !== null && $k['cumulative'][$m] !== null && $k['cumulative'][$m] > $k['budget'][$m]) {
                $styles[$m - 1] = 'red';
            }
        }
        $w->addSheet('Theo tháng', ['Tháng', 'Số sự cố', 'Quá 24h', 'Suất hủy (Tech)', 'Lũy kế suất hủy', 'Hạn mức lũy kế', '% hạn mức năm', 'Suất hủy (Rạp)'], $mRows, [
            'title' => 'SỰ CỐ & SUẤT HỦY THEO THÁNG – NĂM '.$y,
            'subtitle' => 'Dòng đỏ: lũy kế vượt hạn mức chia đều 12 tháng',
            'widths' => [12, 11, 10, 15, 16, 16, 14, 15],
            'rowStyles' => $styles,
            'totalRow' => ['Tổng', $k['incidents'], $k['over24'], $k['cancelled'], null, $n($k['max']), self::pct($k['used_pct']), $k['cancelled_cinema']],
        ]);

        foreach (['sites' => ['Theo rạp', 'Rạp'], 'equipment' => ['Theo thiết bị', 'Loại thiết bị']] as $key => [$sheet, $label]) {
            $rows = [];
            foreach ($k[$key] as $i => $s) {
                $rows[] = [$i + 1, $s['name'], $s['incidents'], $s['over24'], $s['cancelled'], $k['max'] ? self::pct(100 * $s['cancelled'] / $k['max']) : '', $s['cancelled_cinema']];
            }
            $w->addSheet($sheet, ['STT', $label, 'Số sự cố', 'Quá 24h', 'Suất hủy (Tech)', '% hạn mức năm', 'Suất hủy (Rạp)'], $rows, [
                'title' => mb_strtoupper($sheet).' – NĂM '.$y,
                'widths' => [6, 30, 11, 10, 15, 14, 15],
                'totalRow' => ['Tổng', null, $k['incidents'], $k['over24'], $k['cancelled'], self::pct($k['used_pct']), $k['cancelled_cinema']],
            ]);
        }

        $list = function (array $rows) use ($docs): array {
            $out = [];
            foreach ($rows as $i => $r) {
                $doc = $docs[(int) $r['id']] ?? null;
                $out[] = [
                    $i + 1,
                    $doc->number ?? '',
                    $r['start_at']->format('d/m/Y H:i'),
                    ($r['completed_at_dt'] ?? null) instanceof Carbon ? $r['completed_at_dt']->format('d/m/Y H:i') : 'Chưa hoàn thành',
                    (string) ($r['duration_label'] ?? ''),
                    (string) ($r['site'] ?? ''),
                    (string) ($r['hall_label'] ?? ''),
                    (string) ($r['equipment'] ?? ''),
                    (string) ($r['name'] ?? ''),
                    (int) ($r['cancelled_count'] ?? 0) ?: null,
                ];
            }

            return $out;
        };
        $headers = ['STT', 'Số biên bản', 'Bắt đầu', 'Hoàn thành', 'Thời gian', 'Rạp', 'Hall', 'Thiết bị', 'Nội dung', 'Suất hủy (Tech)'];
        $widths = [6, 26, 16, 16, 12, 20, 8, 14, 40, 12];
        $w->addSheet('Sự cố quá 24h', $headers, $list($k['over24_rows']), ['title' => 'SỰ CỐ QUÁ 24H – NĂM '.$y, 'widths' => $widths]);
        $w->addSheet('Sự cố có hủy suất', $headers, $list($k['cancel_rows']), ['title' => 'SỰ CỐ CÓ HỦY SUẤT – NĂM '.$y, 'widths' => $widths,
            'totalRow' => ['Tổng', null, null, null, null, null, null, null, count($k['cancel_rows']).' sự cố', $k['cancelled']]]);

        return $w->save($path);
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sửa tài sản "bàn giao sai rạp".
 *
 * Bối cảnh: một số tài sản được checkout (bàn giao) tới sai phòng/rạp, sau đó
 * người dùng chỉ Edit lại location cho hiển thị đúng — nhưng bản ghi checkout
 * (assigned_to) vẫn trỏ tới phòng/rạp sai, không có lần thu hồi. Hệ quả: nhìn
 * đúng nhưng logic vẫn "đang bàn giao ở nơi sai".
 *
 * Lệnh này CHỈ xử nhóm "khác rạp" (assigned_to thuộc rạp khác với location hiện
 * tại) và đặt assigned_to = location_id cho khớp vị trí thực. KHÔNG đụng nhóm mà
 * assigned_to đã đúng rạp (location chỉ ở mức rạp của chính Hall đó).
 *
 * "Chỉ sửa cho khớp": cập nhật đúng cột assigned_to bằng truy vấn thẳng — không
 * tạo log thu hồi/bàn giao, không đổi last_checkout, không đổi updated_at.
 */
class FixWrongCinemaCheckout extends Command
{
    protected $signature = 'assets:fix-wrong-cinema
        {--dry : Chỉ xem sẽ sửa gì, không ghi}
        {--only-hall : Chỉ sửa khi location hiện tại là Hall cụ thể (bỏ các máy location chỉ ở mức rạp)}';

    protected $description = 'Sửa checkout sai rạp: đặt assigned_to = location hiện tại (nhóm khác rạp). Không tạo log, giữ nguyên ngày.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $onlyHall = (bool) $this->option('only-hall');

        $locs = Location::query()->get(['id', 'name', 'parent_id'])->keyBy('id');
        $path = function (?int $id) use ($locs): string {
            $l = $id ? ($locs[$id] ?? null) : null;
            if (! $l) {
                return '—';
            }
            $p = $l->parent_id ? ($locs[$l->parent_id]->name ?? '') : '';

            return ($p !== '' ? $p.' › ' : '').$l->name;
        };

        // Pass 1: gom các máy nhóm C (khác rạp), đọc-only.
        $targets = [];     // list of [id, asset_tag, location_id, locIsHall, giao, hientai]
        $skipSite = 0;
        Asset::query()
            ->whereNotNull('assigned_to')
            ->where('assigned_type', 'like', '%Location%')
            ->whereColumn('assigned_to', '!=', 'location_id')
            ->select(['id', 'asset_tag', 'assigned_to', 'location_id'])
            ->chunkById(1000, function ($chunk) use (&$targets, &$skipSite, $locs, $path, $onlyHall): void {
                foreach ($chunk as $a) {
                    $ass = $locs[$a->assigned_to] ?? null;
                    $loc = $locs[$a->location_id] ?? null;
                    if (! $ass || ! $loc) {
                        continue;
                    }
                    $isA = $ass->parent_id && $ass->parent_id == $loc->id;                                  // location = rạp của chính Hall assigned
                    $isB = $ass->parent_id && $loc->parent_id && $ass->parent_id == $loc->parent_id;        // khác Hall cùng rạp
                    if ($isA || $isB) {
                        continue;   // không phải "khác rạp" → bỏ qua
                    }
                    $locIsHall = (bool) $loc->parent_id;
                    if ($onlyHall && ! $locIsHall) {
                        $skipSite++;

                        continue;
                    }
                    $targets[] = [
                        'id' => (int) $a->id,
                        'tag' => (string) $a->asset_tag,
                        'loc' => (int) $a->location_id,
                        'hall' => $locIsHall,
                        'giao' => $path((int) $a->assigned_to),
                        'now' => $path((int) $a->location_id),
                    ];
                }
            });

        $toHall = array_filter($targets, fn ($t) => $t['hall']);
        $toSite = array_filter($targets, fn ($t) => ! $t['hall']);

        foreach ($targets as $t) {
            $this->line(sprintf('%-12s [%s]  giao→ %-34s  =>  %s', $t['tag'], $t['hall'] ? 'Hall' : 'RẠP ', $t['giao'], $t['now']));
        }

        $this->newLine();
        $this->info(($dry ? '[DRY] sẽ sửa ' : 'Đã sửa ').count($targets).' máy khác rạp'
            .'  (location=Hall: '.count($toHall).', location=RẠP: '.count($toSite).')'
            .($onlyHall ? '  | bỏ qua '.$skipSite.' máy location chỉ ở mức rạp' : ''));

        if (! $dry && $targets) {
            foreach (array_chunk($targets, 500) as $batch) {
                foreach ($batch as $t) {
                    // cập nhật thẳng cột, không bắn event / không đổi timestamps
                    DB::table('assets')->where('id', $t['id'])->update(['assigned_to' => $t['loc']]);
                }
            }
            $this->info('Xong. assigned_type giữ nguyên (Location); không tạo log, không đổi ngày.');
        }

        return self::SUCCESS;
    }
}

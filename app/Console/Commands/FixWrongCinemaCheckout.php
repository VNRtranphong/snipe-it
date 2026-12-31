<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\Location;
use App\Services\MaintenanceForms\MaintenanceFormExporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sửa tài sản "bàn giao sai rạp".
 *
 * Bối cảnh: một số tài sản được checkout (bàn giao) tới sai phòng/rạp, sau đó
 * người dùng chỉ Edit lại location cho hiển thị đúng — nhưng bản ghi checkout
 * (assigned_to) vẫn trỏ tới phòng/rạp sai, không có lần thu hồi.
 *
 * Lệnh này CHỈ xử nhóm "khác rạp" (assigned_to thuộc rạp khác với location hiện
 * tại). Đích đến mỗi máy:
 *   - location là Hall cụ thể   → gán thẳng Hall đó.
 *   - location chỉ ở mức RẠP    → lấy đúng rạp đó, rồi đọc số Hall từ TÊN thiết
 *     bị (vd "ĐN Server HALL5" → Hall 5) để tìm Location Hall tương ứng trong
 *     rạp. Không đọc được Hall từ tên thì để ở mức rạp (ít nhất hết sai rạp).
 *
 * "Chỉ sửa cho khớp": cập nhật thẳng cột assigned_to — không tạo log, không đổi
 * last_checkout, không đổi updated_at. Xuất file rollback CSV trước khi ghi;
 * hoàn tác bằng --undo=<file>.
 */
class FixWrongCinemaCheckout extends Command
{
    protected $signature = 'assets:fix-wrong-cinema
        {--dry : Chỉ xem sẽ sửa gì, không ghi}
        {--only-hall : Chỉ sửa khi đích đến là Hall cụ thể (bỏ các máy chỉ ra được tới rạp)}
        {--undo= : Hoàn tác: đường dẫn file rollback CSV đã xuất trước đó}';

    protected $description = 'Sửa checkout sai rạp: assigned_to = Hall đúng (ưu tiên location, fallback số Hall trong tên). Không log, giữ ngày. Có rollback + undo.';

    public function handle(): int
    {
        $undo = (string) $this->option('undo');
        if ($undo !== '') {
            return $this->runUndo($undo);
        }

        $dry = (bool) $this->option('dry');
        $onlyHall = (bool) $this->option('only-hall');

        $locs = Location::query()->get(['id', 'name', 'parent_id'])->keyBy('id');

        // map: rạp(parent) -> [so_hall => location_id] (đọc số hall từ tên từng phòng con)
        $hallsBySite = [];
        foreach ($locs as $l) {
            if (! $l->parent_id) {
                continue;
            }
            $n = MaintenanceFormExporter::hallFromName((string) $l->name);
            if ($n !== null) {
                $hallsBySite[$l->parent_id][$n] ??= $l->id;
            }
        }

        $path = function (?int $id) use ($locs): string {
            $l = $id ? ($locs[$id] ?? null) : null;
            if (! $l) {
                return '—';
            }
            $p = $l->parent_id ? ($locs[$l->parent_id]->name ?? '') : '';

            return ($p !== '' ? $p.' › ' : '').$l->name;
        };

        $targets = [];   // [id, tag, old, new, kind, giao, den]
        Asset::query()
            ->whereNotNull('assigned_to')
            ->where('assigned_type', 'like', '%Location%')
            ->whereColumn('assigned_to', '!=', 'location_id')
            ->select(['id', 'asset_tag', 'name', 'assigned_to', 'location_id'])
            ->chunkById(1000, function ($chunk) use (&$targets, $locs, $hallsBySite, $path, $onlyHall): void {
                foreach ($chunk as $a) {
                    $ass = $locs[$a->assigned_to] ?? null;
                    $loc = $locs[$a->location_id] ?? null;
                    if (! $ass || ! $loc) {
                        continue;
                    }
                    $isA = $ass->parent_id && $ass->parent_id == $loc->id;
                    $isB = $ass->parent_id && $loc->parent_id && $ass->parent_id == $loc->parent_id;
                    if ($isA || $isB) {
                        continue;   // không phải "khác rạp"
                    }

                    // Xác định đích đến.
                    if ($loc->parent_id) {
                        $dest = (int) $loc->id;        // location đã là Hall
                        $kind = 'Hall';
                    } else {
                        // location là RẠP → thử đọc Hall từ tên thiết bị, tìm trong rạp đó
                        $siteId = (int) $loc->id;
                        $n = MaintenanceFormExporter::hallFromName((string) $a->name);
                        $hallId = ($n !== null) ? ($hallsBySite[$siteId][$n] ?? null) : null;
                        if ($hallId) {
                            $dest = (int) $hallId;
                            $kind = 'Hall(tên)';
                        } else {
                            $dest = $siteId;
                            $kind = 'RẠP';
                        }
                    }

                    if ($dest == (int) $a->assigned_to) {
                        continue;   // đã đúng rồi, không cần sửa
                    }
                    if ($onlyHall && $kind === 'RẠP') {
                        continue;
                    }

                    $targets[] = [
                        'id' => (int) $a->id,
                        'tag' => (string) $a->asset_tag,
                        'old' => (int) $a->assigned_to,
                        'new' => $dest,
                        'kind' => $kind,
                        'giao' => $path((int) $a->assigned_to),
                        'den' => $path($dest),
                    ];
                }
            });

        foreach ($targets as $t) {
            $this->line(sprintf('%-12s [%-9s] giao→ %-32s =>  %s', $t['tag'], $t['kind'], $t['giao'], $t['den']));
        }
        $this->newLine();
        $byKind = array_count_values(array_column($targets, 'kind'));
        $this->info(($dry ? '[DRY] sẽ sửa ' : 'Đã sửa ').count($targets).' máy  ('
            .collect($byKind)->map(fn ($v, $k) => "$k: $v")->implode(', ').')');

        if ($dry || ! $targets) {
            return self::SUCCESS;
        }

        $dir = storage_path('app/fixes');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir.'/fix-wrong-cinema-'.date('Ymd-His').'.csv';
        $fh = fopen($file, 'w');
        fputcsv($fh, ['asset_id', 'old_assigned_to', 'new_assigned_to', 'asset_tag']);
        foreach ($targets as $t) {
            fputcsv($fh, [$t['id'], $t['old'], $t['new'], $t['tag']]);
        }
        fclose($fh);
        $this->warn('Đã lưu rollback: '.$file);

        foreach ($targets as $t) {
            DB::table('assets')->where('id', $t['id'])->update(['assigned_to' => $t['new']]);
        }
        $this->info('Xong. assigned_type giữ nguyên (Location); không tạo log, không đổi ngày.');
        $this->line('Hoàn tác nếu cần:  php artisan assets:fix-wrong-cinema --undo='.$file);

        return self::SUCCESS;
    }

    private function runUndo(string $file): int
    {
        if (! is_file($file)) {
            $this->error('Không thấy file: '.$file);

            return self::FAILURE;
        }
        $fh = fopen($file, 'r');
        fgetcsv($fh); // header
        $n = 0;
        while (($row = fgetcsv($fh)) !== false) {
            if (count($row) < 2) {
                continue;
            }
            DB::table('assets')->where('id', (int) $row[0])->update(['assigned_to' => (int) $row[1]]);
            $n++;
        }
        fclose($fh);
        $this->info('Đã hoàn tác '.$n.' máy về assigned_to cũ.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Services\MaintenanceForms\IncidentDocumentService;
use App\Services\MaintenanceForms\InventoryRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Đổi tên rạp đã lưu trong từng sự cố cho khớp sau khi đổi tên location.
 *
 * Khi thêm tiền tố (vd "Galaxy ") vào tên tất cả các rạp trong Snipe-IT, tên
 * rạp lưu đóng băng ở biên bản đã chốt (incident_report_documents) và tên auto
 * (incident_report_sites) không còn khớp nhau → bộ lọc bị tách đôi
 * ("Go An Lạc" và "Galaxy Go An Lạc" thành 2 mục). Lệnh này đổi tên CHUỖI site
 * đã lưu đúng theo cách đã đổi — CÙNG một rạp, chỉ đổi nhãn — nên không
 * re-resolve và không đụng tới các chỉnh tay trước đó. File PDF biên bản đã ký
 * không bị thay đổi; chỉ cập nhật nhãn site dùng để lọc / báo cáo.
 */
class RenameIncidentSites extends Command
{
    protected $signature = 'incident:rename-sites
        {--prefix=Galaxy : Tiền tố đã thêm vào tên rạp}
        {--dry : Chỉ xem sẽ đổi gì, không ghi}';

    protected $description = 'Đổi tên rạp đã lưu trong sự cố cho khớp tên location mới (sau khi thêm tiền tố).';

    public function handle(): int
    {
        $prefix = trim((string) $this->option('prefix'));
        if ($prefix === '') {
            $this->error('Thiếu --prefix.');

            return self::FAILURE;
        }
        $pfx = $prefix.' ';
        $dry = (bool) $this->option('dry');

        // 1) map tên cũ -> tên mới, dựng từ các location hiện tại bắt đầu bằng tiền tố.
        $map = [];
        foreach (Location::query()->get(['id', 'name']) as $loc) {
            $new = trim((string) $loc->name);
            if ($new === '' || ! Str::startsWith($new, $pfx)) {
                continue;
            }
            $old = trim(Str::after($new, $pfx));
            if ($old === '' || $old === $new) {
                continue;
            }
            if (InventoryRepository::isExcludedSite($old) || InventoryRepository::isExcludedSite($new)) {
                continue;
            }
            $map[$old] = $new;
        }

        if (! $map) {
            $this->warn('Không thấy location nào bắt đầu bằng "'.$pfx.'". Kiểm tra lại --prefix.');

            return self::SUCCESS;
        }

        $tables = array_values(array_filter([
            IncidentDocumentService::SITES,   // auto + manual
            IncidentDocumentService::TABLE,   // locked / official (đóng băng lúc chốt)
        ], fn (string $t): bool => Schema::hasTable($t) && Schema::hasColumn($t, 'site')));

        if (! $tables) {
            $this->warn('Chưa có bảng site của sự cố.');

            return self::SUCCESS;
        }

        $this->info(($dry ? '[DRY] ' : '').'Đổi tên theo tiền tố "'.$prefix.'": '.count($map).' rạp, '.count($tables).' bảng.');

        $rows = [];
        $grand = 0;
        foreach ($map as $old => $new) {
            $n = 0;
            foreach ($tables as $t) {
                $q = DB::table($t)->where('site', $old);
                $c = (clone $q)->count();
                if ($c > 0 && ! $dry) {
                    $q->update(['site' => mb_substr($new, 0, 191)]);
                }
                $n += $c;
            }
            if ($n > 0) {
                $rows[] = [$old, '→ '.$new, $n];
                $grand += $n;
            }
        }

        if ($rows) {
            $this->table(['Tên cũ', 'Đổi thành', 'Số bản ghi'], $rows);
        }
        $this->info(($dry ? '[DRY] Sẽ đổi ' : 'Đã đổi ').$grand.' bản ghi.');

        // 2) báo các tên site đã lưu chưa khớp map và cũng chưa phải tên mới, để tự rà.
        $known = array_merge(array_keys($map), array_values($map));
        $leftover = [];
        foreach ($tables as $t) {
            foreach (DB::table($t)->whereNotNull('site')->where('site', '!=', '')->distinct()->pluck('site') as $s) {
                $s = (string) $s;
                if (! in_array($s, $known, true) && ! InventoryRepository::isExcludedSite($s)) {
                    $leftover[$s] = true;
                }
            }
        }
        if ($leftover) {
            $this->warn('Còn '.count($leftover).' tên site chưa khớp (tự kiểm tra, có thể là rạp đã xoá/đổi khác): '.implode('  |  ', array_keys($leftover)));
        }

        return self::SUCCESS;
    }
}

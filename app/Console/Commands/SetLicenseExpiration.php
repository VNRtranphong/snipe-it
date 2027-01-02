<?php

namespace App\Console\Commands;

use App\Models\License;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Đặt lại ngày hết hạn (expiration_date) cho license hàng loạt.
 *
 * Mặc định CHỈ sửa các license đang hết hạn hoặc sẽ hết trước ngày mới (null
 * hoặc expiration_date < ngày đích) — tức chỉ GIA HẠN, không bao giờ rút ngắn
 * license đang còn hạn xa hơn. Dùng --all để ép sửa tất cả.
 *
 * Có chạy thử (--dry), xuất file rollback CSV trước khi ghi, và hoàn tác bằng
 * --undo=<file>. Cập nhật thẳng cột, không bắn event / không đổi updated_at.
 */
class SetLicenseExpiration extends Command
{
    protected $signature = 'licenses:set-expiration
        {date? : Ngày hết hạn mới (YYYY-MM-DD hoặc DD/MM/YYYY), vd 2027-12-31}
        {--all : Sửa TẤT CẢ license, kể cả cái còn hạn xa hơn ngày mới}
        {--dry : Chỉ xem sẽ sửa gì, không ghi}
        {--undo= : Hoàn tác: đường dẫn file rollback CSV}';

    protected $description = 'Đặt lại expiration_date cho license hàng loạt (mặc định chỉ gia hạn). Có dry-run, rollback, undo.';

    public function handle(): int
    {
        $undo = (string) $this->option('undo');
        if ($undo !== '') {
            return $this->runUndo($undo);
        }

        $raw = (string) $this->argument('date');
        if ($raw === '') {
            $this->error('Thiếu ngày. Vd: php artisan licenses:set-expiration 2027-12-31');

            return self::FAILURE;
        }
        try {
            $target = str_contains($raw, '/')
                ? Carbon::createFromFormat('d/m/Y', $raw)->startOfDay()
                : Carbon::parse($raw)->startOfDay();
        } catch (\Throwable $e) {
            $this->error('Ngày không hợp lệ: '.$raw.' (dùng 2027-12-31 hoặc 31/12/2027)');

            return self::FAILURE;
        }
        $targetStr = $target->format('Y-m-d');
        $dry = (bool) $this->option('dry');
        $all = (bool) $this->option('all');

        $q = License::query()->select(['id', 'name', 'expiration_date']);
        if (! $all) {
            $q->where(function ($w) use ($targetStr) {
                $w->whereNull('expiration_date')->orWhere('expiration_date', '<', $targetStr);
            });
        }
        $licenses = $q->orderBy('name')->get();

        $targets = [];
        foreach ($licenses as $l) {
            $old = $l->expiration_date ? Carbon::parse($l->expiration_date)->format('Y-m-d') : '';
            if ($old === $targetStr) {
                continue;
            }
            $targets[] = ['id' => (int) $l->id, 'name' => (string) $l->name, 'old' => $old, 'new' => $targetStr];
        }

        foreach ($targets as $t) {
            $this->line(sprintf('%-45s  %-12s =>  %s', mb_strimwidth($t['name'], 0, 44, '…'), $t['old'] !== '' ? $t['old'] : '(trống)', $t['new']));
        }
        $this->newLine();
        $this->info(($dry ? '[DRY] sẽ sửa ' : 'Đã sửa ').count($targets).' license → hết hạn '.$targetStr
            .($all ? '  (tất cả)' : '  (chỉ cái đang/ sẽ hết hạn trước ngày này)'));

        if ($dry || ! $targets) {
            return self::SUCCESS;
        }

        $dir = storage_path('app/fixes');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir.'/license-expiration-'.date('Ymd-His').'.csv';
        $fh = fopen($file, 'w');
        fputcsv($fh, ['license_id', 'old_expiration', 'new_expiration', 'name']);
        foreach ($targets as $t) {
            fputcsv($fh, [$t['id'], $t['old'], $t['new'], $t['name']]);
        }
        fclose($fh);
        $this->warn('Đã lưu rollback: '.$file);

        foreach ($targets as $t) {
            DB::table('licenses')->where('id', $t['id'])->update(['expiration_date' => $t['new']]);
        }
        $this->info('Xong.');
        $this->line('Hoàn tác nếu cần:  php artisan licenses:set-expiration --undo='.$file);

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
            $old = trim((string) $row[1]);
            DB::table('licenses')->where('id', (int) $row[0])->update(['expiration_date' => $old !== '' ? $old : null]);
            $n++;
        }
        fclose($fh);
        $this->info('Đã hoàn tác '.$n.' license về ngày cũ.');

        return self::SUCCESS;
    }
}

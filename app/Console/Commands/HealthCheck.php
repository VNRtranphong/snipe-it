<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Post-deploy sanity check for a Snipe-IT install. Read-only: it inspects the
 * things that silently break an upgrade — OAuth key permissions, writable
 * storage, pending migrations, app key, disk space — and prints a PASS/WARN/
 * FAIL table. Returns a non-zero exit code when any check FAILs, so it can
 * gate a deploy script or CI step.
 *
 * Run as the web user so the writability checks reflect reality:
 *   sudo -u www-data php artisan snipeit:health
 */
class HealthCheck extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'snipeit:health';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check an install for the common post-upgrade problems (OAuth key permissions, writable storage, pending migrations, app key, disk space).';

    /**
     * Status constants for a single check.
     */
    private const OK = 'OK';

    private const WARN = 'WARN';

    private const FAIL = 'FAIL';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $rows = [];

        $rows[] = $this->checkAppKey();
        $rows[] = $this->checkDatabase();
        $rows[] = $this->checkPendingMigrations();
        $rows[] = $this->checkOauthKey('storage/oauth-private.key');
        $rows[] = $this->checkOauthKey('storage/oauth-public.key');
        $rows[] = $this->checkWritable('storage/app', 'Thư mục storage/app ghi được');
        $rows[] = $this->checkWritable('storage/app/backup-temp', 'Thư mục backup-temp ghi được', true);
        $rows[] = $this->checkWritable('storage/private_uploads/maintenances', 'Thư mục maintenances ghi được', true);
        $rows[] = $this->checkWritable('storage/logs', 'Thư mục logs ghi được');
        $rows[] = $this->checkWritable('bootstrap/cache', 'Thư mục bootstrap/cache ghi được');
        $rows[] = $this->checkDiskSpace();

        $this->table(['Kiểm tra', 'Kết quả', 'Chi tiết'], array_map(
            fn (array $r): array => [$r['label'], $this->badge($r['status']), $r['detail']],
            $rows
        ));

        $fails = count(array_filter($rows, fn (array $r): bool => $r['status'] === self::FAIL));
        $warns = count(array_filter($rows, fn (array $r): bool => $r['status'] === self::WARN));

        if ($fails > 0) {
            $this->error("Có {$fails} mục FAIL — cần xử lý trước khi dùng.");

            return self::FAILURE;
        }

        if ($warns > 0) {
            $this->warn("Mọi thứ chạy được, nhưng có {$warns} cảnh báo nên xem lại.");

            return self::SUCCESS;
        }

        $this->info('Tất cả OK.');

        return self::SUCCESS;
    }

    /**
     * @return array{label:string,status:string,detail:string}
     */
    private function checkAppKey(): array
    {
        $key = (string) config('app.key');

        return [
            'label' => 'APP_KEY đã đặt',
            'status' => $key !== '' ? self::OK : self::FAIL,
            'detail' => $key !== '' ? '' : 'APP_KEY trống — chạy php artisan key:generate',
        ];
    }

    /**
     * @return array{label:string,status:string,detail:string}
     */
    private function checkDatabase(): array
    {
        try {
            DB::connection()->getPdo();

            return ['label' => 'Kết nối database', 'status' => self::OK, 'detail' => (string) config('database.default')];
        } catch (Throwable $e) {
            return ['label' => 'Kết nối database', 'status' => self::FAIL, 'detail' => $e->getMessage()];
        }
    }

    /**
     * @return array{label:string,status:string,detail:string}
     */
    private function checkPendingMigrations(): array
    {
        try {
            Artisan::call('migrate:status');
            $pending = substr_count(Artisan::output(), 'Pending');

            return [
                'label' => 'Migration đã chạy hết',
                'status' => $pending === 0 ? self::OK : self::FAIL,
                'detail' => $pending === 0 ? '' : "Còn {$pending} migration chưa chạy — php artisan migrate --force",
            ];
        } catch (Throwable $e) {
            return ['label' => 'Migration đã chạy hết', 'status' => self::WARN, 'detail' => 'Không kiểm tra được: '.$e->getMessage()];
        }
    }

    /**
     * league/oauth2-server refuses a key that is group/world accessible; it
     * must be 600 or 660.
     *
     * @return array{label:string,status:string,detail:string}
     */
    private function checkOauthKey(string $relative): array
    {
        $path = base_path($relative);
        $label = 'Quyền '.basename($relative);

        if (! is_file($path)) {
            return ['label' => $label, 'status' => self::WARN, 'detail' => 'Không tìm thấy key (Passport đã cài chưa?)'];
        }

        clearstatcache(true, $path);
        $perms = fileperms($path) & 0777;
        $ok = in_array($perms, [0600, 0660], true);

        return [
            'label' => $label,
            'status' => $ok ? self::OK : self::FAIL,
            'detail' => $ok
                ? sprintf('%04o', $perms)
                : sprintf('Đang %04o, phải 0600/0660 — chmod 600 %s', $perms, $relative),
        ];
    }

    /**
     * @return array{label:string,status:string,detail:string}
     */
    private function checkWritable(string $relative, string $label, bool $createIfMissing = false): array
    {
        $path = base_path($relative);

        if (! is_dir($path)) {
            if ($createIfMissing) {
                return ['label' => $label, 'status' => self::WARN, 'detail' => 'Chưa tồn tại (sẽ tự tạo khi dùng): '.$relative];
            }

            return ['label' => $label, 'status' => self::FAIL, 'detail' => 'Không tồn tại: '.$relative];
        }

        return [
            'label' => $label,
            'status' => is_writable($path) ? self::OK : self::FAIL,
            'detail' => is_writable($path) ? '' : 'Không ghi được — xem lại quyền/owner',
        ];
    }

    /**
     * @return array{label:string,status:string,detail:string}
     */
    private function checkDiskSpace(): array
    {
        $free = @disk_free_space(base_path('storage'));

        if ($free === false) {
            return ['label' => 'Dung lượng đĩa', 'status' => self::WARN, 'detail' => 'Không đọc được'];
        }

        $gb = $free / (1024 ** 3);

        return [
            'label' => 'Dung lượng đĩa',
            'status' => $gb < 1 ? self::WARN : self::OK,
            'detail' => sprintf('Còn trống %.1f GB', $gb),
        ];
    }

    /**
     * Colour a status for the table.
     */
    private function badge(string $status): string
    {
        return match ($status) {
            self::OK => '<info>OK</info>',
            self::WARN => '<comment>WARN</comment>',
            default => '<error>FAIL</error>',
        };
    }
}

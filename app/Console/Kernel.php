<?php

namespace App\Console;

use App\Models\Setting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        if (Setting::getSettings()?->alerts_enabled === 1) {
            $schedule->command('snipeit:inventory-alerts')->daily();
            $schedule->command('snipeit:expiring-alerts')->daily();
            $schedule->command('snipeit:expected-checkin')->daily();
            $schedule->command('snipeit:upcoming-audits')->daily();
        }
        $schedule->command('snipeit:backup')->weekly();
        $schedule->command('backup:clean')->daily();

        // Sao lưu riêng thư mục maintenances (báo cáo dịch vụ, hình ảnh sự cố) —
        // gói chiếm dung lượng lớn nhất, tách khỏi backup chính cho nhẹ. Lệch giờ
        // một chút so với snipeit:backup để không chạy đè nhau.
        $schedule->command('snipeit:backup-maintenances')
            ->weeklyOn(0, '01:30')
            ->withoutOverlapping();
        $schedule->command('auth:clear-resets')->everyFifteenMinutes();
        $schedule->command('saml:clear_expired_nonces')->weekly();

        $schedule->command('snipeit:pull-inventory')
            ->daily()
            ->withoutOverlapping();

        // Push runs a few hours offset from the pull so the two
        // don't stack on a single Laravel scheduler tick if a slow
        // adapter's pull runs long.
        $schedule->command('snipeit:push-inventory')
            ->dailyAt('03:00')
            ->withoutOverlapping();

        // Deletes pending / rejected MCP OAuth clients older than 30
        // days
        $schedule->command('snipeit:prune-pending-oauth-clients')
            ->dailyAt('03:15')
            ->withoutOverlapping();
        // Đồng bộ spare part với budget app (tự bỏ qua nếu chưa có BUDGET_API_TOKEN).
        $schedule->command('budget:sync')
            ->everyFifteenMinutes()
            ->withoutOverlapping();
        // Gán rạp cho các sự cố/bảo trì theo lịch sử điều chuyển, chạy nền.
        $schedule->command('incident:resolve-sites')
            ->dailyAt('02:30')
            ->withoutOverlapping();
    }

    /**
     * This method is required by Laravel to handle any console routes
     * that are defined in routes/console.php.
     */
    protected function commands()
    {
        require base_path('routes/console.php');
        $this->load(__DIR__.'/Commands');
    }
}

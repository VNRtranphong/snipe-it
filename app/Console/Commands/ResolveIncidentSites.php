<?php

namespace App\Console\Commands;

use App\Services\MaintenanceForms\IncidentReportRepository;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Gán rạp cho các sự cố/bảo trì chưa có, theo vị trí thiết bị tại ngày xảy ra
 * (dựng lại từ lịch sử điều chuyển trong action_logs). Chạy ở nền để trang báo
 * cáo không phải tự gán khi xem — hữu ích khi tắt autostamp_on_view.
 */
class ResolveIncidentSites extends Command
{
    protected $signature = 'incident:resolve-sites
        {--days=30 : Chỉ xử lý các phiếu trong số ngày gần đây này}
        {--all : Xử lý toàn bộ lịch sử (bỏ qua --days)}';

    protected $description = 'Gán rạp cho sự cố/bảo trì chưa có theo lịch sử điều chuyển thiết bị.';

    public function handle(IncidentReportRepository $repository): int
    {
        $to = Carbon::now();
        $from = $this->option('all')
            ? Carbon::createFromTimestamp(0)
            : Carbon::now()->subDays(max(1, (int) $this->option('days')));

        $r = $repository->stampSites(['from' => $from, 'to' => $to]);

        $this->info(sprintf(
            'Đã quét %d phiếu: gán rạp %d, đánh dấu không đủ lịch sử %d.',
            $r['scanned'], $r['stamped'], $r['attempted']
        ));

        return self::SUCCESS;
    }
}

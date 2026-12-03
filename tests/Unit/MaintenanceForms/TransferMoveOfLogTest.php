<?php

namespace Tests\Unit\MaintenanceForms;

use App\Services\MaintenanceForms\TransferReportService;
use Tests\TestCase;

/**
 * Reads a single Snipe-IT action_logs row into a {from, to} location move.
 * This is the basis for both the transfer report and the "rạp theo lịch sử"
 * incident-site resolver, so its correctness matters across reports.
 */
class TransferMoveOfLogTest extends TestCase
{
    public function test_checkout_to_location(): void
    {
        $move = TransferReportService::moveOfLog((object) [
            'action_type' => 'checkout', 'target_type' => 'App\\Models\\Location',
            'target_id' => 11, 'location_id' => null, 'log_meta' => '',
        ]);

        $this->assertNull($move['from']);
        $this->assertSame(11, $move['to']);
        $this->assertSame('checkout', $move['kind']);
    }

    public function test_location_edit_reads_old_and_new(): void
    {
        $move = TransferReportService::moveOfLog((object) [
            'action_type' => 'update', 'target_type' => 'App\\Models\\Asset',
            'target_id' => 1, 'location_id' => null,
            'log_meta' => '{"location_id":{"old":11,"new":21}}',
        ]);

        $this->assertSame(11, $move['from']);
        $this->assertSame(21, $move['to']);
    }

    public function test_no_location_change_returns_null(): void
    {
        $this->assertNull(TransferReportService::moveOfLog((object) [
            'action_type' => 'update', 'target_type' => 'App\\Models\\Asset',
            'target_id' => 1, 'location_id' => null, 'log_meta' => '{}',
        ]));
    }
}

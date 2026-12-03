<?php

namespace Tests\Unit\MaintenanceForms;

use App\Services\MaintenanceForms\IncidentStatsService;
use Tests\TestCase;

/**
 * Tells a maintenance / preventive-service row apart from a real incident,
 * which drives the incident-vs-maintenance split in every report.
 */
class IncidentStatsServiceTest extends TestCase
{
    public function test_maintenance_rows_are_detected(): void
    {
        $this->assertTrue(IncidentStatsService::isMaintenance(['type' => 'Bảo trì định kỳ', 'name' => '']));
        $this->assertTrue(IncidentStatsService::isMaintenance(['type' => '', 'name' => 'Bảo dưỡng hệ thống âm thanh']));
        $this->assertTrue(IncidentStatsService::isMaintenance(['type' => 'Vệ sinh máy chiếu', 'name' => '']));
    }

    public function test_incident_rows_are_not_maintenance(): void
    {
        $this->assertFalse(IncidentStatsService::isMaintenance(['type' => 'Sự cố', 'name' => 'Mất tín hiệu HDMI']));
        $this->assertFalse(IncidentStatsService::isMaintenance(['type' => '', 'name' => 'Nguồn sáng không kích đèn']));
        $this->assertFalse(IncidentStatsService::isMaintenance([]));
    }
}

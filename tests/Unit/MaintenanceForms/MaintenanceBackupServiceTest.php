<?php

namespace Tests\Unit\MaintenanceForms;

use App\Services\MaintenanceForms\MaintenanceBackupService;
use PHPUnit\Framework\TestCase;

/**
 * Safety rules behind the maintenance backup/restore: which zip entries may be
 * written back (restore must never escape the maintenance folder), which
 * filenames the service will manage and prune, and the size helper.
 *
 * These assert pure, static logic with no database or Laravel container, so
 * the test extends PHPUnit's TestCase directly and runs without a
 * .env.testing file or a test database.
 */
class MaintenanceBackupServiceTest extends TestCase
{
    public function test_restore_target_accepts_files_inside_the_maintenance_folder(): void
    {
        $this->assertSame(
            'storage/private_uploads/maintenances/reports/r1.xlsx',
            MaintenanceBackupService::restoreTargetFor('storage/private_uploads/maintenances/reports/r1.xlsx')
        );
    }

    public function test_restore_target_normalises_backslashes(): void
    {
        $this->assertSame(
            'storage/private_uploads/maintenances/img/a.jpg',
            MaintenanceBackupService::restoreTargetFor('storage\\private_uploads\\maintenances\\img\\a.jpg')
        );
    }

    public function test_restore_target_skips_directory_entries(): void
    {
        $this->assertNull(MaintenanceBackupService::restoreTargetFor('storage/private_uploads/maintenances/reports/'));
    }

    public function test_restore_target_rejects_entries_outside_the_maintenance_folder(): void
    {
        $this->assertNull(MaintenanceBackupService::restoreTargetFor('storage/private_uploads/licenses/secret.key'));
        $this->assertNull(MaintenanceBackupService::restoreTargetFor('.env'));
    }

    public function test_restore_target_rejects_path_traversal(): void
    {
        $this->assertNull(MaintenanceBackupService::restoreTargetFor('storage/private_uploads/maintenances/../../evil.txt'));
        $this->assertNull(MaintenanceBackupService::restoreTargetFor('../../../etc/passwd'));
    }

    public function test_is_valid_name_accepts_a_real_archive_name(): void
    {
        $service = new MaintenanceBackupService();

        $this->assertTrue($service->isValidName('snipe-it-maintenances-2026-12-03-09-40-00.zip'));
    }

    public function test_is_valid_name_rejects_wrong_prefix_extension_or_path(): void
    {
        $service = new MaintenanceBackupService();

        // Main backup prefix, not a maintenance archive.
        $this->assertFalse($service->isValidName('snipe-it-2026-12-03-09-40-00.zip'));
        // Wrong extension.
        $this->assertFalse($service->isValidName('snipe-it-maintenances-2026-12-03.tar'));
        // Anything carrying a path separator is rejected (name !== basename).
        $this->assertFalse($service->isValidName('../snipe-it-maintenances-2026-12-03.zip'));
        $this->assertFalse($service->isValidName('maintenances/snipe-it-maintenances-2026-12-03.zip'));
    }

    public function test_human_size_formats_bytes(): void
    {
        $this->assertSame('512 B', MaintenanceBackupService::humanSize(512));
        $this->assertSame('1 KB', MaintenanceBackupService::humanSize(1024));
        $this->assertSame('1.5 KB', MaintenanceBackupService::humanSize(1536));
        $this->assertSame('7.59 MB', MaintenanceBackupService::humanSize(7959740));
        $this->assertSame('1 GB', MaintenanceBackupService::humanSize(1073741824));
    }
}

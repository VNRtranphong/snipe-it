<?php

namespace App\Console\Commands;

use App\Services\MaintenanceForms\MaintenanceBackupService;
use Illuminate\Console\Command;

/**
 * Backs up only the maintenance uploads folder
 * (storage/private_uploads/maintenances: service reports, incident images)
 * as a separate archive, so the weekly main backup (snipeit:backup) can
 * exclude this folder and stay small. All the work is in
 * {@see MaintenanceBackupService}, which writes only to the "maintenances"
 * folder and so can never touch the main "backups" set.
 */
class BackupMaintenances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'snipeit:backup-maintenances
        {--keep=8 : How many recent maintenance backups to keep}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Back up only the maintenance uploads folder (reports, images) as a separate, independently-retained archive.';

    /**
     * Execute the console command.
     */
    public function handle(MaintenanceBackupService $backups): int
    {
        @set_time_limit((int) config('backup.time_limit', 600));

        $result = $backups->backup((int) $this->option('keep'));

        if ($result === null) {
            $this->warn('Maintenance uploads folder not found, nothing to back up: '.$backups->sourcePath());

            return self::SUCCESS;
        }

        $this->info(
            'Backed up '.$result['files'].' file(s), '.MaintenanceBackupService::humanSize($result['bytes']).
            ' -> disk "'.MaintenanceBackupService::DISK.'" at '.$result['path'].'.'
        );

        return self::SUCCESS;
    }
}

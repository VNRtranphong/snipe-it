<?php

namespace App\Console\Commands;

use App\Services\MaintenanceForms\MaintenanceBackupService;
use Illuminate\Console\Command;

/**
 * Restores a maintenance backup created by {@see BackupMaintenances} back
 * into storage/private_uploads/maintenances. With no --file it restores the
 * most recent archive. Only files under the maintenance folder are written
 * (see MaintenanceBackupService::restore()), so nothing else on disk is
 * touched.
 */
class RestoreMaintenances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'snipeit:restore-maintenances
        {--file= : Backup filename to restore (default: the most recent)}
        {--force : Restore without asking for confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restore the maintenance uploads folder (reports, images) from a separate maintenance backup.';

    /**
     * Execute the console command.
     */
    public function handle(MaintenanceBackupService $backups): int
    {
        @set_time_limit((int) config('backup.time_limit', 600));

        $name = $this->option('file') ?: $backups->latest();

        if ($name === null) {
            $this->warn('No maintenance backup found to restore.');

            return self::SUCCESS;
        }

        if (! $backups->exists($name)) {
            $this->error("Backup not found: {$name}");
            $this->line('Available backups:');
            foreach ($backups->listBackups() as $item) {
                $this->line('  '.$item['name'].'  ('.MaintenanceBackupService::humanSize($item['bytes']).')');
            }

            return self::FAILURE;
        }

        if (! $this->option('force')
            && ! $this->confirm("Restore \"{$name}\" over storage/private_uploads/maintenances? Files with the same name will be overwritten.")) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $this->info("Restoring {$name}...");
        $result = $backups->restore($name);

        $this->info(
            'Restored '.$result['restored'].' file(s)'.
            ($result['skipped'] > 0 ? ', skipped '.$result['skipped'].' entry(ies) outside the maintenance folder' : '').'.'
        );

        return self::SUCCESS;
    }
}

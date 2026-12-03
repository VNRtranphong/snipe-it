<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Backs up only the maintenance uploads folder
 * (storage/private_uploads/maintenances: service reports, incident images)
 * as a separate archive with its own name and retention, so the weekly main
 * backup (snipeit:backup) can exclude this folder and stay small.
 *
 * The archive is written to the same 'backup' disk the main backup uses, so
 * it follows the existing BACKUP_FILESYSTEM_DRIVER setting (local or s3)
 * without any extra configuration. It lives under a different backup name
 * ("maintenances"), so its cleanup is counted independently of the main
 * backups and never touches them.
 */
class BackupMaintenances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'snipeit:backup-maintenances
        {--weeks=8 : How many weekly maintenance backups to keep}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Back up only the maintenance uploads folder (reports, images) as a separate, independently-retained archive.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        @set_time_limit((int) config('backup.time_limit', 600));

        $folder = base_path('storage/private_uploads/maintenances');

        if (! is_dir($folder)) {
            $this->warn("Maintenance uploads folder not found, nothing to back up: {$folder}");

            return self::SUCCESS;
        }

        $weeks = max(1, (int) $this->option('weeks'));

        /*
         * Build a files-only backup profile at runtime instead of publishing a
         * second config file. backup:run / backup:clean read config('backup')
         * when they execute, so overriding it here reshapes this one run only:
         * a different name (separate folder + independent cleanup), just the
         * maintenance folder, and no database dump.
         */
        config([
            'backup.backup.name' => 'maintenances',
            'backup.backup.source.databases' => [],
            'backup.backup.source.files.relative_path' => base_path(),
            'backup.backup.source.files.include' => [$folder],
            'backup.backup.source.files.exclude' => [],
            'backup.backup.destination.filename_prefix' => 'snipe-it-maintenances-',

            // Keep roughly one archive per week for the requested number of
            // weeks. keep_all_backups_for_days keeps the most recent run safe
            // regardless; the newest archive is never deleted either way.
            'backup.cleanup.default_strategy.keep_all_backups_for_days' => 7,
            'backup.cleanup.default_strategy.keep_daily_backups_for_days' => 0,
            'backup.cleanup.default_strategy.keep_weekly_backups_for_weeks' => $weeks,
            'backup.cleanup.default_strategy.keep_monthly_backups_for_months' => 0,
            'backup.cleanup.default_strategy.keep_yearly_backups_for_years' => 0,
            'backup.cleanup.default_strategy.delete_oldest_backups_when_using_more_megabytes_than' => PHP_INT_MAX,
        ]);

        $this->call('backup:run', [
            '--only-files' => true,
            '--disable-notifications' => true,
        ]);

        $this->call('backup:clean', [
            '--disable-notifications' => true,
        ]);

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Backs up only the maintenance uploads folder
 * (storage/private_uploads/maintenances: service reports, incident images)
 * as a separate archive, so the weekly main backup (snipeit:backup) can
 * exclude this folder and stay small.
 *
 * This command deliberately does NOT use spatie's backup:run / backup:clean.
 * Those resolve their destination and retention from config('backup.backup'),
 * and a runtime override of that name did not reliably stick when the command
 * was invoked in-process, which meant the archive landed in the main "backups"
 * folder and the cleanup thinned the main backups. Here the archive is built
 * and pruned by hand, writing only to the "maintenances" folder on the same
 * disk the main backup uses, so it can never touch the main "backups" set.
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
     * The disk the main backup already writes to (local or s3, per .env).
     */
    private const DISK = 'backup';

    /**
     * Sub-folder on that disk for these archives, kept separate from the
     * main "backups" folder so cleanup here never touches the main set.
     */
    private const FOLDER = 'maintenances';

    /**
     * Filename prefix for the archives, used both when writing and when
     * deciding which files this command is allowed to prune.
     */
    private const PREFIX = 'snipe-it-maintenances-';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        @set_time_limit((int) config('backup.time_limit', 600));

        $source = base_path('storage/private_uploads/maintenances');

        if (! is_dir($source)) {
            $this->warn("Maintenance uploads folder not found, nothing to back up: {$source}");

            return self::SUCCESS;
        }

        $keep = max(1, (int) $this->option('keep'));

        $tempDir = storage_path('app/backup-temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $filename = self::PREFIX.date('Y-m-d-H-i-s').'.zip';
        $tempZip = $tempDir.DIRECTORY_SEPARATOR.$filename;

        $this->info('Zipping maintenance uploads...');
        $count = $this->zipDirectory($source, base_path(), $tempZip);
        $this->info("Created zip with {$count} file(s), ".$this->humanSize((int) filesize($tempZip)).'.');

        $stream = fopen($tempZip, 'r');
        if ($stream === false) {
            throw new RuntimeException("Could not read temporary archive: {$tempZip}");
        }

        Storage::disk(self::DISK)->writeStream(self::FOLDER.'/'.$filename, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        @unlink($tempZip);
        $this->info('Copied to disk "'.self::DISK.'" at '.self::FOLDER.'/'.$filename.'.');

        $this->pruneOldBackups($keep);

        return self::SUCCESS;
    }

    /**
     * Zip every file under $source into $zipPath, storing each entry relative
     * to $base so the archive unzips straight back into the project root.
     *
     * @return int The number of files added.
     */
    private function zipDirectory(string $source, string $base, string $zipPath): int
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Could not create zip at {$zipPath}");
        }

        $base = rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $count = 0;

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($items as $item) {
            $path = $item->getPathname();
            $local = str_replace('\\', '/', substr($path, strlen($base)));

            if ($item->isDir()) {
                $zip->addEmptyDir($local);

                continue;
            }

            $zip->addFile($path, $local);
            $count++;
        }

        $zip->close();

        return $count;
    }

    /**
     * Keep only the newest $keep archives in the maintenance folder; delete
     * the rest. Only files matching this command's own prefix are considered,
     * so nothing else on the disk can be removed.
     */
    private function pruneOldBackups(int $keep): void
    {
        $disk = Storage::disk(self::DISK);

        $archives = collect($disk->files(self::FOLDER))
            ->filter(fn (string $path): bool => str_starts_with(basename($path), self::PREFIX) && str_ends_with($path, '.zip'))
            ->sortDesc()
            ->values();

        foreach ($archives->slice($keep) as $path) {
            $disk->delete($path);
            $this->line("Deleted old maintenance backup: {$path}");
        }

        $this->info('Kept '.min($archives->count(), $keep).' maintenance backup(s).');
    }

    /**
     * Format a byte count as a short human-readable size.
     */
    private function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $index = 0;
        $size = (float) $bytes;

        while ($size >= 1024 && $index < count($units) - 1) {
            $size /= 1024;
            $index++;
        }

        return round($size, 2).' '.$units[$index];
    }
}

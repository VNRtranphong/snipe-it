<?php

namespace App\Services\MaintenanceForms;

use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Backs up and restores only the maintenance uploads folder
 * (storage/private_uploads/maintenances: service reports, incident images),
 * kept separate from Snipe-IT's main backup so the weekly main backup can
 * exclude this (largest, slow-changing) folder and stay small.
 *
 * Archives are written to the same disk the main backup uses, under their own
 * "maintenances" folder, so cleanup here is counted independently and can
 * never touch the main "backups" set. Both the console commands and the
 * admin UI go through this one class so the restore (overwrite) logic — with
 * its path checks — lives in a single place.
 */
class MaintenanceBackupService
{
    /** The disk the main backup already writes to (local or s3, per .env). */
    public const DISK = 'backup';

    /** Sub-folder on that disk, kept apart from the main "backups" folder. */
    public const FOLDER = 'maintenances';

    /** Filename prefix; also the gate for which files may be pruned/restored. */
    public const PREFIX = 'snipe-it-maintenances-';

    /** Entries outside this archive-relative prefix are never restored. */
    private const RESTORE_PREFIX = 'storage/private_uploads/maintenances/';

    /**
     * Absolute path of the folder that gets backed up.
     */
    public function sourcePath(): string
    {
        return base_path('storage/private_uploads/maintenances');
    }

    /**
     * Zip the maintenance folder, store it on the backup disk, prune to the
     * newest $keep archives, and return a small summary. Returns null when
     * there is nothing to back up.
     *
     * @return array{path:string,files:int,bytes:int}|null
     */
    public function backup(int $keep = 8): ?array
    {
        $source = $this->sourcePath();

        if (! is_dir($source)) {
            return null;
        }

        $keep = max(1, $keep);
        $filename = self::PREFIX.date('Y-m-d-H-i-s').'.zip';
        $tempZip = $this->tempDir().DIRECTORY_SEPARATOR.$filename;

        $files = $this->zipDirectory($source, $tempZip);
        $bytes = (int) filesize($tempZip);

        $stream = fopen($tempZip, 'r');
        if ($stream === false) {
            throw new RuntimeException("Could not read temporary archive: {$tempZip}");
        }

        Storage::disk(self::DISK)->writeStream(self::FOLDER.'/'.$filename, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        @unlink($tempZip);

        $this->prune($keep);

        return ['path' => self::FOLDER.'/'.$filename, 'files' => $files, 'bytes' => $bytes];
    }

    /**
     * The archives currently stored, newest first.
     *
     * @return array<int,array{name:string,path:string,bytes:int,modified:int}>
     */
    public function listBackups(): array
    {
        $disk = Storage::disk(self::DISK);

        return collect($disk->files(self::FOLDER))
            ->filter(fn (string $path): bool => $this->isValidName(basename($path)))
            ->map(fn (string $path): array => [
                'name' => basename($path),
                'path' => $path,
                'bytes' => (int) $disk->size($path),
                'modified' => (int) $disk->lastModified($path),
            ])
            ->sortByDesc('name')
            ->values()
            ->all();
    }

    /**
     * Newest archive filename, or null when there are none.
     */
    public function latest(): ?string
    {
        return $this->listBackups()[0]['name'] ?? null;
    }

    /**
     * True when $name is a real archive this service manages.
     */
    public function exists(string $name): bool
    {
        return $this->isValidName($name)
            && Storage::disk(self::DISK)->exists(self::FOLDER.'/'.$name);
    }

    /**
     * A read stream for downloading an archive.
     *
     * @return resource
     */
    public function readStream(string $name)
    {
        $this->assertValidName($name);

        return Storage::disk(self::DISK)->readStream(self::FOLDER.'/'.$name);
    }

    /**
     * Size in bytes of a stored archive.
     */
    public function size(string $name): int
    {
        $this->assertValidName($name);

        return (int) Storage::disk(self::DISK)->size(self::FOLDER.'/'.$name);
    }

    /**
     * Restore an archive back into storage/private_uploads/maintenances.
     * Only entries under that folder are written; any other entry (or any
     * path trying to escape it) is skipped, so a tampered archive can never
     * write elsewhere on disk.
     *
     * @return array{restored:int,skipped:int}
     */
    public function restore(string $name): array
    {
        $this->assertValidName($name);

        $disk = Storage::disk(self::DISK);

        if (! $disk->exists(self::FOLDER.'/'.$name)) {
            throw new RuntimeException("Backup not found: {$name}");
        }

        $tempZip = $this->tempDir().DIRECTORY_SEPARATOR.'restore-'.$name;

        // Stage the archive locally first so this works whether the backup
        // disk is local or s3.
        $in = $disk->readStream(self::FOLDER.'/'.$name);
        $out = fopen($tempZip, 'w');
        if ($in === false || $out === false) {
            throw new RuntimeException("Could not stage archive for restore: {$name}");
        }
        stream_copy_to_stream($in, $out);
        if (is_resource($in)) {
            fclose($in);
        }
        if (is_resource($out)) {
            fclose($out);
        }

        $base = $this->basePath();
        $restored = 0;
        $skipped = 0;

        $zip = new ZipArchive();
        if ($zip->open($tempZip) !== true) {
            @unlink($tempZip);
            throw new RuntimeException("Could not open archive: {$name}");
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if ($entry === false) {
                continue;
            }

            $relative = self::restoreTargetFor($entry);

            if ($relative === null) {
                $skipped++;

                continue;
            }

            $target = $base.$relative;
            $dir = dirname($target);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }

            $contents = $zip->getFromIndex($i);
            if ($contents === false) {
                $skipped++;

                continue;
            }

            file_put_contents($target, $contents);
            $restored++;
        }

        $zip->close();
        @unlink($tempZip);

        return ['restored' => $restored, 'skipped' => $skipped];
    }

    /**
     * For a zip entry name, the project-relative path it may be restored to,
     * or null if the entry must be skipped: a directory, anything outside the
     * maintenance folder, or any path trying to escape it. Pure and static so
     * the safety rule can be unit-tested on its own.
     */
    public static function restoreTargetFor(string $entry): ?string
    {
        $normalized = str_replace('\\', '/', $entry);

        if (str_ends_with($normalized, '/')
            || ! str_starts_with($normalized, self::RESTORE_PREFIX)
            || str_contains($normalized, '../')) {
            return null;
        }

        return $normalized;
    }

    /**
     * Archive names are prefixed, end in .zip, and carry no path separators.
     */
    public function isValidName(string $name): bool
    {
        return $name === basename($name)
            && str_starts_with($name, self::PREFIX)
            && str_ends_with($name, '.zip');
    }

    /**
     * Human-readable byte size.
     */
    public static function humanSize(int $bytes): string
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

    /**
     * Delete archives beyond the newest $keep.
     */
    private function prune(int $keep): void
    {
        $disk = Storage::disk(self::DISK);

        foreach (collect($this->listBackups())->slice($keep) as $item) {
            $disk->delete($item['path']);
        }
    }

    /**
     * Zip a directory tree into $zipPath, each entry stored relative to the
     * project root so it can be unzipped straight back into place. Returns
     * the number of files added.
     */
    private function zipDirectory(string $source, string $zipPath): int
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Could not create zip at {$zipPath}");
        }

        $base = $this->basePath();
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
     * The project root with a trailing separator; archive entries are stored
     * relative to it.
     */
    private function basePath(): string
    {
        return rtrim(base_path(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
    }

    /**
     * Ensure the temporary working directory exists and return it.
     */
    private function tempDir(): string
    {
        $dir = storage_path('app/backup-temp');

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * @throws RuntimeException when the name is not a managed archive name.
     */
    private function assertValidName(string $name): void
    {
        if (! $this->isValidName($name)) {
            throw new RuntimeException("Invalid backup name: {$name}");
        }
    }
}

<?php

namespace App\Services\MaintenanceForms;

use App\Models\Asset;
use App\Models\CustomField;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * "Nạp file certificate": read the expiry date of server certificates
 * (PEM / DER / chain / zip of them) with PHP's own OpenSSL and write it into
 * the asset custom field "Hạn certificate".
 *
 *  - Only the device (leaf) certificates count: CA certificates of a chain
 *    (CA:TRUE, e.g. ".Dolby-MFGCA-JP2K-5", ".Cinea.Root-CA.0") are ignored.
 *  - The server serial is read from the certificate CN, e.g.
 *      "MD FM SM SPB.B09678.SR1000.SERVERS.PRODUCTS.CA.GDC-TECH.COM" (GDC)
 *      "SPB MD FM SM.Dolby-IMS3000_CID1002_SMPTE-386268"            (Dolby)
 *    and matched with the asset Serial (exact, case-insensitive).
 *  - Several certificates of one server: the earliest expiry is kept.
 *  - Nothing is sent to any outside website.
 */
class CertificateImportService
{
    public const MAX_FILES = 300;

    public const MAX_BYTES = 200000;

    private const EXTENSIONS = ['pem', 'crt', 'cer', 'der', 'cert'];

    /**
     * The custom field to write ("Hạn certificate").
     *
     * @return array{id: int, name: string, column: string}|null
     */
    public static function field(): ?array
    {
        foreach (CustomField::all() as $field) {
            if (! CertificateReportService::isCertificateField((string) $field->name) || $field->field_encrypted) {
                continue;
            }
            $col = $field->db_column_name();
            if ($col && Schema::hasColumn('assets', $col)) {
                return ['id' => (int) $field->id, 'name' => (string) $field->name, 'column' => $col];
            }
        }

        return null;
    }

    /**
     * Uploaded files (name => bytes); zip archives are opened.
     *
     * @param  array<int, \Illuminate\Http\UploadedFile>  $uploads
     * @return array<string, string>
     */
    public static function readUploads(array $uploads): array
    {
        $files = [];
        foreach ($uploads as $up) {
            $name = (string) $up->getClientOriginalName();
            // One broken upload (unreadable zip, missing php-zip, odd file) must
            // never break the whole batch: it becomes an empty entry = a problem row.
            try {
                $ext = Str::lower(pathinfo($name, PATHINFO_EXTENSION));
                if ($ext === 'zip') {
                    if (! class_exists(\ZipArchive::class)) {
                        $files[$name] = '';

                        continue;
                    }
                    $zip = new ZipArchive;
                    if ($zip->open((string) $up->getRealPath()) !== true) {
                        $files[$name] = '';

                        continue;
                    }
                    for ($i = 0; $i < $zip->numFiles && count($files) < self::MAX_FILES; $i++) {
                        $entry = (string) $zip->getNameIndex($i);
                        $stat = $zip->statIndex($i);
                        if (str_ends_with($entry, '/') || ! in_array(Str::lower(pathinfo($entry, PATHINFO_EXTENSION)), self::EXTENSIONS, true)
                            || ($stat['size'] ?? 0) > self::MAX_BYTES) {
                            continue;
                        }
                        $files[$name.' › '.basename($entry)] = (string) $zip->getFromIndex($i);
                    }
                    $zip->close();

                    continue;
                }
                if ($up->getSize() > self::MAX_BYTES) {
                    $files[$name] = '';

                    continue;
                }
                $files[$name] = (string) file_get_contents((string) $up->getRealPath());
            } catch (\Throwable $e) {
                $files[$name] = '';
                Log::warning('Certificate import: không đọc được file '.$name.': '.$e->getMessage());
            }
            if (count($files) >= self::MAX_FILES) {
                break;
            }
        }

        return $files;
    }

    /**
     * The original .zip uploads, whole and unchanged (name => bytes), so they can
     * be stored on the asset as-is. Non-zip uploads are ignored here.
     *
     * @param  array<int, \Illuminate\Http\UploadedFile>  $uploads
     * @return array<string, string>
     */
    public static function readArchives(array $uploads): array
    {
        $zips = [];
        foreach ($uploads as $up) {
            $name = (string) $up->getClientOriginalName();
            if (Str::lower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
                continue;
            }
            try {
                $bytes = (string) file_get_contents((string) $up->getRealPath());
            } catch (\Throwable $e) {
                continue;
            }
            if ($bytes !== '') {
                $zips[$name] = $bytes;
            }
        }

        return $zips;
    }

    /**
     * Device certificates found in one file (PEM with one or more blocks, or DER).
     *
     * @return list<array{cn: string, serials: list<string>, model: string, not_before: ?Carbon, not_after: Carbon, issuer: string}>
     */
    public static function parse(string $bytes): array
    {
        $pems = [];
        if (str_contains($bytes, '-----BEGIN CERTIFICATE-----')) {
            preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $bytes, $m);
            $pems = $m[0];
        } elseif ($bytes !== '') {
            // DER (binary)
            $pems[] = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($bytes), 64, "\n")."-----END CERTIFICATE-----\n";
        }

        $out = [];
        foreach ($pems as $pem) {
            $info = @openssl_x509_parse($pem);
            if (! is_array($info) || empty($info['validTo_time_t'])) {
                continue;
            }
            $basic = (string) ($info['extensions']['basicConstraints'] ?? '');
            if (stripos($basic, 'CA:TRUE') !== false) {
                continue; // intermediate / root of a chain
            }
            $cn = self::dnValue($info['subject']['CN'] ?? '');
            $out[] = [
                'cn' => $cn,
                // Thumbprints of the certificate itself (same for PEM / DER / chain files).
                'sha256' => self::colons((string) openssl_x509_fingerprint($pem, 'sha256')),
                'sha1' => self::colons((string) openssl_x509_fingerprint($pem, 'sha1')),
                'serials' => self::serialCandidates($cn),
                'model' => self::modelOf($cn),
                'not_before' => ! empty($info['validFrom_time_t']) ? Carbon::createFromTimestampUTC((int) $info['validFrom_time_t']) : null,
                'not_after' => Carbon::createFromTimestampUTC((int) $info['validTo_time_t']),
                'issuer' => self::dnValue($info['issuer']['CN'] ?? ''),
            ];
        }

        return $out;
    }

    /** "ab12cd…" => "AB:12:CD:…" */
    public static function colons(string $hex): string
    {
        return $hex === '' ? '' : implode(':', str_split(strtoupper($hex), 2));
    }

    private static function dnValue(mixed $v): string
    {
        return is_array($v) ? (string) reset($v) : (string) $v;
    }

    /**
     * Possible serial numbers in a CN, most likely first.
     *  GDC:   "MD FM SM SPB.B09678.SR1000.SERVERS…"        => B09678, SR1000
     *  Dolby: "SPB MD FM SM.Dolby-IMS3000_CID1002_SMPTE-386268" => 386268, …
     *
     * @return list<string>
     */
    public static function serialCandidates(string $cn): array
    {
        $out = [];
        $parts = explode('.', $cn);
        // Dolby style: serial = digits at the end of the second part
        if (isset($parts[1]) && preg_match('/[-_](\d{4,})$/', $parts[1], $m)) {
            $out[] = $m[1];
            if (preg_match('/^[A-Za-z]+-([A-Za-z0-9]+)_/', $parts[1], $mm)) {
                $out[] = $mm[1].'-'.$m[1]; // "IMS3000-386268"
            }
        }
        // GDC style: second part is the serial itself
        if (isset($parts[1]) && preg_match('/^[A-Za-z0-9]{4,}$/', $parts[1])) {
            $out[] = $parts[1];
        }
        // Any other token with a digit (last resort)
        foreach (preg_split('/[\s._-]+/', $cn) ?: [] as $tok) {
            if (strlen($tok) >= 4 && preg_match('/\d/', $tok)) {
                $out[] = $tok;
            }
        }

        return array_values(array_unique(array_map('strtoupper', $out)));
    }

    public static function modelOf(string $cn): string
    {
        $parts = explode('.', $cn);
        if (isset($parts[1]) && preg_match('/^[A-Za-z]+-([A-Za-z0-9]+)_/', $parts[1], $m)) {
            return $m[1]; // Dolby-IMS3000_… => IMS3000
        }
        if (preg_match('/\bICMP\b/i', $cn)) {
            return 'ICMP'; // Barco: "SM PR.Barco-ICMP.9731518983"
        }
        if (preg_match('/\bIMB[_-]/i', $cn)) {
            return 'IMB'; // Doremi/Dolby IMB: "…IMB-261682…" / "…IMB_MPEG-261682…"
        }

        return isset($parts[2]) && preg_match('/^[A-Z]{1,4}\d{3,5}[A-Z]?$/i', $parts[2]) ? strtoupper($parts[2]) : '';
    }

    /**
     * Parse the files and match them with assets.
     *
     * @param  array<string, string>  $files  name => bytes
     * @return array{field: array<string, mixed>|null, entries: list<array<string, mixed>>, problems: list<array{file: string, reason: string}>}
     */
    /**
     * @param  array<string, string>  $files    name => bytes of certificate files
     * @param  array<string, string>  $archives name => bytes of the original .zip uploads
     */
    public function preview(array $files, array $archives = []): array
    {
        $field = self::field();
        $problems = [];
        $certs = [];
        foreach ($files as $name => $bytes) {
            if ($bytes === '') {
                $problems[] = ['file' => $name, 'reason' => 'Không đọc được file: rỗng, quá lớn (> '.number_format(self::MAX_BYTES / 1000).' KB), hoặc file .zip không mở được (máy chủ có thể thiếu extension php-zip).'];

                continue;
            }
            $found = self::parse($bytes);
            if (! $found) {
                $problems[] = ['file' => $name, 'reason' => 'Không có certificate thiết bị nào (chỉ có CA, hoặc không phải file certificate).'];

                continue;
            }
            foreach ($found as $c) {
                $certs[] = $c + ['file' => $name, 'file_hash' => hash('sha256', $bytes)];
            }
        }

        // Match candidates with asset serials in one query.
        $candidates = [];
        foreach ($certs as $c) {
            foreach ($c['serials'] as $s) {
                $candidates[$s] = true;
            }
        }
        $assetsBySerial = [];
        if ($candidates) {
            $cols = ['id', 'name', 'asset_tag', 'serial', 'model_id', 'status_id'];
            if ($field) {
                $cols[] = $field['column'];
            }
            // AssetModel -> CustomFieldset is the "custom_fieldset" relation; its
            // "fields" tell us whether the asset's model carries the cert field.
            // If that eager load ever fails, fall back to a plain query so the
            // whole import never dies — "has field" is then assumed true.
            foreach (array_chunk(array_keys($candidates), 500) as $chunk) {
                try {
                    $assets = Asset::query()
                        ->with(['model:id,name,fieldset_id', 'model.custom_fieldset.fields:id', 'status:id,name'])
                        ->whereIn(DB::raw('UPPER(TRIM(serial))'), $chunk)->get($cols);
                } catch (\Throwable $e) {
                    Log::warning('Certificate import: không nạp được fieldset ('.$e->getMessage().'), bỏ qua kiểm tra trường.');
                    $assets = Asset::query()->with(['status:id,name'])
                        ->whereIn(DB::raw('UPPER(TRIM(serial))'), $chunk)->get($cols);
                }
                foreach ($assets as $a) {
                    $assetsBySerial[strtoupper(trim((string) $a->serial))][] = $a;
                }
            }
        }

        $entries = [];
        foreach ($certs as $c) {
            $match = null;
            $serial = '';
            foreach ($c['serials'] as $s) {
                if (! empty($assetsBySerial[$s])) {
                    $match = $assetsBySerial[$s];
                    $serial = $s;
                    break;
                }
            }
            if ($match === null) {
                $problems[] = ['file' => $c['file'], 'reason' => 'Không tìm thấy server có serial '.implode(' / ', array_slice($c['serials'], 0, 2)).' ('.$c['cn'].').'];

                continue;
            }
            if (count($match) > 1) {
                $problems[] = ['file' => $c['file'], 'reason' => 'Serial '.$serial.' trùng '.count($match).' tài sản: '.implode(', ', array_map(fn ($a) => $a->asset_tag, $match)).'.'];

                continue;
            }
            $asset = $match[0];
            $key = (int) $asset->id;
            $date = $c['not_after']->copy()->setTimezone(config('app.timezone') ?: 'UTC');
            $fileRef = ['name' => $c['file'], 'hash' => $c['file_hash'], 'sha256' => $c['sha256'], 'sha1' => $c['sha1'], 'cn' => $c['cn'], 'expires' => $date->format('Y-m-d')];
            // If this certificate came out of a .zip, remember that archive so it
            // can be attached whole to the same server.
            $zipRef = null;
            if ($archives && str_contains((string) $c['file'], ' › ')) {
                $zipName = trim(explode(' › ', (string) $c['file'], 2)[0]);
                if (isset($archives[$zipName])) {
                    $zipRef = ['name' => $zipName, 'hash' => hash('sha256', $archives[$zipName])];
                }
            }
            if (isset($entries[$key])) {
                if (! in_array($c['file_hash'], array_column($entries[$key]['files'], 'hash'), true)) {
                    $entries[$key]['files'][] = $fileRef;
                }
                if ($zipRef && ! in_array($zipRef['hash'], array_column($entries[$key]['zips'], 'hash'), true)) {
                    $entries[$key]['zips'][] = $zipRef;
                }
                if ($date->lt($entries[$key]['expires'])) {
                    $entries[$key]['expires'] = $date;
                    $entries[$key]['cn'] = $c['cn'];
                    $entries[$key]['sha256'] = $c['sha256'];
                }

                continue;
            }
            $current = $field ? trim((string) $asset->{$field['column']}) : '';
            // Default to "present" unless the fieldset was loaded and clearly lacks it.
            $hasField = (bool) $field;
            $model = $asset->model;
            if ($field && $model && $model->relationLoaded('custom_fieldset')) {
                $fieldset = $model->custom_fieldset;
                $hasField = $fieldset ? $fieldset->fields->contains('id', $field['id']) : false;
            }
            $entries[$key] = [
                'asset_id' => $key,
                'asset_tag' => (string) $asset->asset_tag,
                'name' => (string) $asset->name,
                'serial' => (string) $asset->serial,
                'model' => (string) ($asset->model?->name ?? ''),
                'cert_model' => $c['model'],
                'cn' => $c['cn'],
                'sha256' => $c['sha256'],
                'files' => [$fileRef],
                'zips' => $zipRef ? [$zipRef] : [],
                'expires' => $date,
                'current' => $current,
                'has_field' => (bool) $hasField,
            ];
        }

        foreach ($entries as &$e) {
            $new = $e['expires']->format('Y-m-d');
            $cur = CertificateReportService::parseDate($e['current']);
            $e['new'] = $new;
            $e['state'] = ! $e['has_field'] ? 'no_field' : ($e['current'] === '' ? 'new' : ($cur && $cur->format('Y-m-d') === $new ? 'same' : 'changed'));
        }
        unset($e);
        $entries = array_values($entries);
        usort($entries, fn ($a, $b) => $a['expires']->getTimestamp() <=> $b['expires']->getTimestamp());

        return ['field' => $field, 'entries' => $entries, 'problems' => $problems];
    }

    /**
     * Write the dates (asset id => Y-m-d) into the custom field. Saved like
     * an edit, so the change shows in the asset history.
     *
     * @param  array<int, string>  $dates
     * @return array{updated: int, failed: list<string>}
     */
    public function apply(array $dates): array
    {
        $field = self::field();
        if (! $field) {
            throw new RuntimeException('Không tìm thấy custom field "Hạn certificate".');
        }
        $updated = 0;
        $failed = [];
        $assetsById = Asset::whereIn('id', array_map('intval', array_keys($dates)))->get()->keyBy('id');
        foreach ($dates as $id => $date) {
            $asset = $assetsById->get((int) $id);
            if (! $asset || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            $asset->{$field['column']} = $date;
            try {
                if ($asset->save()) {
                    $updated++;
                } else {
                    $failed[] = $asset->asset_tag.': '.implode(' ', $asset->getErrors()->all());
                }
            } catch (\Throwable $e) {
                Log::warning('Certificate import: '.$asset->asset_tag.' '.$e->getMessage());
                $failed[] = $asset->asset_tag.': '.$e->getMessage();
            }
        }

        return ['updated' => $updated, 'failed' => $failed];
    }

    /**
     * Attach the original certificate files to the asset (tab Files), with the
     * thumbprints in the note. A file already attached (same bytes) is skipped.
     *
     * @param  list<array{name: string, hash: string, sha256: string, sha1: string, cn: string, expires: string}>  $files
     * @param  callable(string): ?string  $bytesOf  file hash => bytes
     */
    public function attach(Asset $asset, array $files, callable $bytesOf, string $storagePath, string $label = 'cert'): int
    {
        $attached = 0;
        foreach ($files as $f) {
            $already = DB::table('action_logs')
                ->where('item_type', Asset::class)->where('item_id', $asset->id)
                ->where('action_type', 'uploaded')->whereNull('deleted_at')
                ->where('note', 'like', '%'.$f['hash'].'%')->exists();
            if ($already) {
                continue;
            }
            $bytes = $bytesOf($f['hash']);
            if ($bytes === null || $bytes === '') {
                continue;
            }
            // Keep the original file name (case, underscores…) so the download is
            // recognisable; only prefix "asset-{id}-" to avoid clashes between
            // servers that share one storage folder, and swap characters that are
            // unsafe in a path. Bytes are stored unchanged.
            $base = (string) preg_replace('/^.*› /u', '', $f['name']);       // drop "archive.zip › " of a zip entry
            $base = basename(str_replace('\\', '/', $base));
            $base = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $base);
            $base = ltrim($base, '.');
            if ($base === '') {
                $base = 'certificate.pem';
            }
            $fileName = 'asset-'.$asset->id.'-'.$base;
            if (\Illuminate\Support\Facades\Storage::exists($storagePath.$fileName)) {
                $suffix = '-'.substr($f['hash'], 0, 6);
                $dot = strrpos($fileName, '.');
                $fileName = $dot !== false ? substr($fileName, 0, $dot).$suffix.substr($fileName, $dot) : $fileName.$suffix;
            }
            \Illuminate\Support\Facades\Storage::put($storagePath.$fileName, $bytes);
            $asset->logUpload($fileName, $label === 'zip' ? self::attachZipNote($f) : self::attachNote($f));
            $attached++;
        }

        return $attached;
    }

    /** Note stored with the attached file: what it is + thumbprints + file hash (to find it again). */
    public static function attachNote(array $f): string
    {
        return 'Certificate KDM: '.$f['cn']
            ."\nHết hạn: ".Carbon::parse($f['expires'])->format('d/m/Y')
            ."\nThumbprint SHA-256: ".$f['sha256']
            ."\nThumbprint SHA-1: ".$f['sha1']
            ."\nFile SHA-256: ".$f['hash'];
    }

    /** Note for an original .zip archive attached whole to the asset. */
    public static function attachZipNote(array $f): string
    {
        return 'Certificate KDM (file .zip gốc): '.$f['name']
            ."\nFile SHA-256: ".$f['hash'];
    }

    /**
     * "Kiểm tra cert": compare files with the certificates attached to the servers.
     *
     * @param  array<string, string>  $files
     * @return list<array<string, mixed>>
     */
    public function verify(array $files): array
    {
        $out = [];
        foreach ($files as $name => $bytes) {
            $certs = $bytes === '' ? [] : self::parse($bytes);
            if (! $certs) {
                $out[] = ['file' => $name, 'state' => 'invalid', 'message' => 'Không đọc được certificate thiết bị trong file này.'];

                continue;
            }
            foreach ($certs as $c) {
                $row = ['file' => $name, 'cn' => $c['cn'], 'sha256' => $c['sha256'], 'expires' => $c['not_after'], 'asset' => null, 'attached' => null];
                $asset = null;
                foreach ($c['serials'] as $s) {
                    $found = Asset::query()->where(DB::raw('UPPER(TRIM(serial))'), $s)->get(['id', 'name', 'asset_tag', 'serial']);
                    if ($found->count() === 1) {
                        $asset = $found->first();
                        break;
                    }
                }
                $logs = DB::table('action_logs')->where('item_type', Asset::class)->where('action_type', 'uploaded')
                    ->whereNull('deleted_at')->where('note', 'like', '%'.$c['sha256'].'%')
                    ->orderByDesc('id')->get(['id', 'item_id', 'filename', 'created_at', 'note']);
                $sameFile = $logs->first(fn ($l) => str_contains((string) $l->note, hash('sha256', $bytes)));
                $hit = $sameFile ?? $logs->first();
                if ($hit) {
                    $owner = Asset::withTrashed()->find($hit->item_id, ['id', 'name', 'asset_tag', 'serial']);
                    $row['asset'] = $owner;
                    $row['attached'] = $hit;
                    $row['state'] = $asset && $owner && $owner->id !== $asset->id ? 'other' : 'match';
                    $row['message'] = $row['state'] === 'other'
                        ? 'Cert này đang lưu ở tài sản khác ('.$owner->asset_tag.') với serial '.$owner->serial.'.'
                        : ($sameFile ? 'Khớp: đúng certificate và đúng từng byte với file đã lưu.' : 'Khớp certificate (thumbprint giống) – file khác định dạng (PEM / DER / chain) nhưng cùng 1 cert.');
                } elseif ($asset) {
                    $row['asset'] = $asset;
                    $hasOther = DB::table('action_logs')->where('item_type', Asset::class)->where('item_id', $asset->id)
                        ->where('action_type', 'uploaded')->whereNull('deleted_at')->where('note', 'like', 'Certificate KDM:%')->exists();
                    $row['state'] = $hasOther ? 'different' : 'none';
                    $row['message'] = $hasOther
                        ? 'KHÔNG khớp: server '.$asset->asset_tag.' đang lưu một certificate khác (thumbprint khác).'
                        : 'Server '.$asset->asset_tag.' chưa có certificate nào được lưu.';
                } else {
                    $row['state'] = 'unknown';
                    $row['message'] = 'Không tìm thấy server có serial '.implode(' / ', array_slice($c['serials'], 0, 2)).' và chưa có file nào lưu cert này.';
                }
                $out[] = $row;
            }
        }

        return $out;
    }
}

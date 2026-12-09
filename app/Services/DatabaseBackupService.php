<?php

namespace App\Services;

use App\Enums\BackupType;
use App\Enums\RestoreFileMode;
use FilesystemIterator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use SQLite3;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class DatabaseBackupService
{
    private const LOCK_KEY = 'database-backup-spatie-operation';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->destination()
            ->backups()
            ->map(fn (Backup $backup): array => $this->meta($backup))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function create(?Authenticatable $user = null, BackupType $type = BackupType::Database): array
    {
        $result = Cache::lock(self::LOCK_KEY, 600)->block(
            10,
            fn (): array => $this->performCreate($user, $type)
        );

        if ($result === null) {
            throw new RuntimeException('Sedang ada proses backup/restore lain. Silakan coba lagi.');
        }

        return $result;
    }

    public function find(string $filename): Backup
    {
        $this->assertValidFilename($filename);

        $backup = $this->destination()
            ->backups()
            ->first(fn (Backup $item): bool => basename($item->path()) === $filename);

        if (! $backup) {
            throw new RuntimeException('Backup tidak ditemukan.');
        }

        return $backup;
    }

    public function download(string $filename): StreamedResponse
    {
        $backup = $this->find($filename);

        return Storage::disk($this->diskName())->download(
            $backup->path(),
            basename($backup->path()),
            ['Content-Type' => 'application/zip']
        );
    }

    public function delete(string $filename): void
    {
        $this->find($filename)->delete();
    }

    /**
     * @return array{backup: string, safety: string, driver: string, file_restore: ?array{files: int, safety: ?string, mode: string}}
     */
    public function restore(
        string $filename,
        ?Authenticatable $user = null,
        bool $restoreFiles = false,
        RestoreFileMode $fileMode = RestoreFileMode::Merge
    ): array {
        $result = Cache::lock(self::LOCK_KEY, 600)->block(
            10,
            function () use ($filename, $user, $restoreFiles, $fileMode): array {
                $backup = $this->find($filename);
                $absolutePath = Storage::disk($this->diskName())->path($backup->path());
                $dump = $this->dumpFromZipPath($absolutePath);

                $result = $this->performRestore($dump, $user, $filename);
                $result['file_restore'] = $restoreFiles
                    ? $this->restorePublicFiles($absolutePath, $fileMode)
                    : null;

                return $result;
            }
        );

        if ($result === null) {
            throw new RuntimeException('Sedang ada proses backup/restore lain. Silakan coba lagi.');
        }

        return $result;
    }

    /**
     * @return array{backup: string, safety: string, driver: string, saved: bool, history_warning: ?string, file_restore: ?array{files: int, safety: ?string, mode: string}}
     */
    public function restoreUploaded(
        UploadedFile $file,
        ?Authenticatable $user = null,
        bool $keepInHistory = false,
        bool $restoreFiles = false,
        RestoreFileMode $fileMode = RestoreFileMode::Merge
    ): array {
        $result = Cache::lock(self::LOCK_KEY, 600)->block(
            10,
            function () use ($file, $user, $keepInHistory, $restoreFiles, $fileMode): array {
                $path = $file->getRealPath();

                if ($path === false) {
                    throw new RuntimeException('Berkas unggahan tidak dapat dibaca.');
                }

                $dump = $this->dumpFromZipPath($path);
                $this->assertDriverMatchesCurrentConnection($dump['driver']);

                $result = $this->performRestore($dump, $user, $file->getClientOriginalName());
                $result['saved'] = false;
                $result['history_warning'] = null;
                $result['file_restore'] = $restoreFiles
                    ? $this->restorePublicFiles($path, $fileMode)
                    : null;

                if ($keepInHistory) {
                    try {
                        $type = $this->detectTypeFromZip($path);
                        $filename = $this->storeUploadedArchive($file, $type);

                        $result['backup'] = $filename;
                        $result['saved'] = true;

                        Log::info('Arsip restore unggahan disimpan ke riwayat', [
                            'backup' => $filename,
                            'type' => $type->value,
                            'created_by' => $user?->getAuthIdentifier(),
                        ]);
                    } catch (Throwable $exception) {
                        report($exception);

                        $result['history_warning'] = 'Database berhasil dipulihkan, tetapi berkas gagal disimpan ke riwayat backup.';
                    }
                }

                return $result;
            }
        );

        if ($result === null) {
            throw new RuntimeException('Sedang ada proses backup/restore lain. Silakan coba lagi.');
        }

        return $result;
    }

    /**
     * @param  array{sql: string, driver: string}  $dump
     * @return array{backup: string, safety: string, driver: string}
     */
    private function performRestore(array $dump, ?Authenticatable $user, string $label): array
    {
        // Safety backup TANPA lock bertingkat.
        $safety = $this->performCreate($user, BackupType::Database);

        $connection = (string) config('database.default');
        $settings = config("database.connections.{$connection}") ?? [];

        if ($dump['driver'] === 'sqlite') {
            $this->restoreSqlite($connection, $settings, $dump['sql']);
        } elseif (in_array($dump['driver'], ['mysql', 'mariadb'], true)) {
            $this->restoreMysql($settings, $dump['sql']);
        } else {
            throw new RuntimeException(
                'Driver '.$dump['driver'].' belum didukung untuk restore otomatis.'
            );
        }

        Log::info('Database restore selesai via Spatie', [
            'backup' => $label,
            'driver' => $dump['driver'],
            'safety_backup' => $safety['filename'],
            'restored_by' => $user?->getAuthIdentifier(),
        ]);

        return [
            'backup' => $label,
            'safety' => $safety['filename'],
            'driver' => $dump['driver'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function performCreate(?Authenticatable $user, BackupType $type): array
    {
        $before = $this->filenames();

        $arguments = [
            '--only-to-disk' => $this->diskName(),
            '--disable-notifications' => true,
        ];

        if ($type === BackupType::Database) {
            $arguments['--only-db'] = true;
        } else {
            if ($type === BackupType::PublicFiles) {
                $arguments['--config'] = 'backup_public';
            }

            $arguments['--filename-suffix'] = $type->filenameSuffix();
            $arguments['--timeout'] = 600;
        }

        $status = Artisan::call('backup:run', $arguments);

        if ($status !== 0) {
            throw new RuntimeException(trim(Artisan::output()) ?: 'backup:run gagal.');
        }

        $created = array_values(array_diff($this->filenames(), $before));
        $filename = $created[0] ?? $this->destination()->newestBackup()?->path();

        if (! $filename) {
            throw new RuntimeException('Backup selesai tetapi berkas tidak ditemukan.');
        }

        $backup = $this->find(basename($filename));

        Log::info('Backup dibuat via Spatie', [
            'backup' => basename($filename),
            'type' => $type->value,
            'created_by' => $user?->getAuthIdentifier(),
        ]);

        return $this->meta($backup);
    }

    /**
     * @return array<int, string>
     */
    private function filenames(): array
    {
        return $this->destination()
            ->backups()
            ->map(fn (Backup $backup): string => basename($backup->path()))
            ->values()
            ->all();
    }

    /**
     * @return array{sql: string, driver: string}
     */
    private function dumpFromZipPath(string $absolutePath): array
    {
        $zip = new ZipArchive;
        $status = $zip->open($absolutePath);

        if ($status !== true) {
            throw new RuntimeException('Gagal membuka arsip backup. Kode: '.$status);
        }

        $password = config('backup.backup.password');
        if ($password) {
            $zip->setPassword((string) $password);
        }

        $entry = null;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if ($name === false) {
                continue;
            }

            $base = strtolower(basename(str_replace('\\', '/', $name)));

            if (str_ends_with($base, '.sql')) {
                $entry = $name;

                break;
            }
        }

        if ($entry === null) {
            $zip->close();

            throw new RuntimeException('Tidak ada dump .sql di dalam arsip backup.');
        }

        $stat = $zip->statName($entry);
        $maxBytes = 128 * 1024 * 1024;

        if (is_array($stat) && ($stat['size'] ?? 0) > $maxBytes) {
            $zip->close();

            throw new RuntimeException('Dump .sql di dalam arsip terlalu besar untuk dipulihkan.');
        }

        $sql = $zip->getFromName($entry);
        $zip->close();

        if (! is_string($sql) || $sql === '') {
            throw new RuntimeException('Dump .sql kosong atau tidak dapat dibaca.');
        }

        $base = strtolower(basename(str_replace('\\', '/', $entry)));

        $driver = match (true) {
            str_starts_with($base, 'sqlite-') => 'sqlite',
            str_starts_with($base, 'mysql-') => 'mysql',
            str_starts_with($base, 'pgsql-') => 'pgsql',
            default => (string) config('database.default'),
        };

        return ['sql' => $sql, 'driver' => $driver];
    }

    private function assertDriverMatchesCurrentConnection(string $driver): void
    {
        $connection = (string) config('database.default');
        $current = (string) (config("database.connections.{$connection}.driver") ?? $connection);

        $compatible = match (true) {
            $current === 'sqlite' => $driver === 'sqlite',
            in_array($current, ['mysql', 'mariadb'], true) => in_array($driver, ['mysql', 'mariadb'], true),
            default => $driver === $current,
        };

        if (! $compatible) {
            throw new RuntimeException(
                "Dump backup berjenis {$driver} tidak cocok dengan koneksi aktif ({$current})."
            );
        }
    }

    private function detectTypeFromZip(string $absolutePath): BackupType
    {
        $zip = new ZipArchive;
        $status = $zip->open($absolutePath);

        if ($status !== true) {
            throw new RuntimeException('Gagal membuka arsip backup. Kode: '.$status);
        }

        $type = null;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if ($name === false) {
                continue;
            }

            $normalized = str_replace('\\', '/', $name);

            if (str_starts_with($normalized, 'db-dumps/') || str_ends_with(strtolower($normalized), '.sql')) {
                continue;
            }

            if ($this->isPublicAssetPath($normalized)) {
                $type ??= BackupType::PublicFiles;

                continue;
            }

            $type = BackupType::Full;

            break;
        }

        $zip->close();

        return $type ?? BackupType::Database;
    }

    private function isPublicAssetPath(string $path): bool
    {
        return str_starts_with($path, 'public/img/')
            || str_starts_with($path, 'storage/app/public/')
            || str_contains($path, '/public/img/')
            || str_contains($path, '/storage/app/public/');
    }

    /**
     * Memulihkan file publik dari arsip backup.
     *
     * @return array{files: int, safety: ?string, mode: string}
     */
    private function restorePublicFiles(string $absolutePath, RestoreFileMode $mode): array
    {
        $roots = $this->publicFileRoots();

        $zip = new ZipArchive;
        $status = $zip->open($absolutePath);

        if ($status !== true) {
            throw new RuntimeException('Gagal membuka arsip backup. Kode: '.$status);
        }

        $password = config('backup.backup.password');
        if ($password) {
            $zip->setPassword((string) $password);
        }

        $entries = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if ($name === false) {
                continue;
            }

            $normalized = ltrim(str_replace('\\', '/', $name), '/');

            if ($normalized === '' || str_ends_with($normalized, '/')) {
                continue;
            }

            $target = $this->matchPublicRoot($normalized, $roots);

            if ($target === null) {
                continue;
            }

            $entries[] = ['index' => $index, 'target' => $target, 'name' => $normalized];
        }

        if ($entries === []) {
            $zip->close();

            return ['files' => 0, 'safety' => null, 'mode' => $mode->value];
        }

        $safety = $this->backupPublicFiles($roots);

        if ($mode === RestoreFileMode::Overwrite) {
            $this->clearPublicFiles($roots);
        }

        $restored = 0;

        foreach ($entries as $entry) {
            $content = $zip->getFromIndex($entry['index']);

            if ($content === false) {
                $zip->close();

                throw new RuntimeException('Gagal membaca berkas '.$entry['name'].' dari arsip backup.');
            }

            File::ensureDirectoryExists(dirname($entry['target']));

            if (File::put($entry['target'], $content) === false) {
                $zip->close();

                throw new RuntimeException('Gagal menulis berkas '.$entry['name'].' saat restore.');
            }

            $restored++;
        }

        $zip->close();

        Log::info('File publik berhasil dipulihkan', [
            'files' => $restored,
            'mode' => $mode->value,
            'safety' => $safety,
        ]);

        return ['files' => $restored, 'safety' => $safety, 'mode' => $mode->value];
    }

    /**
     * @param  array<string, string>  $roots
     */
    private function matchPublicRoot(string $normalized, array $roots): ?string
    {
        if (str_contains('/'.$normalized, '/../')) {
            return null;
        }

        foreach ($roots as $prefix => $root) {
            $prefix = trim(str_replace('\\', '/', (string) $prefix), '/');

            if ($prefix === '') {
                continue;
            }

            if ($normalized !== $prefix && ! str_starts_with($normalized, $prefix.'/')) {
                continue;
            }

            $relative = ltrim(substr($normalized, strlen($prefix)), '/');

            if ($relative === '') {
                return null;
            }

            return rtrim((string) $root, '/\\').DIRECTORY_SEPARATOR
                .str_replace('/', DIRECTORY_SEPARATOR, $relative);
        }

        return null;
    }

    /**
     * @param  array<string, string>  $roots
     */
    private function backupPublicFiles(array $roots): ?string
    {
        $files = [];

        foreach ($roots as $prefix => $root) {
            if (! is_dir($root)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $relative = str_replace(
                    '\\',
                    '/',
                    substr($file->getPathname(), strlen($root) + 1)
                );

                $files[$prefix.'/'.$relative] = $file->getPathname();
            }
        }

        if ($files === []) {
            return null;
        }

        $folder = '_safety';
        $base = 'public-files-'.now()->format('Y-m-d-H-i-s');
        $filename = $base.'.zip';
        $counter = 2;

        while (Storage::disk($this->diskName())->exists($folder.'/'.$filename)) {
            $filename = "{$base}-{$counter}.zip";
            $counter++;
        }

        $absolute = Storage::disk($this->diskName())->path($folder.'/'.$filename);
        File::ensureDirectoryExists(dirname($absolute));

        $zip = new ZipArchive;

        if ($zip->open($absolute, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat safety backup file publik.');
        }

        foreach ($files as $archivePath => $path) {
            $zip->addFile($path, $archivePath);
        }

        if (! $zip->close()) {
            throw new RuntimeException('Gagal menyimpan safety backup file publik.');
        }

        return $folder.'/'.$filename;
    }

    /**
     * @param  array<string, string>  $roots
     */
    private function clearPublicFiles(array $roots): void
    {
        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $gitignore = is_file($root.'/.gitignore')
                ? file_get_contents($root.'/.gitignore')
                : null;

            File::cleanDirectory($root);

            if (is_string($gitignore)) {
                file_put_contents($root.'/.gitignore', $gitignore);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function publicFileRoots(): array
    {
        $roots = config('backup.public_files.roots');

        if (! is_array($roots) || $roots === []) {
            return [
                'public/img' => public_path('img'),
                'storage/app/public' => storage_path('app/public'),
            ];
        }

        /** @var array<string, string> $roots */
        return $roots;
    }

    private function storeUploadedArchive(UploadedFile $file, BackupType $type): string
    {
        $folder = (string) config('backup.backup.name', config('app.name'));
        $base = now()->format('Y-m-d-H-i-s').'-upload';
        $suffix = $type->filenameSuffix() !== null ? '-'.$type->filenameSuffix() : '';
        $filename = $base.$suffix.'.zip';
        $counter = 2;

        while (Storage::disk($this->diskName())->exists($folder.'/'.$filename)) {
            $filename = "{$base}-{$counter}{$suffix}.zip";
            $counter++;
        }

        $stored = Storage::disk($this->diskName())->putFileAs($folder, $file, $filename);

        if ($stored === false) {
            throw new RuntimeException('Gagal menyimpan arsip unggahan ke riwayat backup.');
        }

        return $filename;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function restoreSqlite(string $connection, array $settings, string $sql): void
    {
        $database = (string) ($settings['database'] ?? '');

        if ($database === '' || ! is_file($database)) {
            throw new RuntimeException('File database SQLite tujuan tidak ditemukan.');
        }

        $temporary = $database.'.restore-'.bin2hex(random_bytes(4));

        $sqlite = new SQLite3($temporary);
        $sqlite->busyTimeout(5000);
        $sqlite->exec('PRAGMA foreign_keys = OFF;');

        if (! $sqlite->exec($sql)) {
            $error = $sqlite->lastErrorMsg();
            $sqlite->close();
            @unlink($temporary);

            throw new RuntimeException('Gagal memulihkan SQLite: '.$error);
        }

        $sqlite->close();
        clearstatcache();

        if (! is_file($temporary) || filesize($temporary) === 0) {
            throw new RuntimeException('Hasil restore SQLite kosong.');
        }

        DB::purge($connection);

        @unlink($database.'-wal');
        @unlink($database.'-shm');

        if (! @unlink($database) || ! @rename($temporary, $database)) {
            @unlink($temporary);
            DB::purge($connection);

            throw new RuntimeException(
                'Gagal menimpa file database. Pastikan tidak ada proses lain yang mengunci database.'
            );
        }

        DB::purge($connection);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function restoreMysql(array $settings, string $sql): void
    {
        $binaryPath = rtrim((string) ($settings['dump']['dump_binary_path'] ?? ''), '/\\');
        $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $client = $binaryPath !== ''
            ? $binaryPath.DIRECTORY_SEPARATOR.'mysql'.$suffix
            : 'mysql'.$suffix;

        $result = Process::timeout((int) ($settings['dump']['timeout'] ?? 600))
            ->env(['MYSQL_PWD' => (string) ($settings['password'] ?? '')])
            ->input($sql)
            ->run([
                $client,
                '--host='.(string) ($settings['host'] ?? '127.0.0.1'),
                '--port='.(string) ($settings['port'] ?? 3306),
                '--user='.(string) ($settings['username'] ?? ''),
                (string) ($settings['database'] ?? ''),
            ]);

        if (! $result->successful()) {
            throw new RuntimeException('Restore MySQL gagal: '.$result->errorOutput());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(Backup $backup): array
    {
        $type = BackupType::fromFilename(basename($backup->path()));

        return [
            'filename' => basename($backup->path()),
            'path' => $backup->path(),
            'disk' => $this->diskName(),
            'connection' => (string) config('database.default'),
            'type' => $type->value,
            'type_label' => $type->label(),
            'size_bytes' => (int) $backup->sizeInBytes(),
            'created_at' => $backup->date()->toIso8601String(),
        ];
    }

    private function destination(): BackupDestination
    {
        $destination = BackupDestination::create(
            $this->diskName(),
            (string) config('backup.backup.name', config('app.name'))
        );

        if ($destination->connectionError() !== null) {
            throw new RuntimeException(
                'Disk backup tidak dapat diakses: '.$destination->connectionError()?->getMessage()
            );
        }

        return $destination;
    }

    private function diskName(): string
    {
        return (string) (config('backup.backup.destination.disks')[0] ?? 'backups');
    }

    private function assertValidFilename(string $filename): void
    {
        if (! preg_match('/^[A-Za-z0-9_.-]+$/', $filename) || str_contains($filename, '..')) {
            throw new RuntimeException('Nama backup tidak valid.');
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BackupType;
use App\Enums\RestoreFileMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RestoreBackupRequest;
use App\Http\Requests\Admin\StoreBackupRequest;
use App\Http\Requests\Admin\UploadRestoreBackupRequest;
use App\Services\DatabaseBackupService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BackupController extends Controller
{
    public function index(DatabaseBackupService $service): Response
    {
        return Inertia::render('Backups/Index', [
            'title' => 'Backup & Restore Database',
            'backups' => $service->all(),
            'types' => collect(BackupType::cases())
                ->map(fn (BackupType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'description' => $type->description(),
                ])
                ->values()
                ->all(),
            'settings' => [
                'connection' => (string) config('database.default'),
                'disk' => (string) (config('backup.backup.destination.disks')[0] ?? 'backups'),
                'keep_days' => 7,
            ],
        ]);
    }

    public function store(StoreBackupRequest $request, DatabaseBackupService $service): RedirectResponse
    {
        $type = $request->enum('type', BackupType::class) ?? BackupType::Database;

        try {
            $backup = $service->create($this->currentUser(), $type);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Backup Gagal',
                'description' => $exception->getMessage(),
            ]);
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Backup Berhasil',
            'description' => "Backup {$backup['type_label']} {$backup['filename']} telah dibuat (".number_format($backup['size_bytes'] / 1024, 1).' KB).',
        ]);
    }

    public function download(string $backup, DatabaseBackupService $service): StreamedResponse
    {
        try {
            return $service->download($backup);
        } catch (Throwable $exception) {
            abort(404, $exception->getMessage());
        }
    }

    public function restore(
        RestoreBackupRequest $request,
        string $backup,
        DatabaseBackupService $service
    ): RedirectResponse {
        try {
            $result = $service->restore(
                $backup,
                $this->currentUser(),
                $request->boolean('restore_files'),
                $request->enum('file_mode', RestoreFileMode::class) ?? RestoreFileMode::Merge,
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Restore Gagal',
                'description' => $exception->getMessage(),
            ]);
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Restore Berhasil',
            'description' => $this->restoreDescription($result),
        ]);
    }

    public function restoreUploaded(
        UploadRestoreBackupRequest $request,
        DatabaseBackupService $service
    ): RedirectResponse {
        try {
            $result = $service->restoreUploaded(
                $request->file('file'),
                $this->currentUser(),
                $request->boolean('keep_in_history'),
                $request->boolean('restore_files'),
                $request->enum('file_mode', RestoreFileMode::class) ?? RestoreFileMode::Merge,
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Restore Gagal',
                'description' => $exception->getMessage(),
            ]);
        }

        $description = $this->restoreDescription($result);

        if ($result['saved']) {
            $description .= ' Berkas unggahan disimpan ke riwayat backup.';
        } elseif (($result['history_warning'] ?? null) !== null) {
            $description .= ' '.$result['history_warning'];
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Restore Berhasil',
            'description' => $description,
        ]);
    }

    public function destroy(string $backup, DatabaseBackupService $service): RedirectResponse
    {
        try {
            $service->delete($backup);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Hapus Gagal',
                'description' => $exception->getMessage(),
            ]);
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Backup Dihapus',
            'description' => "Backup {$backup} telah dihapus.",
        ]);
    }

    private function currentUser(): ?Authenticatable
    {
        return auth()->user();
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function restoreDescription(array $result): string
    {
        $description = "Database dipulihkan dari {$result['backup']}. Safety backup: {$result['safety']}.";

        $fileRestore = $result['file_restore'] ?? null;

        if (! is_array($fileRestore)) {
            return $description;
        }

        if (($fileRestore['files'] ?? 0) < 1) {
            return $description.' Arsip tidak memuat file publik, file tidak diubah.';
        }

        $mode = ($fileRestore['mode'] ?? 'merge') === RestoreFileMode::Overwrite->value
            ? 'timpa'
            : 'gabung';

        $description .= " {$fileRestore['files']} file publik dipulihkan (mode {$mode}).";

        if (! empty($fileRestore['safety'])) {
            $description .= " Safety file: {$fileRestore['safety']}.";
        }

        return $description;
    }
}

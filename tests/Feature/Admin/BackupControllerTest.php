<?php

namespace Tests\Feature\Admin;

use App\Enums\BackupType;
use App\Enums\RestoreFileMode;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use SQLite3;
use Tests\TestCase;
use ZipArchive;

class BackupControllerTest extends TestCase
{
    use RefreshDatabase;

    private ?string $originalDefaultConnection = null;

    /**
     * @var array<int, string>
     */
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            File::deleteDirectory($directory);
        }

        $this->temporaryDirectories = [];

        parent::tearDown();
    }

    public function test_administrator_can_view_backup_page(): void
    {
        Storage::fake('backups');

        $this->actingAs(User::factory()->administrator()->create());

        $this->get(route('admin.backups.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Backups/Index')
                ->where('backups', [])
                ->has('types', 3)
                ->has('settings')
            );
    }

    #[DataProvider('backupEndpoints')]
    public function test_guru_cannot_access_backup_endpoints(string $method, string $routeName, array $parameters): void
    {
        $this->actingAs(User::factory()->guru()->create());

        $this->{$method}(route($routeName, $parameters))
            ->assertForbidden();
    }

    public function test_restore_requires_password_and_confirmation(): void
    {
        $this->actingAs(User::factory()->administrator()->create());

        $this->post(route('admin.backups.restore', ['backup' => 'dummy.zip']), [])
            ->assertSessionHasErrors(['current_password', 'confirmation']);
    }

    public function test_restore_rejects_incorrect_current_password(): void
    {
        $user = User::factory()->administrator()->create([
            'password' => Hash::make('rahasia123'),
        ]);

        $this->actingAs($user)
            ->post(route('admin.backups.restore', ['backup' => 'dummy.zip']), [
                'current_password' => 'salah',
                'confirmation' => 'RESTORE',
            ])
            ->assertSessionHasErrors('current_password');
    }

    #[DataProvider('invalidBackupTypes')]
    public function test_store_rejects_invalid_backup_type(array $payload): void
    {
        $this->actingAs(User::factory()->administrator()->create());

        $this->post(route('admin.backups.store'), $payload)
            ->assertSessionHasErrors('type');
    }

    public function test_store_accepts_public_files_backup_type(): void
    {
        $this->mock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('create')
                ->once()
                ->withArgs(fn ($user, BackupType $type): bool => $type === BackupType::PublicFiles)
                ->andReturn([
                    'filename' => '2026-12-09-10-00-00-public.zip',
                    'type_label' => 'Database + File Publik',
                    'size_bytes' => 2048,
                ]);
        });

        $this->actingAs(User::factory()->administrator()->create())
            ->post(route('admin.backups.store'), ['type' => 'public'])
            ->assertRedirect()
            ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success');
    }

    public function test_backup_type_is_detected_from_filename(): void
    {
        $this->assertSame(BackupType::Database, BackupType::fromFilename('2026-12-09-10-00-00.zip'));
        $this->assertSame(BackupType::PublicFiles, BackupType::fromFilename('2026-12-09-10-00-00-public.zip'));
        $this->assertSame(BackupType::Full, BackupType::fromFilename('2026-12-09-10-00-00-full.zip'));
        $this->assertSame(BackupType::Full, BackupType::fromFilename('2026-12-09-10-00-00-upload-full.zip'));
        $this->assertSame(BackupType::PublicFiles, BackupType::fromFilename('2026-12-09-10-00-00-upload-public.zip'));
    }

    public function test_upload_restore_requires_file_password_and_confirmation(): void
    {
        $this->actingAs(User::factory()->administrator()->create());

        $this->post(route('admin.backups.restore-upload'), [])
            ->assertSessionHasErrors(['file', 'current_password', 'confirmation']);
    }

    public function test_upload_restore_rejects_non_zip_file(): void
    {
        $user = $this->administratorWithPassword();

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => UploadedFile::fake()->create('backup.txt', 10, 'text/plain'),
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
            ])
            ->assertSessionHasErrors('file');
    }

    public function test_upload_restore_rejects_incorrect_current_password(): void
    {
        $user = $this->administratorWithPassword();

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => UploadedFile::fake()->create('backup.zip', 10, 'application/zip'),
                'current_password' => 'salah',
                'confirmation' => 'RESTORE',
            ])
            ->assertSessionHasErrors('current_password');
    }

    public function test_upload_restore_requires_exact_confirmation(): void
    {
        $user = $this->administratorWithPassword();

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => UploadedFile::fake()->create('backup.zip', 10, 'application/zip'),
                'current_password' => 'rahasia123',
                'confirmation' => 'restore',
            ])
            ->assertSessionHasErrors('confirmation');
    }

    public function test_upload_restore_rejects_archive_without_sql_dump(): void
    {
        $user = $this->administratorWithPassword();

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => $this->zipUpload(['readme.txt' => 'bukan backup']),
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
            ])
            ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
                && str_contains($toast['description'], 'dump .sql'));
    }

    public function test_upload_restore_rejects_dump_from_other_driver(): void
    {
        $user = $this->administratorWithPassword();

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => $this->zipUpload([
                    'db-dumps/mysql-mysql-2026-12-09-10-00-00.sql' => 'SELECT 1;',
                ]),
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
            ])
            ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
                && str_contains($toast['description'], 'tidak cocok'));
    }

    public function test_upload_restore_forwards_keep_in_history_flag(): void
    {
        $user = $this->administratorWithPassword();
        $file = UploadedFile::fake()->create('backup.zip', 10, 'application/zip');

        $this->mock(DatabaseBackupService::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('restoreUploaded')
                ->once()
                ->withArgs(fn (UploadedFile $uploaded, $actor, bool $keep): bool => $uploaded->getClientOriginalName() === 'backup.zip'
                    && $actor?->getAuthIdentifier() === $user->id
                    && $keep === true)
                ->andReturn([
                    'backup' => '2026-12-09-10-00-00-upload.zip',
                    'safety' => '2026-12-09-10-00-00.zip',
                    'driver' => 'sqlite',
                    'saved' => true,
                ]);
        });

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => $file,
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
                'keep_in_history' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success'
                && str_contains($toast['description'], 'riwayat backup'));
    }

    public function test_restore_uploaded_restores_sqlite_dump_and_saves_archive_to_history(): void
    {
        Storage::fake('backups');

        $databasePath = $this->prepareTemporarySqliteDatabase();
        $backupName = (string) config('backup.backup.name', 'Laravel');

        // Safety backup dibuat lewat Artisan; sediakan satu arsip agar performCreate tidak gagal.
        Storage::disk('backups')->put($backupName.'/2026-12-09-09-00-00.zip', 'safety');

        Artisan::shouldReceive('call')->once()->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('');

        try {
            $result = app(DatabaseBackupService::class)->restoreUploaded(
                $this->zipUpload([
                    'db-dumps/sqlite-sqlite-2026-12-09-10-00-00.sql' => <<<'SQL'
                        CREATE TABLE restored_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL);
                        INSERT INTO restored_items (name) VALUES ('dipulihkan');
                        SQL,
                ]),
                null,
                true,
            );
        } finally {
            $this->restoreDefaultConnection();
        }

        $this->assertTrue($result['saved']);
        $this->assertSame('sqlite', $result['driver']);

        $sqlite = new SQLite3($databasePath);
        $count = $sqlite->querySingle('SELECT COUNT(*) FROM restored_items');
        $sqlite->close();

        $this->assertSame(1, $count);

        $stored = collect(Storage::disk('backups')->allFiles($backupName))
            ->filter(fn (string $file): bool => str_ends_with($file, '-upload.zip'))
            ->values();

        $this->assertCount(1, $stored);
    }

    public function test_restore_uploaded_does_not_store_archive_when_not_requested(): void
    {
        Storage::fake('backups');

        $this->prepareTemporarySqliteDatabase();
        $backupName = (string) config('backup.backup.name', 'Laravel');

        Storage::disk('backups')->put($backupName.'/2026-12-09-09-00-00.zip', 'safety');

        Artisan::shouldReceive('call')->once()->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('');

        try {
            $result = app(DatabaseBackupService::class)->restoreUploaded(
                $this->zipUpload([
                    'db-dumps/sqlite-sqlite-2026-12-09-10-00-00.sql' => 'CREATE TABLE restored_items (id INTEGER PRIMARY KEY);',
                ]),
            );
        } finally {
            $this->restoreDefaultConnection();
        }

        $this->assertFalse($result['saved']);
        $this->assertCount(1, Storage::disk('backups')->allFiles($backupName));
    }

    public function test_restore_rejects_invalid_file_mode(): void
    {
        $user = $this->administratorWithPassword();

        $this->actingAs($user)
            ->post(route('admin.backups.restore', ['backup' => 'dummy.zip']), [
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
                'restore_files' => true,
                'file_mode' => 'hapus',
            ])
            ->assertSessionHasErrors('file_mode');
    }

    public function test_restore_forwards_file_restore_options(): void
    {
        $user = $this->administratorWithPassword();

        $this->mock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('restore')
                ->once()
                ->withArgs(fn (string $filename, $actor, bool $restoreFiles, RestoreFileMode $mode): bool => $filename === '2026-12-09-10-00-00-public.zip'
                    && $restoreFiles === true
                    && $mode === RestoreFileMode::Overwrite)
                ->andReturn([
                    'backup' => '2026-12-09-10-00-00-public.zip',
                    'safety' => '2026-12-09-10-05-00.zip',
                    'driver' => 'sqlite',
                    'file_restore' => ['files' => 3, 'safety' => '_safety/public-files.zip', 'mode' => 'overwrite'],
                ]);
        });

        $this->actingAs($user)
            ->post(route('admin.backups.restore', ['backup' => '2026-12-09-10-00-00-public.zip']), [
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
                'restore_files' => true,
                'file_mode' => 'overwrite',
            ])
            ->assertRedirect()
            ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success'
                && str_contains($toast['description'], '3 file publik')
                && str_contains($toast['description'], 'timpa'));
    }

    public function test_upload_restore_forwards_file_restore_options(): void
    {
        $user = $this->administratorWithPassword();
        $file = UploadedFile::fake()->create('backup.zip', 10, 'application/zip');

        $this->mock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('restoreUploaded')
                ->once()
                ->withArgs(fn (UploadedFile $uploaded, $actor, bool $keep, bool $restoreFiles, RestoreFileMode $mode): bool => $restoreFiles === true
                    && $mode === RestoreFileMode::Merge)
                ->andReturn([
                    'backup' => '2026-12-09-10-00-00-upload-public.zip',
                    'safety' => '2026-12-09-10-05-00.zip',
                    'driver' => 'sqlite',
                    'saved' => false,
                    'history_warning' => null,
                    'file_restore' => ['files' => 2, 'safety' => null, 'mode' => 'merge'],
                ]);
        });

        $this->actingAs($user)
            ->post(route('admin.backups.restore-upload'), [
                'file' => $file,
                'current_password' => 'rahasia123',
                'confirmation' => 'RESTORE',
                'restore_files' => true,
                'file_mode' => 'merge',
            ])
            ->assertRedirect()
            ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success'
                && str_contains($toast['description'], '2 file publik')
                && str_contains($toast['description'], 'gabung'));
    }

    public function test_restore_uploaded_merges_public_files_and_creates_file_safety_backup(): void
    {
        Storage::fake('backups');

        $this->prepareTemporarySqliteDatabase();
        [$imageRoot, $storageRoot] = $this->prepareTemporaryPublicRoots();

        File::put($imageRoot.'/logo-lama.png', 'logo lama');
        File::ensureDirectoryExists($storageRoot.'/questions');
        File::put($storageRoot.'/questions/lama.png', 'soal lama');

        $backupName = (string) config('backup.backup.name', 'Laravel');
        Storage::disk('backups')->put($backupName.'/2026-12-09-09-00-00.zip', 'safety');

        Artisan::shouldReceive('call')->once()->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('');

        try {
            $result = app(DatabaseBackupService::class)->restoreUploaded(
                $this->zipUpload([
                    'db-dumps/sqlite-sqlite-2026-12-09-10-00-00.sql' => 'CREATE TABLE restored_items (id INTEGER PRIMARY KEY);',
                    'public/img/logo-baru.png' => 'logo baru',
                    'storage/app/public/questions/baru.png' => 'soal baru',
                ]),
                null,
                false,
                true,
                RestoreFileMode::Merge,
            );
        } finally {
            $this->restoreDefaultConnection();
        }

        $this->assertSame(2, $result['file_restore']['files']);
        $this->assertSame('merge', $result['file_restore']['mode']);

        // Mode gabung mempertahankan berkas lama.
        $this->assertFileExists($imageRoot.'/logo-lama.png');
        $this->assertFileExists($storageRoot.'/questions/lama.png');
        $this->assertFileExists($imageRoot.'/logo-baru.png');
        $this->assertSame('soal baru', File::get($storageRoot.'/questions/baru.png'));

        $safety = $result['file_restore']['safety'];
        $this->assertNotNull($safety);
        $this->assertTrue(Storage::disk('backups')->exists($safety));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('backups')->path($safety)));
        $this->assertNotFalse($zip->locateName('public/img/logo-lama.png'));
        $this->assertNotFalse($zip->locateName('storage/app/public/questions/lama.png'));
        $zip->close();
    }

    public function test_restore_uploaded_overwrites_public_files_and_keeps_gitignore(): void
    {
        Storage::fake('backups');

        $this->prepareTemporarySqliteDatabase();
        [$imageRoot, $storageRoot] = $this->prepareTemporaryPublicRoots();

        File::put($imageRoot.'/logo-lama.png', 'logo lama');
        File::put($imageRoot.'/hapus.png', 'akan dihapus');
        File::put($storageRoot.'/.gitignore', "*\n!.gitignore\n");

        $backupName = (string) config('backup.backup.name', 'Laravel');
        Storage::disk('backups')->put($backupName.'/2026-12-09-09-00-00.zip', 'safety');

        Artisan::shouldReceive('call')->once()->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('');

        try {
            $result = app(DatabaseBackupService::class)->restoreUploaded(
                $this->zipUpload([
                    'db-dumps/sqlite-sqlite-2026-12-09-10-00-00.sql' => 'CREATE TABLE restored_items (id INTEGER PRIMARY KEY);',
                    'public/img/logo-baru.png' => 'logo baru',
                ]),
                null,
                false,
                true,
                RestoreFileMode::Overwrite,
            );
        } finally {
            $this->restoreDefaultConnection();
        }

        $this->assertSame(1, $result['file_restore']['files']);

        $this->assertFileDoesNotExist($imageRoot.'/logo-lama.png');
        $this->assertFileDoesNotExist($imageRoot.'/hapus.png');
        $this->assertFileExists($imageRoot.'/logo-baru.png');
        $this->assertSame("*\n!.gitignore\n", File::get($storageRoot.'/.gitignore'));
    }

    private function prepareTemporarySqliteDatabase(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'restore-db-');

        $this->originalDefaultConnection ??= (string) config('database.default');

        config([
            'database.default' => 'sqlite_restore_test',
            'database.connections.sqlite_restore_test' => [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        return $path;
    }

    private function restoreDefaultConnection(): void
    {
        if ($this->originalDefaultConnection === null) {
            return;
        }

        config(['database.default' => $this->originalDefaultConnection]);
        $this->originalDefaultConnection = null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function prepareTemporaryPublicRoots(): array
    {
        $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'backup-public-'.bin2hex(random_bytes(4));
        $imageRoot = $base.DIRECTORY_SEPARATOR.'img';
        $storageRoot = $base.DIRECTORY_SEPARATOR.'storage-public';

        File::ensureDirectoryExists($imageRoot);
        File::ensureDirectoryExists($storageRoot);

        $this->temporaryDirectories[] = $base;

        config([
            'backup.public_files.roots' => [
                'public/img' => $imageRoot,
                'storage/app/public' => $storageRoot,
            ],
        ]);

        return [$imageRoot, $storageRoot];
    }

    private function administratorWithPassword(string $password = 'rahasia123'): User
    {
        return User::factory()->administrator()->create([
            'password' => Hash::make($password),
        ]);
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zipUpload(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'backup-test-');

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return new UploadedFile($path, 'backup.zip', 'application/zip', null, true);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function invalidBackupTypes(): array
    {
        return [
            'missing' => [[]],
            'unknown' => [['type' => 'files-only']],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, string>}>
     */
    public static function backupEndpoints(): array
    {
        return [
            'index' => ['get', 'admin.backups.index', []],
            'store' => ['post', 'admin.backups.store', []],
            'download' => ['get', 'admin.backups.download', ['backup' => 'dummy.zip']],
            'restore' => ['post', 'admin.backups.restore', ['backup' => 'dummy.zip']],
            'restore-upload' => ['post', 'admin.backups.restore-upload', []],
            'destroy' => ['delete', 'admin.backups.destroy', ['backup' => 'dummy.zip']],
        ];
    }
}

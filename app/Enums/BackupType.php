<?php

namespace App\Enums;

enum BackupType: string
{
    case Database = 'database';
    case PublicFiles = 'public';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Database => 'Database Saja',
            self::PublicFiles => 'Database + File Publik',
            self::Full => 'Database + Semua File',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Database => 'Hanya dump database. Cepat dan ukurannya lebih kecil.',
            self::PublicFiles => 'Dump database plus gambar/audio unggahan (public/img dan storage publik).',
            self::Full => 'Dump database plus seluruh file aplikasi. Lebih lama dan ukurannya lebih besar.',
        };
    }

    public function filenameSuffix(): ?string
    {
        return match ($this) {
            self::Database => null,
            self::PublicFiles => 'public',
            self::Full => 'full',
        };
    }

    public static function fromFilename(string $filename): self
    {
        $filename = strtolower($filename);

        return match (true) {
            str_ends_with($filename, '-public.zip') => self::PublicFiles,
            str_ends_with($filename, '-full.zip') => self::Full,
            default => self::Database,
        };
    }
}

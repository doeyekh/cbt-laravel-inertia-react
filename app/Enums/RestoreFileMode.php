<?php

namespace App\Enums;

enum RestoreFileMode: string
{
    case Merge = 'merge';
    case Overwrite = 'overwrite';

    public function label(): string
    {
        return match ($this) {
            self::Merge => 'Gabung',
            self::Overwrite => 'Timpa',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Merge => 'Pertahankan file yang ada, lalu tambahkan file dari backup.',
            self::Overwrite => 'Hapus file publik saat ini, lalu samakan dengan isi backup.',
        };
    }
}

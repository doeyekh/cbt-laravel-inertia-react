export const formatBytes = (value) => {
    const bytes = Number(value ?? 0);

    if (!bytes) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);

    return `${(bytes / 1024 ** index).toFixed(index ? 1 : 0)} ${units[index]}`;
};

export const formatDate = (value) => {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString('id-ID');
};

const backupTypeIcons = {
    database: 'database',
    public: 'photo_library',
    full: 'folder_zip',
};

export const withBackupTypeIcons = (types = []) =>
    types.map((type) => ({
        ...type,
        icon: backupTypeIcons[type.value] ?? 'database',
    }));

export const restoreFileModes = [
    {
        value: 'merge',
        label: 'Gabung',
        description: 'Pertahankan file saat ini, lalu tambahkan file dari backup.',
        icon: 'merge',
    },
    {
        value: 'overwrite',
        label: 'Timpa',
        description: 'Hapus file publik saat ini, lalu samakan dengan isi backup.',
        icon: 'swap_horiz',
    },
];

import React, { useEffect, useRef, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import Input from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import DeleteConfirmation from '@/Components/UI/DeleteConfirmation';
import ToastContainer from '@/Components/Layout/ToastContainer';
import { useToast } from '@/Hooks/useToast';
import { route } from '@/Utils/route';

const formatBytes = (value) => {
    const bytes = Number(value ?? 0);

    if (!bytes) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);

    return `${(bytes / 1024 ** index).toFixed(index ? 1 : 0)} ${units[index]}`;
};

const formatDate = (value) => {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toLocaleString('id-ID');
};

const restoreFileModes = [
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

export default function BackupsIndex({ backups, settings, types }) {
    const { flash } = usePage().props;
    const { toasts, toast, dismiss } = useToast();
    const handledToast = useRef(null);

    const [createOpen, setCreateOpen] = useState(false);
    const [uploadOpen, setUploadOpen] = useState(false);
    const [restoring, setRestoring] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const [deletingProcess, setDeletingProcess] = useState(false);

    const createForm = useForm({
        type: 'database',
    });

    const restoreForm = useForm({
        current_password: '',
        confirmation: '',
        restore_files: false,
        file_mode: 'merge',
    });

    const uploadForm = useForm({
        file: null,
        current_password: '',
        confirmation: '',
        keep_in_history: false,
        restore_files: false,
        file_mode: 'merge',
    });

    useEffect(() => {
        if (!flash?.toast || handledToast.current === flash.toast) {
            return;
        }

        handledToast.current = flash.toast;
        toast(flash.toast);
    }, [flash, toast]);

    const handleOpenCreate = () => {
        createForm.reset();
        createForm.clearErrors();
        setCreateOpen(true);
    };

    const handleCloseCreate = () => {
        if (createForm.processing) {
            return;
        }

        setCreateOpen(false);
    };

    const handleCreate = (event) => {
        event.preventDefault();

        createForm.post(route('admin.backups.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const handleOpenRestore = (backup) => {
        restoreForm.reset();
        restoreForm.clearErrors();
        setRestoring(backup);
    };

    const handleCloseRestore = () => {
        if (restoreForm.processing) {
            return;
        }

        setRestoring(null);
    };

    const handleRestore = (event) => {
        event.preventDefault();

        if (!restoring) {
            return;
        }

        restoreForm.post(route('admin.backups.restore', restoring.filename), {
            preserveScroll: true,
            onSuccess: () => {
                setRestoring(null);
                restoreForm.reset();
            },
        });
    };

    const handleOpenUpload = () => {
        uploadForm.reset();
        uploadForm.clearErrors();
        setUploadOpen(true);
    };

    const handleCloseUpload = () => {
        if (uploadForm.processing) {
            return;
        }

        setUploadOpen(false);
    };

    const handleUpload = (event) => {
        event.preventDefault();

        uploadForm.post(route('admin.backups.restore-upload'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setUploadOpen(false);
                uploadForm.reset();
            },
        });
    };

    const handleConfirmDelete = () => {
        if (!deleting) {
            return;
        }

        setDeletingProcess(true);

        router.delete(route('admin.backups.destroy', deleting.filename), {
            preserveScroll: true,
            onSuccess: () => setDeleting(null),
            onFinish: () => setDeletingProcess(false),
        });
    };

    const rows = backups ?? [];
    const backupTypeOptions = (types ?? []).map((type) => ({
        ...type,
        icon: { full: 'folder_zip', public: 'photo_library' }[type.value] ?? 'database',
    }));

    return (
        <AppLayout>
            <div className="space-y-6">
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 text-xs font-label uppercase tracking-widest text-on-surface-variant font-semibold">
                            <span>Sistem Evaluasi Terpadu</span>
                            <span>/</span>
                            <span className="text-primary font-semibold">Pengaturan</span>
                        </div>
                        <h1 className="font-headline text-3xl font-bold text-on-surface tracking-tight">
                            Backup &amp; Restore Database
                        </h1>
                        <p className="text-sm text-on-surface-variant font-body">
                            Pilih backup database saja, database beserta file publik, atau seluruh file aplikasi. Restore dibungkus dengan perlindungan kata sandi.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" onClick={handleOpenUpload}>
                            <span className="material-symbols-outlined text-[18px]">upload_file</span>
                            Restore dari File
                        </Button>
                        <Button onClick={handleOpenCreate}>
                            <span className="material-symbols-outlined text-[18px]">backup</span>
                            Buat Backup
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <Card padding="p-6">
                        <p className="text-[11px] font-label uppercase tracking-wider text-on-surface-variant font-semibold">
                            Koneksi Aktif
                        </p>
                        <h3 className="font-headline text-2xl font-bold text-on-surface mt-1 uppercase">
                            {settings?.connection ?? '-'}
                        </h3>
                    </Card>
                    <Card padding="p-6">
                        <p className="text-[11px] font-label uppercase tracking-wider text-on-surface-variant font-semibold">
                            Disk Backup
                        </p>
                        <h3 className="font-headline text-2xl font-bold text-on-surface mt-1">
                            {settings?.disk ?? '-'}
                        </h3>
                    </Card>
                    <Card padding="p-6">
                        <p className="text-[11px] font-label uppercase tracking-wider text-on-surface-variant font-semibold">
                            Retensi
                        </p>
                        <h3 className="font-headline text-2xl font-bold text-on-surface mt-1">
                            {settings?.keep_days ?? 7} hari
                        </h3>
                    </Card>
                </div>

                <Card padding="p-0">
                    <div className="px-6 py-4 bg-surface-container-low/60">
                        <h3 className="font-headline font-semibold text-on-surface text-lg">
                            Riwayat Backup
                        </h3>
                        <p className="text-[11px] text-on-surface-variant font-body mt-0.5">
                            Restore mengganti seluruh database. Satu safety backup otomatis dibuat sebelum restore.
                        </p>
                    </div>

                    <div className="responsive-table overflow-x-auto">
                        <table className="w-full text-left font-body text-sm">
                            <thead className="bg-surface-container-low/40 text-[11px] font-label uppercase tracking-wider text-on-surface-variant">
                                <tr>
                                    <th className="px-6 py-3">Nama Berkas</th>
                                    <th className="px-6 py-3">Jenis</th>
                                    <th className="px-6 py-3">Dibuat</th>
                                    <th className="px-6 py-3">Ukuran</th>
                                    <th className="px-6 py-3">Koneksi</th>
                                    <th className="px-6 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-outline/20">
                                {rows.length === 0 && (
                                    <tr>
                                        <td colSpan="6" className="px-6 py-10 text-center text-on-surface-variant">
                                            Belum ada backup. Klik &ldquo;Buat Backup&rdquo; untuk memulai.
                                        </td>
                                    </tr>
                                )}

                                {rows.map((backup) => (
                                    <tr key={backup.filename} className="hover:bg-surface-container-low/40">
                                        <td
                                            data-label="Nama Berkas"
                                            className="px-6 py-3 font-mono text-[11px] break-all text-on-surface"
                                        >
                                            {backup.filename}
                                        </td>
                                        <td data-label="Jenis" className="px-6 py-3">
                                            <span
                                                className={`inline-flex items-center rounded-full px-2.5 py-1 text-[10px] font-label font-semibold uppercase tracking-wider ${
                                                    backup.type !== 'database'
                                                        ? 'bg-primary/10 text-primary'
                                                        : 'bg-surface-container text-on-surface-variant'
                                                }`}
                                            >
                                                {backup.type_label ?? 'Database'}
                                            </span>
                                        </td>
                                        <td
                                            data-label="Dibuat"
                                            className="px-6 py-3 text-on-surface-variant"
                                        >
                                            {formatDate(backup.created_at)}
                                        </td>
                                        <td
                                            data-label="Ukuran"
                                            className="px-6 py-3 text-on-surface-variant"
                                        >
                                            {formatBytes(backup.size_bytes)}
                                        </td>
                                        <td
                                            data-label="Koneksi"
                                            className="px-6 py-3 text-on-surface-variant uppercase"
                                        >
                                            {backup.connection}
                                        </td>
                                        <td data-label="Aksi" className="px-6 py-3">
                                            <div className="flex items-center justify-end gap-2">
                                                <a
                                                    href={route('admin.backups.download', backup.filename)}
                                                    className="inline-flex items-center gap-1 rounded-xl px-3 py-1.5 text-xs font-label bg-surface-container hover:bg-surface-container-high text-on-surface"
                                                >
                                                    <span className="material-symbols-outlined text-[16px]">download</span>
                                                    Unduh
                                                </a>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => handleOpenRestore(backup)}
                                                >
                                                    <span className="material-symbols-outlined text-[16px]">restore</span>
                                                    Restore
                                                </Button>
                                                <button
                                                    type="button"
                                                    onClick={() => setDeleting(backup)}
                                                    className="p-1.5 rounded-lg text-error hover:bg-error-container/20"
                                                    title="Hapus backup"
                                                >
                                                    <span className="material-symbols-outlined text-[18px]">delete</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>

            <Modal isOpen={createOpen} onClose={handleCloseCreate} maxWidth="max-w-lg">
                <form onSubmit={handleCreate} className="space-y-4">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-full bg-primary/10 flex items-center justify-center">
                            <span className="material-symbols-outlined text-primary text-[20px]">backup</span>
                        </div>
                        <div>
                            <h3 className="font-headline font-semibold text-on-surface text-lg">
                                Buat Backup
                            </h3>
                            <p className="text-[11px] text-on-surface-variant font-body">
                                Pilih data yang akan dicadangkan.
                            </p>
                        </div>
                    </div>

                    <div className="space-y-3">
                        {backupTypeOptions.map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                onClick={() => createForm.setData('type', option.value)}
                                disabled={createForm.processing}
                                className={`w-full text-left rounded-2xl border p-4 transition ${
                                    createForm.data.type === option.value
                                        ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                        : 'border-outline/40 hover:bg-surface-container-low'
                                }`}
                            >
                                <div className="flex items-start gap-3">
                                    <div className="w-9 h-9 rounded-xl bg-surface-container flex items-center justify-center shrink-0">
                                        <span className="material-symbols-outlined text-[20px] text-primary">
                                            {option.icon}
                                        </span>
                                    </div>
                                    <div className="flex-1">
                                        <p className="font-label font-semibold text-on-surface text-sm">
                                            {option.label}
                                        </p>
                                        <p className="text-[11px] text-on-surface-variant font-body mt-1 leading-relaxed">
                                            {option.description}
                                        </p>
                                    </div>
                                    {createForm.data.type === option.value && (
                                        <span className="material-symbols-outlined text-primary text-[20px]">
                                            check_circle
                                        </span>
                                    )}
                                </div>
                            </button>
                        ))}
                    </div>

                    {createForm.errors.type && (
                        <p className="text-[11px] font-label text-error">
                            {createForm.errors.type}
                        </p>
                    )}

                    <div className="flex items-center gap-3 justify-end pt-2">
                        <Button variant="secondary" onClick={handleCloseCreate} disabled={createForm.processing}>
                            Batal
                        </Button>
                        <Button type="submit" loading={createForm.processing}>
                            Mulai Backup
                        </Button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={uploadOpen} onClose={handleCloseUpload} maxWidth="max-w-md">
                <form onSubmit={handleUpload} className="space-y-4">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-full bg-error-container/20 flex items-center justify-center">
                            <span className="material-symbols-outlined text-error text-[20px]">upload_file</span>
                        </div>
                        <div>
                            <h3 className="font-headline font-semibold text-on-surface text-lg">
                                Restore dari File
                            </h3>
                            <p className="text-[11px] text-on-surface-variant font-body">
                                Gunakan ZIP backup yang pernah diunduh.
                            </p>
                        </div>
                    </div>

                    <p className="text-sm text-on-surface-variant font-body leading-relaxed">
                        Seluruh data saat ini akan diganti oleh isi berkas. Pastikan tidak ada ujian yang sedang berlangsung. Secara bawaan hanya database yang dipulihkan; centang opsi file publik bila arsip memuatnya. Anda mungkin akan keluar dari sesi setelah restore.
                    </p>

                    <div>
                        <label
                            htmlFor="backup_file"
                            className="block text-[11px] font-label font-semibold text-on-surface-variant mb-1.5 uppercase tracking-wider"
                        >
                            Berkas Backup (.zip)
                        </label>
                        <input
                            id="backup_file"
                            type="file"
                            accept=".zip,application/zip"
                            onChange={(event) => uploadForm.setData('file', event.target.files?.[0] ?? null)}
                            disabled={uploadForm.processing}
                            className="w-full bg-surface-container-low text-on-surface font-body text-sm px-3 py-2 rounded-xl focus:outline-none focus:bg-surface-container-high focus:ring-2 focus:ring-primary/20 transition-colors disabled:opacity-50 disabled:cursor-not-allowed file:mr-3 file:rounded-lg file:border-0 file:bg-primary/10 file:px-3 file:py-1.5 file:text-xs file:font-label file:text-primary"
                        />
                        <p className="mt-1 text-[10px] font-body text-on-surface-variant">
                            Maksimal 512 MB. Berkas harus berisi dump database (.sql).
                        </p>
                        {uploadForm.data.file && (
                            <p className="mt-1 text-[10px] font-mono text-on-surface break-all">
                                {uploadForm.data.file.name} ({formatBytes(uploadForm.data.file.size)})
                            </p>
                        )}
                        {uploadForm.errors.file && (
                            <p className="mt-1 text-[10px] font-label text-error">
                                {uploadForm.errors.file}
                            </p>
                        )}
                    </div>

                    <label className="flex items-start gap-2 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            checked={uploadForm.data.keep_in_history}
                            onChange={(event) => uploadForm.setData('keep_in_history', event.target.checked)}
                            disabled={uploadForm.processing}
                            className="mt-0.5 h-4 w-4 rounded border-outline text-primary focus:ring-primary/30"
                        />
                        <span className="text-[11px] font-body text-on-surface-variant leading-relaxed">
                            Simpan berkas ini ke riwayat backup setelah restore berhasil.
                        </span>
                    </label>

                    <div className="space-y-2">
                        <label className="flex items-start gap-2 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                checked={uploadForm.data.restore_files}
                                onChange={(event) => uploadForm.setData('restore_files', event.target.checked)}
                                disabled={uploadForm.processing}
                                className="mt-0.5 h-4 w-4 rounded border-outline text-primary focus:ring-primary/30"
                            />
                            <span className="text-[11px] font-body text-on-surface-variant leading-relaxed">
                                Pulihkan file publik juga (<span className="font-mono">public/img</span> dan{' '}
                                <span className="font-mono">storage publik</span>). Safety backup file dibuat otomatis.
                            </span>
                        </label>

                        {uploadForm.data.restore_files && (
                            <div className="grid grid-cols-2 gap-2">
                                {restoreFileModes.map((mode) => (
                                    <button
                                        key={mode.value}
                                        type="button"
                                        onClick={() => uploadForm.setData('file_mode', mode.value)}
                                        disabled={uploadForm.processing}
                                        className={`text-left rounded-xl border p-3 transition ${
                                            uploadForm.data.file_mode === mode.value
                                                ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                                : 'border-outline/40 hover:bg-surface-container-low'
                                        }`}
                                    >
                                        <div className="flex items-center gap-2">
                                            <span className="material-symbols-outlined text-[18px] text-primary">
                                                {mode.icon}
                                            </span>
                                            <span className="font-label font-semibold text-on-surface text-xs">
                                                {mode.label}
                                            </span>
                                        </div>
                                        <p className="text-[10px] text-on-surface-variant font-body mt-1 leading-relaxed">
                                            {mode.description}
                                        </p>
                                    </button>
                                ))}
                            </div>
                        )}

                        {uploadForm.errors.file_mode && (
                            <p className="text-[10px] font-label text-error">
                                {uploadForm.errors.file_mode}
                            </p>
                        )}
                    </div>

                    <Input
                        id="upload_current_password"
                        label="Kata Sandi Saat Ini"
                        type="password"
                        autoComplete="current-password"
                        value={uploadForm.data.current_password}
                        onChange={(event) => uploadForm.setData('current_password', event.target.value)}
                        error={uploadForm.errors.current_password}
                        disabled={uploadForm.processing}
                    />

                    <Input
                        id="upload_confirmation"
                        label="Ketik RESTORE untuk Konfirmasi"
                        value={uploadForm.data.confirmation}
                        onChange={(event) => uploadForm.setData('confirmation', event.target.value)}
                        error={uploadForm.errors.confirmation}
                        disabled={uploadForm.processing}
                        placeholder="RESTORE"
                    />

                    <div className="flex items-center gap-3 justify-end pt-2">
                        <Button variant="secondary" onClick={handleCloseUpload} disabled={uploadForm.processing}>
                            Batal
                        </Button>
                        <Button type="submit" variant="danger" loading={uploadForm.processing}>
                            Ya, Pulihkan
                        </Button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={restoring !== null} onClose={handleCloseRestore} maxWidth="max-w-md">
                <form onSubmit={handleRestore} className="space-y-4">
                    <div className="flex items-center gap-3">
                        <div className="w-9 h-9 rounded-full bg-error-container/20 flex items-center justify-center">
                            <span className="material-symbols-outlined text-error text-[20px]">warning</span>
                        </div>
                        <h3 className="font-headline font-semibold text-on-surface text-lg">
                            Pulihkan Database
                        </h3>
                    </div>

                    <p className="text-sm text-on-surface-variant font-body leading-relaxed">
                        Seluruh data saat ini akan diganti dari backup{' '}
                        <span className="font-mono text-[11px] text-on-surface">{restoring?.filename}</span>.
                        Pastikan tidak ada ujian yang sedang berlangsung. Anda mungkin akan keluar dari sesi setelah restore.
                    </p>

                    {restoring && restoring.type !== 'database' && (
                        <div className="space-y-2">
                            <label className="flex items-start gap-2 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    checked={restoreForm.data.restore_files}
                                    onChange={(event) => restoreForm.setData('restore_files', event.target.checked)}
                                    disabled={restoreForm.processing}
                                    className="mt-0.5 h-4 w-4 rounded border-outline text-primary focus:ring-primary/30"
                                />
                                <span className="text-[11px] font-body text-on-surface-variant leading-relaxed">
                                    Pulihkan file publik dari backup ini juga (<span className="font-mono">public/img</span>{' '}
                                    dan <span className="font-mono">storage publik</span>). Safety backup file dibuat otomatis.
                                </span>
                            </label>

                            {restoreForm.data.restore_files && (
                                <div className="grid grid-cols-2 gap-2">
                                    {restoreFileModes.map((mode) => (
                                        <button
                                            key={mode.value}
                                            type="button"
                                            onClick={() => restoreForm.setData('file_mode', mode.value)}
                                            disabled={restoreForm.processing}
                                            className={`text-left rounded-xl border p-3 transition ${
                                                restoreForm.data.file_mode === mode.value
                                                    ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                                    : 'border-outline/40 hover:bg-surface-container-low'
                                            }`}
                                        >
                                            <div className="flex items-center gap-2">
                                                <span className="material-symbols-outlined text-[18px] text-primary">
                                                    {mode.icon}
                                                </span>
                                                <span className="font-label font-semibold text-on-surface text-xs">
                                                    {mode.label}
                                                </span>
                                            </div>
                                            <p className="text-[10px] text-on-surface-variant font-body mt-1 leading-relaxed">
                                                {mode.description}
                                            </p>
                                        </button>
                                    ))}
                                </div>
                            )}

                            {restoreForm.errors.file_mode && (
                                <p className="text-[10px] font-label text-error">
                                    {restoreForm.errors.file_mode}
                                </p>
                            )}
                        </div>
                    )}

                    <Input
                        id="current_password"
                        label="Kata Sandi Saat Ini"
                        type="password"
                        autoComplete="current-password"
                        value={restoreForm.data.current_password}
                        onChange={(event) => restoreForm.setData('current_password', event.target.value)}
                        error={restoreForm.errors.current_password}
                        disabled={restoreForm.processing}
                    />

                    <Input
                        id="confirmation"
                        label="Ketik RESTORE untuk Konfirmasi"
                        value={restoreForm.data.confirmation}
                        onChange={(event) => restoreForm.setData('confirmation', event.target.value)}
                        error={restoreForm.errors.confirmation}
                        disabled={restoreForm.processing}
                        placeholder="RESTORE"
                    />

                    <div className="flex items-center gap-3 justify-end pt-2">
                        <Button variant="secondary" onClick={handleCloseRestore} disabled={restoreForm.processing}>
                            Batal
                        </Button>
                        <Button type="submit" variant="danger" loading={restoreForm.processing}>
                            Ya, Pulihkan
                        </Button>
                    </div>
                </form>
            </Modal>

            <DeleteConfirmation
                isOpen={deleting !== null}
                itemName={deleting?.filename ?? 'backup ini'}
                onConfirm={handleConfirmDelete}
                onCancel={() => setDeleting(null)}
                loading={deletingProcess}
            />

            <ToastContainer toasts={toasts} dismiss={dismiss} />
        </AppLayout>
    );
}

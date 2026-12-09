import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/UI/Modal';
import Input from '@/Components/UI/Input';
import Button from '@/Components/UI/Button';
import { route } from '@/Utils/route';
import { formatBytes } from './backupUtils';
import RestoreFileOptions from './RestoreFileOptions';

export default function RestoreUploadModal({ isOpen, onClose }) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        file: null,
        current_password: '',
        confirmation: '',
        keep_in_history: false,
        restore_files: false,
        file_mode: 'merge',
    });

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        clearErrors();
        reset();
    }, [isOpen]);

    const handleFileChange = (event) => {
        setData('file', event.target.files?.[0] ?? null);

        if (errors.file) {
            clearErrors('file');
        }
    };

    const handleSubmit = (event) => {
        event.preventDefault();

        post(route('admin.backups.restore-upload'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                reset();
            },
        });
    };

    const handleClose = () => {
        if (!processing) {
            onClose();
        }
    };

    return (
        <Modal isOpen={isOpen} onClose={handleClose} maxWidth="max-w-md">
            <form onSubmit={handleSubmit} className="space-y-4">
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
                        onChange={handleFileChange}
                        disabled={processing}
                        className="w-full bg-surface-container-low text-on-surface font-body text-sm px-3 py-2 rounded-xl focus:outline-none focus:bg-surface-container-high focus:ring-2 focus:ring-primary/20 transition-colors disabled:opacity-50 disabled:cursor-not-allowed file:mr-3 file:rounded-lg file:border-0 file:bg-primary/10 file:px-3 file:py-1.5 file:text-xs file:font-label file:text-primary"
                    />
                    <p className="mt-1 text-[10px] font-body text-on-surface-variant">
                        Maksimal 512 MB. Berkas harus berisi dump database (.sql).
                    </p>
                    {data.file && (
                        <p className="mt-1 text-[10px] font-mono text-on-surface break-all">
                            {data.file.name} ({formatBytes(data.file.size)})
                        </p>
                    )}
                    {errors.file && (
                        <p className="mt-1 text-[10px] font-label text-error">{errors.file}</p>
                    )}
                </div>

                <label className="flex items-start gap-2 cursor-pointer select-none">
                    <input
                        type="checkbox"
                        checked={data.keep_in_history}
                        onChange={(event) => setData('keep_in_history', event.target.checked)}
                        disabled={processing}
                        className="mt-0.5 h-4 w-4 rounded border-outline text-primary focus:ring-primary/30"
                    />
                    <span className="text-[11px] font-body text-on-surface-variant leading-relaxed">
                        Simpan berkas ini ke riwayat backup setelah restore berhasil.
                    </span>
                </label>

                <RestoreFileOptions
                    checked={data.restore_files}
                    mode={data.file_mode}
                    error={errors.file_mode}
                    disabled={processing}
                    onCheckedChange={(checked) => setData('restore_files', checked)}
                    onModeChange={(mode) => setData('file_mode', mode)}
                />

                <Input
                    id="upload_current_password"
                    label="Kata Sandi Saat Ini"
                    type="password"
                    autoComplete="current-password"
                    value={data.current_password}
                    onChange={(event) => setData('current_password', event.target.value)}
                    error={errors.current_password}
                    disabled={processing}
                />

                <Input
                    id="upload_confirmation"
                    label="Ketik RESTORE untuk Konfirmasi"
                    value={data.confirmation}
                    onChange={(event) => setData('confirmation', event.target.value)}
                    error={errors.confirmation}
                    disabled={processing}
                    placeholder="RESTORE"
                />

                <div className="flex items-center gap-3 justify-end pt-2">
                    <Button variant="secondary" onClick={handleClose} disabled={processing}>
                        Batal
                    </Button>
                    <Button type="submit" variant="danger" loading={processing}>
                        Ya, Pulihkan
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

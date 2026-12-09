import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/UI/Modal';
import Input from '@/Components/UI/Input';
import Button from '@/Components/UI/Button';
import { route } from '@/Utils/route';
import RestoreFileOptions from './RestoreFileOptions';

export default function RestoreBackupModal({ backup = null, onClose }) {
    const isOpen = backup !== null;
    const backupFilename = backup?.filename ?? null;
    const supportsFiles = Boolean(backup && backup.type !== 'database');

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        current_password: '',
        confirmation: '',
        restore_files: false,
        file_mode: 'merge',
    });

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        clearErrors();
        reset();
    }, [isOpen, backupFilename]);

    const handleSubmit = (event) => {
        event.preventDefault();

        if (!backup) {
            return;
        }

        post(route('admin.backups.restore', backup.filename), {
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
                        <span className="material-symbols-outlined text-error text-[20px]">warning</span>
                    </div>
                    <h3 className="font-headline font-semibold text-on-surface text-lg">
                        Pulihkan Database
                    </h3>
                </div>

                <p className="text-sm text-on-surface-variant font-body leading-relaxed">
                    Seluruh data saat ini akan diganti dari backup{' '}
                    <span className="font-mono text-[11px] text-on-surface">{backupFilename}</span>.
                    Pastikan tidak ada ujian yang sedang berlangsung. Anda mungkin akan keluar dari sesi setelah restore.
                </p>

                {supportsFiles && (
                    <RestoreFileOptions
                        checked={data.restore_files}
                        mode={data.file_mode}
                        error={errors.file_mode}
                        disabled={processing}
                        title="Pulihkan file publik dari backup ini juga"
                        onCheckedChange={(checked) => setData('restore_files', checked)}
                        onModeChange={(mode) => setData('file_mode', mode)}
                    />
                )}

                <Input
                    id="current_password"
                    label="Kata Sandi Saat Ini"
                    type="password"
                    autoComplete="current-password"
                    value={data.current_password}
                    onChange={(event) => setData('current_password', event.target.value)}
                    error={errors.current_password}
                    disabled={processing}
                />

                <Input
                    id="confirmation"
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

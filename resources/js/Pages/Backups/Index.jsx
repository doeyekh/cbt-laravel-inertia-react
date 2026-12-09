import React, { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import DeleteConfirmation from '@/Components/UI/DeleteConfirmation';
import ToastContainer from '@/Components/Layout/ToastContainer';
import { useToast } from '@/Hooks/useToast';
import { route } from '@/Utils/route';
import BackupStats from './Components/BackupStats';
import BackupTable from './Components/BackupTable';
import CreateBackupModal from './Components/CreateBackupModal';
import RestoreBackupModal from './Components/RestoreBackupModal';
import RestoreUploadModal from './Components/RestoreUploadModal';

export default function BackupsIndex({ backups, settings, types }) {
    const { flash } = usePage().props;
    const { toasts, toast, dismiss } = useToast();
    const handledToast = useRef(null);

    const [createOpen, setCreateOpen] = useState(false);
    const [uploadOpen, setUploadOpen] = useState(false);
    const [restoring, setRestoring] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const [deletingProcess, setDeletingProcess] = useState(false);

    useEffect(() => {
        if (!flash?.toast || handledToast.current === flash.toast) {
            return;
        }

        handledToast.current = flash.toast;
        toast(flash.toast);
    }, [flash, toast]);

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
                        <Button variant="outline" onClick={() => setUploadOpen(true)}>
                            <span className="material-symbols-outlined text-[18px]">upload_file</span>
                            Restore dari File
                        </Button>
                        <Button onClick={() => setCreateOpen(true)}>
                            <span className="material-symbols-outlined text-[18px]">backup</span>
                            Buat Backup
                        </Button>
                    </div>
                </div>

                <BackupStats settings={settings} />

                <Card padding="p-0">
                    <div className="px-6 py-4 bg-surface-container-low/60">
                        <h3 className="font-headline font-semibold text-on-surface text-lg">
                            Riwayat Backup
                        </h3>
                        <p className="text-[11px] text-on-surface-variant font-body mt-0.5">
                            Restore mengganti seluruh database. Satu safety backup otomatis dibuat sebelum restore.
                        </p>
                    </div>

                    <BackupTable
                        backups={rows}
                        onRestore={setRestoring}
                        onDelete={setDeleting}
                    />
                </Card>
            </div>

            <CreateBackupModal
                isOpen={createOpen}
                onClose={() => setCreateOpen(false)}
                types={types ?? []}
            />

            <RestoreUploadModal
                isOpen={uploadOpen}
                onClose={() => setUploadOpen(false)}
            />

            <RestoreBackupModal
                backup={restoring}
                onClose={() => setRestoring(null)}
            />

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

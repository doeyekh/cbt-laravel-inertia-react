import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/UI/Modal';
import Button from '@/Components/UI/Button';
import { route } from '@/Utils/route';
import { withBackupTypeIcons } from './backupUtils';

export default function CreateBackupModal({ isOpen, onClose, types = [] }) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        type: 'database',
    });

    const options = withBackupTypeIcons(types);

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        clearErrors();
        reset();
    }, [isOpen]);

    const handleSubmit = (event) => {
        event.preventDefault();

        post(route('admin.backups.store'), {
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
        <Modal isOpen={isOpen} onClose={handleClose} maxWidth="max-w-lg">
            <form onSubmit={handleSubmit} className="space-y-4">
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
                    {options.map((option) => (
                        <button
                            key={option.value}
                            type="button"
                            onClick={() => setData('type', option.value)}
                            disabled={processing}
                            className={`w-full text-left rounded-2xl border p-4 transition ${
                                data.type === option.value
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
                                {data.type === option.value && (
                                    <span className="material-symbols-outlined text-primary text-[20px]">
                                        check_circle
                                    </span>
                                )}
                            </div>
                        </button>
                    ))}
                </div>

                {errors.type && (
                    <p className="text-[11px] font-label text-error">{errors.type}</p>
                )}

                <div className="flex items-center gap-3 justify-end pt-2">
                    <Button variant="secondary" onClick={handleClose} disabled={processing}>
                        Batal
                    </Button>
                    <Button type="submit" loading={processing}>
                        Mulai Backup
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

import React from 'react';
import Card from '@/Components/UI/Card';

export default function BackupStats({ settings }) {
    return (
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
    );
}

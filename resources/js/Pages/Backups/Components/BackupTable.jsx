import React from 'react';
import Button from '@/Components/UI/Button';
import Table, {
    TableHead,
    TableHeadCell,
    TableBody,
    TableRow,
    TableCell,
} from '@/Components/UI/Table';
import { route } from '@/Utils/route';
import { formatBytes, formatDate } from './backupUtils';

export default function BackupTable({ backups = [], onRestore, onDelete }) {
    return (
        <Table>
            <TableHead>
                <TableHeadCell className="w-64">Nama Berkas</TableHeadCell>
                <TableHeadCell className="w-32">Jenis</TableHeadCell>
                <TableHeadCell className="w-40">Dibuat</TableHeadCell>
                <TableHeadCell className="w-24">Ukuran</TableHeadCell>
                <TableHeadCell className="w-24">Koneksi</TableHeadCell>
                <TableHeadCell className="text-right">Aksi</TableHeadCell>
            </TableHead>
            <TableBody className="text-xs font-body divide-y divide-outline/20">
                {backups.length === 0 && (
                    <TableRow>
                        <TableCell
                            colSpan={6}
                            className="px-6 py-10 text-center text-on-surface-variant"
                        >
                            Belum ada backup. Klik &ldquo;Buat Backup&rdquo; untuk memulai.
                        </TableCell>
                    </TableRow>
                )}

                {backups.map((backup) => (
                    <TableRow key={backup.filename}>
                        <TableCell className="font-mono text-[11px] break-all text-on-surface">
                            {backup.filename}
                        </TableCell>
                        <TableCell>
                            <span
                                className={`inline-flex items-center rounded-full px-2.5 py-1 text-[10px] font-label font-semibold uppercase tracking-wider ${
                                    backup.type !== 'database'
                                        ? 'bg-primary/10 text-primary'
                                        : 'bg-surface-container text-on-surface-variant'
                                }`}
                            >
                                {backup.type_label ?? 'Database'}
                            </span>
                        </TableCell>
                        <TableCell className="text-on-surface-variant">
                            {formatDate(backup.created_at)}
                        </TableCell>
                        <TableCell className="text-on-surface-variant">
                            {formatBytes(backup.size_bytes)}
                        </TableCell>
                        <TableCell className="text-on-surface-variant uppercase">
                            {backup.connection}
                        </TableCell>
                        <TableCell className="text-right">
                            <div className="inline-flex items-center justify-end gap-2">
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
                                    onClick={() => onRestore?.(backup)}
                                >
                                    <span className="material-symbols-outlined text-[16px]">restore</span>
                                    Restore
                                </Button>
                                <button
                                    type="button"
                                    onClick={() => onDelete?.(backup)}
                                    className="p-1.5 rounded-lg text-error hover:bg-error-container/20"
                                    title="Hapus backup"
                                >
                                    <span className="material-symbols-outlined text-[18px]">delete</span>
                                </button>
                            </div>
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

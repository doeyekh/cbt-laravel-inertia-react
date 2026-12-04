import React, { useEffect, useMemo, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { route } from '@/Utils/route';
import Modal from '@/Components/UI/Modal';
import Input from '@/Components/UI/Input';
import Button from '@/Components/UI/Button';
import StudentAvatar from '@/Pages/Students/Components/StudentAvatar';

export default function AddClassMemberModal({ isOpen, onClose, schoolClassId }) {
    const { data, setData, post, processing, errors, clearErrors, reset } =
        useForm({
            student_ids: [],
        });
    const [query, setQuery] = useState('');
    const [results, setResults] = useState([]);
    const [selectedStudents, setSelectedStudents] = useState([]);
    const [loading, setLoading] = useState(false);
    const [localError, setLocalError] = useState('');
    const [searched, setSearched] = useState(false);

    const abortRef = useRef(null);
    const skipNextQueryRef = useRef(false);

    const fetchAvailableStudents = async (searchTerm) => {
        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;
        setLoading(true);

        const params = new URLSearchParams();
        if (searchTerm !== '') {
            params.set('search', searchTerm);
        } else {
            params.set('all', '1');
        }

        try {
            const response = await fetch(
                route('admin.class-members.available', {
                    schoolClass: schoolClassId,
                }) + `?${params.toString()}`,
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                }
            );

            if (!response.ok) {
                throw new Error('Gagal memuat data siswa.');
            }

            const payload = await response.json();
            setResults(payload.data ?? []);
            setSearched(true);
        } catch (error) {
            if (error.name !== 'AbortError') {
                setResults([]);
                setSearched(true);
            }
        } finally {
            if (abortRef.current === controller) {
                setLoading(false);
            }
        }
    };

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        clearErrors();
        reset();
        if (query !== '') {
            skipNextQueryRef.current = true;
            setQuery('');
        }
        setResults([]);
        setSelectedStudents([]);
        setLocalError('');
        setSearched(false);

        fetchAvailableStudents('');
    }, [isOpen, schoolClassId]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        if (skipNextQueryRef.current) {
            skipNextQueryRef.current = false;

            return;
        }

        const trimmed = query.trim();
        const timeout = setTimeout(() => {
            fetchAvailableStudents(trimmed);
        }, 300);

        return () => clearTimeout(timeout);
    }, [query]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        return () => abortRef.current?.abort();
    }, []);

    const selectedIdSet = useMemo(
        () => new Set(data.student_ids),
        [data.student_ids]
    );

    const allVisibleSelected =
        results.length > 0 &&
        results.every((student) => selectedIdSet.has(student.id));

    const handleToggleStudent = (student) => {
        const alreadySelected = selectedIdSet.has(student.id);

        if (alreadySelected) {
            setData(
                'student_ids',
                data.student_ids.filter((id) => id !== student.id)
            );
            setSelectedStudents((prev) =>
                prev.filter((item) => item.id !== student.id)
            );
        } else {
            setData('student_ids', [...data.student_ids, student.id]);
            setSelectedStudents((prev) => [...prev, student]);
        }

        setLocalError('');
        clearErrors();
    };

    const handleToggleSelectAllVisible = () => {
        if (results.length === 0) {
            return;
        }

        if (allVisibleSelected) {
            const visibleIds = new Set(results.map((student) => student.id));
            setData(
                'student_ids',
                data.student_ids.filter((id) => !visibleIds.has(id))
            );
            setSelectedStudents((prev) =>
                prev.filter((student) => !visibleIds.has(student.id))
            );
        } else {
            const nextStudents = [...selectedStudents];
            const nextIds = [...data.student_ids];

            results.forEach((student) => {
                if (!selectedIdSet.has(student.id)) {
                    nextIds.push(student.id);
                    nextStudents.push(student);
                }
            });

            setData('student_ids', nextIds);
            setSelectedStudents(nextStudents);
        }

        setLocalError('');
        clearErrors();
    };

    const handleClearSelection = () => {
        setData('student_ids', []);
        setSelectedStudents([]);
        setLocalError('');
        clearErrors();
    };

    const handleSubmit = (event) => {
        event.preventDefault();

        if (data.student_ids.length === 0) {
            setLocalError('Pilih minimal satu siswa terlebih dahulu.');

            return;
        }

        post(
            route('admin.class-members.store', { schoolClass: schoolClassId }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setQuery('');
                    setResults([]);
                    setSelectedStudents([]);
                    setSearched(false);
                    onClose();
                },
            }
        );
    };

    const handleClose = () => {
        if (!processing) {
            onClose();
        }
    };

    const serverError =
        errors.student_ids ||
        errors.student_id ||
        Object.entries(errors).find(([key]) =>
            key.startsWith('student_ids.')
        )?.[1];

    return (
        <Modal isOpen={isOpen} onClose={handleClose} maxWidth="max-w-2xl">
            <div className="flex items-start gap-3 mb-6">
                <div className="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-primary text-[22px]">
                        group_add
                    </span>
                </div>
                <div className="min-w-0">
                    <h3 className="font-headline font-semibold text-on-surface text-lg leading-tight">
                        Tambah Anggota Kelas
                    </h3>
                    <p className="text-xs text-on-surface-variant font-body mt-0.5">
                        Cari dan pilih satu atau beberapa siswa berdasarkan nama,
                        NISN, atau NIS. Hanya siswa dengan registrasi aktif di
                        sekolah ini yang dapat ditambahkan.
                    </p>
                </div>
            </div>

            <form onSubmit={handleSubmit} className="space-y-4">
                <Input
                    id="class-member-search"
                    label="Cari Siswa"
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Ketik nama, NISN, atau NIS..."
                    autoFocus
                />

                {selectedStudents.length > 0 && (
                    <div className="rounded-xl bg-primary/5 p-3 space-y-2">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-[11px] font-label font-semibold uppercase tracking-wider text-primary">
                                {selectedStudents.length} Siswa Dipilih
                            </span>
                            <button
                                type="button"
                                onClick={handleClearSelection}
                                className="text-[11px] font-label font-medium text-on-surface-variant hover:text-error transition-colors cursor-pointer"
                            >
                                Kosongkan pilihan
                            </button>
                        </div>
                        <div className="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                            {selectedStudents.map((student) => (
                                <span
                                    key={student.id}
                                    className="inline-flex items-center gap-1.5 rounded-lg bg-surface-container-lowest px-2.5 py-1 text-xs font-body text-on-surface shadow-2xs"
                                >
                                    <span className="truncate max-w-44">
                                        {student.name}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            handleToggleStudent(student)
                                        }
                                        aria-label={`Hapus ${student.name} dari pilihan`}
                                        className="text-on-surface-variant hover:text-error transition-colors cursor-pointer"
                                    >
                                        <span className="material-symbols-outlined text-[14px]">
                                            close
                                        </span>
                                    </button>
                                </span>
                            ))}
                        </div>
                    </div>
                )}

                <div className="space-y-2">
                    <div className="flex items-center justify-between gap-2 px-1">
                        <span className="text-[11px] font-label font-semibold uppercase tracking-wider text-on-surface-variant">
                            Daftar Siswa Tersedia ({results.length})
                        </span>
                        {results.length > 0 && (
                            <button
                                type="button"
                                onClick={handleToggleSelectAllVisible}
                                className="text-[11px] font-label font-semibold text-primary hover:underline cursor-pointer"
                            >
                                {allVisibleSelected
                                    ? 'Batal Pilih Semua'
                                    : 'Pilih Semua'}
                            </button>
                        )}
                    </div>

                    <div className="max-h-72 overflow-y-auto rounded-xl bg-surface-container-low p-2 space-y-1">
                        {loading && (
                            <p className="px-3 py-6 text-center text-xs text-on-surface-variant font-body">
                                Memuat daftar siswa...
                            </p>
                        )}

                        {!loading && results.length === 0 && (
                            <p className="px-3 py-6 text-center text-xs text-on-surface-variant font-body">
                                {searched
                                    ? 'Tidak ada siswa yang dapat ditambahkan.'
                                    : 'Memuat daftar siswa...'}
                            </p>
                        )}

                        {!loading &&
                            results.map((student) => {
                                const selected = selectedIdSet.has(student.id);

                                return (
                                    <label
                                        key={student.id}
                                        className={`w-full flex items-center gap-3 px-3 py-2 rounded-lg text-left cursor-pointer transition-colors ${
                                            selected
                                                ? 'bg-primary/10 ring-1 ring-primary/30'
                                                : 'hover:bg-surface-container'
                                        }`}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={selected}
                                            onChange={() =>
                                                handleToggleStudent(student)
                                            }
                                            className="h-4 w-4 hidden rounded border-outline text-primary focus:ring-primary shrink-0 cursor-pointer"
                                        />
                                        <StudentAvatar
                                            name={student.name}
                                            photoUrl={student.photo_url}
                                            size="w-8 h-8"
                                            textSize="text-[10px]"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold text-on-surface text-sm truncate">
                                                {student.name}
                                            </span>
                                            <span className="block font-mono text-[11px] text-on-surface-variant">
                                                {student.nis ?? '—'} ·{' '}
                                                {student.nisn ?? 'Tanpa NISN'} ·{' '}
                                                {student.gender_label}
                                            </span>
                                        </span>
                                        {selected && (
                                            <span className="material-symbols-outlined text-primary text-[18px] shrink-0">
                                                check_circle
                                            </span>
                                        )}
                                    </label>
                                );
                            })}
                    </div>
                </div>

                {(localError || serverError) && (
                    <p className="text-[11px] font-label text-error">
                        {localError || serverError}
                    </p>
                )}

                <div className="flex items-center gap-3 justify-end pt-4">
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={handleClose}
                        disabled={processing}
                        className="flex-1"
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        loading={processing}
                        disabled={data.student_ids.length === 0}
                    >
                        {data.student_ids.length > 0
                            ? `Tambahkan (${data.student_ids.length} Siswa)`
                            : 'Tambahkan'}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

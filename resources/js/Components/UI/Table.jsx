import React, { useLayoutEffect, useRef } from 'react';

export default function Table({
    children,
    className = '',
    id,
    responsive = true,
    ...rest
}) {
    const tableRef = useRef(null);

    useLayoutEffect(() => {
        const table = tableRef.current;

        if (!responsive || !table) {
            return;
        }

        const headers = Array.from(table.querySelectorAll('thead th')).map(
            (cell) => (cell.textContent || '').trim(),
        );

        table.querySelectorAll('tbody tr').forEach((row) => {
            if (row.querySelector('[colspan], [rowspan]')) {
                return;
            }

            Array.from(row.children).forEach((cell, index) => {
                if (cell.tagName !== 'TD') {
                    return;
                }

                const isAutoLabel = cell.dataset.autoLabel === 'true';

                if (cell.dataset.label !== undefined && !isAutoLabel) {
                    return;
                }

                const label = headers[index];

                if (label) {
                    cell.dataset.label = label;
                    cell.dataset.autoLabel = 'true';

                    return;
                }

                if (isAutoLabel) {
                    delete cell.dataset.label;
                    delete cell.dataset.autoLabel;
                }
            });
        });
    });

    return (
        <div
            className={`${responsive ? 'responsive-table' : ''} overflow-x-auto`}
        >
            <table
                ref={tableRef}
                id={id}
                className={`w-full text-left border-collapse ${className}`}
                {...rest}
            >
                {children}
            </table>
        </div>
    );
}

export function TableHead({ children, className = '' }) {
    return (
        <thead>
            <tr
                className={`
                    bg-surface-container-low text-on-surface-variant
                    font-label text-[11px] font-semibold uppercase tracking-wider
                    ${className}
                `}
            >
                {children}
            </tr>
        </thead>
    );
}

export function TableHeadCell({ children, className = '', ...rest }) {
    return (
        <th scope="col" className={`px-4 py-3.5 ${className}`} {...rest}>
            {children}
        </th>
    );
}

export function TableBody({ children, className = 'text-xs font-body' }) {
    return <tbody className={className}>{children}</tbody>;
}

export function TableRow({ children, className = '', ...rest }) {
    return (
        <tr
            className={`hover:bg-surface-container-low/60 transition-colors ${className}`}
            {...rest}
        >
            {children}
        </tr>
    );
}

export function TableCell({
    children,
    className = '',
    label,
    ...rest
}) {
    return (
        <td
            className={`px-4 py-4 ${className}`}
            {...(label !== undefined ? { 'data-label': label } : {})}
            {...rest}
        >
            {children}
        </td>
    );
}

export function TableSelectAll({
    checked,
    onChange,
    indeterminate = false,
    disabled = false,
    label = 'Pilih semua',
}) {
    const inputRef = useRef(null);

    useLayoutEffect(() => {
        if (inputRef.current) {
            inputRef.current.indeterminate = indeterminate;
        }
    }, [indeterminate]);

    return (
        <label className="mx-3 mt-3 mb-1 flex items-center gap-2 rounded-xl border border-outline-variant/50 bg-surface-container-low px-3 py-2 md:hidden">
            <input
                ref={inputRef}
                type="checkbox"
                checked={checked}
                disabled={disabled}
                onChange={onChange}
                className="h-4 w-4 rounded border-outline-variant accent-primary cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
            />
            <span className="font-label text-xs font-semibold text-on-surface-variant">
                {label}
            </span>
        </label>
    );
}

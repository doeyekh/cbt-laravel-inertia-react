import React from 'react';
import { restoreFileModes } from './backupUtils';

export default function RestoreFileOptions({
    checked = false,
    mode = 'merge',
    error,
    disabled = false,
    title = 'Pulihkan file publik juga',
    onCheckedChange,
    onModeChange,
}) {
    return (
        <div className="space-y-2">
            <label className="flex items-start gap-2 cursor-pointer select-none">
                <input
                    type="checkbox"
                    checked={checked}
                    onChange={(event) => onCheckedChange?.(event.target.checked)}
                    disabled={disabled}
                    className="mt-0.5 h-4 w-4 rounded border-outline text-primary focus:ring-primary/30"
                />
                <span className="text-[11px] font-body text-on-surface-variant leading-relaxed">
                    {title} (<span className="font-mono">public/img</span> dan{' '}
                    <span className="font-mono">storage publik</span>). Safety backup file dibuat otomatis.
                </span>
            </label>

            {checked && (
                <div className="grid grid-cols-2 gap-2">
                    {restoreFileModes.map((option) => (
                        <button
                            key={option.value}
                            type="button"
                            onClick={() => onModeChange?.(option.value)}
                            disabled={disabled}
                            className={`text-left rounded-xl border p-3 transition ${
                                mode === option.value
                                    ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                    : 'border-outline/40 hover:bg-surface-container-low'
                            }`}
                        >
                            <div className="flex items-center gap-2">
                                <span className="material-symbols-outlined text-[18px] text-primary">
                                    {option.icon}
                                </span>
                                <span className="font-label font-semibold text-on-surface text-xs">
                                    {option.label}
                                </span>
                            </div>
                            <p className="text-[10px] text-on-surface-variant font-body mt-1 leading-relaxed">
                                {option.description}
                            </p>
                        </button>
                    ))}
                </div>
            )}

            {error && <p className="text-[10px] font-label text-error">{error}</p>}
        </div>
    );
}

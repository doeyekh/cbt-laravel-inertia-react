export default function useExamPackageStatistic({
    total = 0,
    draftCount = 0,
    activeCount = 0,
    completedCount = 0,
} = {}) {
    const statistics = [
        {
            title: 'Total Paket',
            value: total,
            icon: 'inventory_2',
            color: 'primary',
        },
        {
            title: 'Draft',
            value: draftCount,
            icon: 'edit_note',
            color: 'on-surface-variant',
            iconBackground: 'bg-surface-container',
        },
        {
            title: 'Aktif',
            value: activeCount,
            icon: 'play_circle',
            color: 'success',
        },
        {
            title: 'Selesai',
            value: completedCount,
            icon: 'task_alt',
            color: 'tertiary',
            iconBackground: 'tertiary-container/30',
        },
    ];

    return statistics;
}

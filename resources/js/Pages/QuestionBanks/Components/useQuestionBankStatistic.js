export default function useQuestionBankStatistic({
    total = 0,
    activeCount = 0,
    inactiveCount = 0,
    questionTotal = 0,
} = {}) {
    const statistics = [
        {
            title: 'Total Bank Soal',
            value: total,
            icon: 'inventory_2',
            color: 'primary',
        },
        {
            title: 'Aktif',
            value: activeCount,
            icon: 'task_alt',
            color: 'success',
        },
        {
            title: 'Nonaktif',
            value: inactiveCount,
            icon: 'visibility_off',
            color: 'on-surface-variant',
            iconBackground: 'bg-surface-container',
        },
        {
            title: 'Total Soal Dirancang',
            value: questionTotal,
            icon: 'quiz',
            color: 'tertiary',
            iconBackground: 'tertiary-container/30',
        },
    ];

    return statistics;
}

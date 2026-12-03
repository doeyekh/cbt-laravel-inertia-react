export default function useSchoolStatistic({
    total = 0,
    activeCount = 0,
    inactiveCount = 0,
} = {}) {
    const statistics = [
        {
            title: "Total Sekolah",
            value: total,
            icon: "school",
            color: "primary",
        },
        {
            title: "Sekolah Aktif",
            value: activeCount,
            icon: "check_circle",
            color: "success",
        },
        {
            title: "Tidak Aktif",
            value: inactiveCount,
            icon: "history",
            color: "tertiary",
            iconBackground: "tertiary-container/30",
        },
    ];

    return statistics;
}

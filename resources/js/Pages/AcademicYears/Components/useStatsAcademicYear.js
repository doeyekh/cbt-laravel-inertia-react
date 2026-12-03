export default function useStatsAcademicYear({
    total = 0,
    active = null,
    inactiveCount = 0,
} = {}) {
    const statistics = [
        {
            title: "Total Tahun Pelajaran",
            value: total,
            icon: "school",
            color: "primary",
        },
        {
            title: "Tahun Aktif",
            value: active?.name ?? "-",
            description: active
                ? `${active.semester_label} · Kode ${active.code}`
                : "Belum ada tahun aktif",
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

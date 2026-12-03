export default function useSubjectStatistic({
    total = 0,
    active = null,
    inactiveCount = 0,
} = {}) {
    const statistics = [
        {
            title: "Total Mata Pelajaran",
            value: total,
            icon: "menu_book",
            color: "primary",
        },
        {
            title: "Aktif",
            value: active?.name ?? "-",
            description: active
                ? `Kode ${active.code}`
                : "Belum ada mata pelajaran aktif",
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

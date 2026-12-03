export default function useClassMemberStatistic({
    total = 0,
    maleCount = 0,
    femaleCount = 0,
} = {}) {
    const statistics = [
        {
            title: "Total Anggota",
            value: total,
            icon: "groups",
            color: "primary",
        },
        {
            title: "Laki-laki",
            value: maleCount,
            icon: "male",
            color: "secondary",
            iconBackground: "secondary-container",
        },
        {
            title: "Perempuan",
            value: femaleCount,
            icon: "female",
            color: "tertiary",
            iconBackground: "tertiary-container/30",
        },
    ];

    return statistics;
}

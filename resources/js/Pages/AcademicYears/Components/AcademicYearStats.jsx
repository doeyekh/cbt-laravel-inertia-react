import StatCardGroup from '@/Components/UI/stat-card-group';
import useStatsAcademicYear from './useStatsAcademicYear';

export default function AcademicYearStats({ stats }) {
    const statistics = useStatsAcademicYear({
        total: stats?.total ?? 0,
        active: stats?.active ?? null,
        inactiveCount: stats?.inactive ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

import StatCardGroup from '@/Components/UI/stat-card-group';
import useSchoolStatistic from './useSchoolStatistic';

export default function SchoolStats({ stats }) {
    const statistics = useSchoolStatistic({
        total: stats?.total ?? 0,
        activeCount: stats?.active ?? 0,
        inactiveCount: stats?.inactive ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

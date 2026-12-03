import StatCardGroup from '@/Components/UI/stat-card-group';
import useClassStatistic from './useClassStatistuc';

export default function ClassStats({ stats, fallbackTotal = 0 }) {
    const statistics = useClassStatistic({
        total: stats?.total ?? fallbackTotal,
        activeCount: stats?.active ?? 0,
        inactiveCount: stats?.inactive ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

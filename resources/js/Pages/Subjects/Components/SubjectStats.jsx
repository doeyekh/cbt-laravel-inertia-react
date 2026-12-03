import StatCardGroup from '@/Components/UI/stat-card-group';
import useSubjectStatistic from './useSubjectStatistic';

export default function SubjectStats({ stats }) {
    const statistics = useSubjectStatistic({
        total: stats?.total ?? 0,
        active: stats?.active ?? null,
        inactiveCount: stats?.inactive ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

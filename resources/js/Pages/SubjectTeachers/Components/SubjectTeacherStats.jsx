import StatCardGroup from '@/Components/UI/stat-card-group';
import useSubjectTeacherStatistic from './useSubjectTeacherStatistic';

export default function SubjectTeacherStats({ stats }) {
    const statistics = useSubjectTeacherStatistic({
        total: stats?.total ?? 0,
        activeCount: stats?.active ?? 0,
        inactiveCount: stats?.inactive ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

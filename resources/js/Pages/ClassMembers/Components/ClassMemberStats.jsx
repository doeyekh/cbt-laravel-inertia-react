import StatCardGroup from '@/Components/UI/stat-card-group';
import useClassMemberStatistic from './useClassMemberStatistic';

export default function ClassMemberStats({ stats }) {
    const statistics = useClassMemberStatistic({
        total: stats?.total ?? 0,
        maleCount: stats?.male ?? 0,
        femaleCount: stats?.female ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

import StatCardGroup from '@/Components/UI/stat-card-group';
import useExamPackageStatistic from './useExamPackageStatistic';

export default function ExamPackageStats({ stats }) {
    const statistics = useExamPackageStatistic({
        total: stats?.total ?? 0,
        draftCount: stats?.draft ?? 0,
        activeCount: stats?.active ?? 0,
        completedCount: stats?.completed ?? 0,
    });

    return <StatCardGroup items={statistics} columns={4} />;
}

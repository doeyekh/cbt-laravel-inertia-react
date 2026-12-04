import StatCardGroup from '@/Components/UI/stat-card-group';
import useQuestionBankStatistic from './useQuestionBankStatistic';

export default function QuestionBankStats({ stats }) {
    const statistics = useQuestionBankStatistic({
        total: stats?.total ?? 0,
        activeCount: stats?.active ?? 0,
        inactiveCount: stats?.inactive ?? 0,
        questionTotal: stats?.question_total ?? 0,
    });

    return <StatCardGroup items={statistics} columns={4} />;
}

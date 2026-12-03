import React from 'react'
import  StatCardGroup  from '@/Components/UI/stat-card-group';
import useExamTypeStatistic from './useExamTypeStatistic';

function ExamTypeStats({stats}) {
    const statistics = useExamTypeStatistic({
        total: stats?.total ?? 0,
        active: stats?.active ?? null,
        inactiveCount: stats?.inactive ?? 0,
    })
  return <StatCardGroup items={statistics} columns={3} />
}

export default ExamTypeStats
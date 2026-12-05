import StatCardGroup from '@/Components/UI/stat-card-group';
import useRoomStatistic from './useRoomStatistic';

export default function RoomStats({ stats }) {
    const statistics = useRoomStatistic({
        total: stats?.total ?? 0,
        activeCount: stats?.active ?? 0,
        inactiveCount: stats?.inactive ?? 0,
    });

    return <StatCardGroup items={statistics} columns={3} />;
}

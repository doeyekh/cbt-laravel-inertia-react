<?php

namespace App\Repositories;

use App\Models\Room;
use App\Models\School;
use App\Models\User;
use App\Repositories\Contracts\RoomRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentRoomRepository implements RoomRepositoryInterface
{
    /**
     * Get a paginated listing of rooms visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator
    {
        return $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with([
                'school:id,name,code',
                'pic:id,name,username',
            ])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the summary statistics for the given room filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array
    {
        $stats = $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive')
            ->first();

        return [
            'total' => (int) ($stats?->total ?? 0),
            'active' => (int) ($stats?->active ?? 0),
            'inactive' => (int) ($stats?->inactive ?? 0),
        ];
    }

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection
    {
        return School::query()
            ->whereIn('id', $accessibleSchoolIds)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active']);
    }

    /**
     * Get the users that can be assigned as a room PIC.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, User>
     */
    public function picOptions(array $accessibleSchoolIds): Collection
    {
        return Room::eligiblePicQuery($accessibleSchoolIds)
            ->with('adminOf:id,admin_id')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'school_id']);
    }

    /**
     * Find a room by its identifier or fail.
     */
    public function findOrFail(int $roomId): Room
    {
        return Room::query()->findOrFail($roomId);
    }

    /**
     * Create a new room.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Room
    {
        return Room::query()->create($attributes);
    }

    /**
     * Update an existing room.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Room $room, array $attributes): Room
    {
        $room->update($attributes);

        return $room;
    }

    /**
     * Delete a room.
     */
    public function delete(Room $room): bool
    {
        return (bool) $room->delete();
    }

    /**
     * Build the room query visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    private function queryVisibleTo(array $accessibleSchoolIds, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);

        return Room::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($schoolId > 0, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('building', 'like', "%{$search}%")
                        ->orWhereHas('school', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            });
    }
}

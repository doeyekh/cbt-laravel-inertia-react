<?php

namespace App\Repositories\Contracts;

use App\Models\Room;
use App\Models\School;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface RoomRepositoryInterface
{
    /**
     * Get a paginated listing of rooms visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given room filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get the users that can be assigned as a room PIC.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, User>
     */
    public function picOptions(array $accessibleSchoolIds): Collection;

    /**
     * Find a room by its identifier or fail.
     */
    public function findOrFail(int $roomId): Room;

    /**
     * Create a new room.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Room;

    /**
     * Update an existing room.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Room $room, array $attributes): Room;

    /**
     * Delete a room.
     */
    public function delete(Room $room): bool;
}

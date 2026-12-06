<?php

namespace App\Repositories\Contracts;

use App\Models\School;
use App\Models\Session;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SessionRepositoryInterface
{
    /**
     * Get a paginated listing of sessions visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given session filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get the first session that is currently active.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function activeSession(array $accessibleSchoolIds, array $filters = []): ?Session;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Find a session by its identifier or fail.
     */
    public function findOrFail(int $sessionId): Session;

    /**
     * Create a new session.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Session;

    /**
     * Update an existing session.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Session $session, array $attributes): Session;

    /**
     * Delete a session.
     */
    public function delete(Session $session): bool;
}

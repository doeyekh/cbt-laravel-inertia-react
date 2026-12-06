<?php

namespace App\Repositories;

use App\Models\School;
use App\Models\Session;
use App\Repositories\Contracts\SessionRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentSessionRepository implements SessionRepositoryInterface
{
    /**
     * Get a paginated listing of sessions visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator
    {
        return $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with('school:id,name,code')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the summary statistics for the given session filters.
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
     * Get the first session that is currently active.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function activeSession(array $accessibleSchoolIds, array $filters = []): ?Session
    {
        return $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with('school:id,name,code')
            ->where('is_active', true)
            ->first();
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
     * Find a session by its identifier or fail.
     */
    public function findOrFail(int $sessionId): Session
    {
        return Session::query()->findOrFail($sessionId);
    }

    /**
     * Create a new session.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Session
    {
        return Session::query()->create($attributes);
    }

    /**
     * Update an existing session.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Session $session, array $attributes): Session
    {
        $session->update($attributes);

        return $session;
    }

    /**
     * Delete a session.
     */
    public function delete(Session $session): bool
    {
        return (bool) $session->delete();
    }

    /**
     * Build the session query visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    private function queryVisibleTo(array $accessibleSchoolIds, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);

        return Session::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($schoolId > 0, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('school', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            });
    }
}

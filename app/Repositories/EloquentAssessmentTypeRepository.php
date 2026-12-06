<?php

namespace App\Repositories;

use App\Models\AssessmentType;
use App\Models\School;
use App\Repositories\Contracts\AssessmentTypeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentAssessmentTypeRepository implements AssessmentTypeRepositoryInterface
{
    /**
     * Get a paginated listing of assessment types visible for the given filters.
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
     * Get the summary statistics for the given assessment type filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     * @return array{total: int, active: int, inactive: int, total_weight: float}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array
    {
        $stats = $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive')
            ->selectRaw('COALESCE(SUM(weight), 0) AS total_weight')
            ->first();

        return [
            'total' => (int) ($stats?->total ?? 0),
            'active' => (int) ($stats?->active ?? 0),
            'inactive' => (int) ($stats?->inactive ?? 0),
            'total_weight' => round((float) ($stats?->total_weight ?? 0), 2),
        ];
    }

    /**
     * Get the first assessment type that is currently active.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function activeAssessmentType(array $accessibleSchoolIds, array $filters = []): ?AssessmentType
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
     * Find an assessment type by its identifier or fail.
     */
    public function findOrFail(int $assessmentTypeId): AssessmentType
    {
        return AssessmentType::query()->findOrFail($assessmentTypeId);
    }

    /**
     * Create a new assessment type.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): AssessmentType
    {
        return AssessmentType::query()->create($attributes);
    }

    /**
     * Update an existing assessment type.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(AssessmentType $assessmentType, array $attributes): AssessmentType
    {
        $assessmentType->update($attributes);

        return $assessmentType;
    }

    /**
     * Delete an assessment type.
     */
    public function delete(AssessmentType $assessmentType): bool
    {
        return (bool) $assessmentType->delete();
    }

    /**
     * Build the assessment type query visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    private function queryVisibleTo(array $accessibleSchoolIds, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);

        return AssessmentType::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($schoolId > 0, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('school', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            });
    }
}

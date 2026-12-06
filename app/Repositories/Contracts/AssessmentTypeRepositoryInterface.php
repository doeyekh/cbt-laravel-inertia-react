<?php

namespace App\Repositories\Contracts;

use App\Models\AssessmentType;
use App\Models\School;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface AssessmentTypeRepositoryInterface
{
    /**
     * Get a paginated listing of assessment types visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given assessment type filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     * @return array{total: int, active: int, inactive: int, total_weight: float}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get the first assessment type that is currently active.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function activeAssessmentType(array $accessibleSchoolIds, array $filters = []): ?AssessmentType;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Find an assessment type by its identifier or fail.
     */
    public function findOrFail(int $assessmentTypeId): AssessmentType;

    /**
     * Create a new assessment type.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): AssessmentType;

    /**
     * Update an existing assessment type.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(AssessmentType $assessmentType, array $attributes): AssessmentType;

    /**
     * Delete an assessment type.
     */
    public function delete(AssessmentType $assessmentType): bool;
}

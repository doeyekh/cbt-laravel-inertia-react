<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ClassRepositoryInterface
{
    /**
     * Get a paginated listing of classes for the given schools and academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function paginate(array $accessibleSchoolIds, int $academicYearId, string $search = '', int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the class statistics for the given schools and academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, int $academicYearId): array;

    /**
     * Resolve the active academic year id, falling back to the latest one.
     */
    public function activeAcademicYearId(): int;

    /**
     * Get the selectable academic year options.
     *
     * @return Collection<int, AcademicYear>
     */
    public function academicYearOptions(): Collection;

    /**
     * Get the selectable school options for the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Create a new class.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SchoolClass;

    /**
     * Update an existing class.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(SchoolClass $schoolClass, array $attributes): SchoolClass;

    /**
     * Delete a class.
     */
    public function delete(SchoolClass $schoolClass): bool;
}

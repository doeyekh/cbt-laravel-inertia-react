<?php

namespace App\Repositories\Contracts;

use App\Models\ExamType;
use App\Models\School;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ExamTypeRepositoryInterface
{
    /**
     * Get a paginated listing of exam types visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given exam type filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int}  $filters
     * @return array{total: int, active_count: int, first_active: ?ExamType}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    public function findOrFail(int $examTypeId): ExamType;

    /**
     * @param  array{school_id: int, code: string, name: string, description: ?string, is_active?: bool}  $attributes
     */
    public function create(array $attributes): ExamType;

    /**
     * @param  array{code?: string, name?: string, description?: ?string, is_active?: bool}  $attributes
     */
    public function update(ExamType $examType, array $attributes): ExamType;

    public function countNonDraftPackages(ExamType $examType): int;

    public function countPackages(ExamType $examType): int;

    public function delete(ExamType $examType): bool;
}

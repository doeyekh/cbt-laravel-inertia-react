<?php

namespace App\Repositories\Contracts;

use App\Models\ExamType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ExamTypeRepositoryInterface
{
    /**
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function paginateForSchools(
        array $accessibleSchoolIds,
        string $search = '',
        int $schoolId = 0,
        int $perPage = 5
    ): LengthAwarePaginator;

    /**
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{total: int, active_count: int, first_active: ?ExamType}
     */
    

    public function getSummaryStats(array $accessibleSchoolIds, int $schoolId = 0): array;

    /**
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, \App\Models\School>
     */
    public function getAccessibleSchools(array $accessibleSchoolIds): Collection;

    public function findOrFailById(int $examTypeId): ExamType;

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
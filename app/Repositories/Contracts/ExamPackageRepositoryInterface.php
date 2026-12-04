<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ExamPackage;
use App\Models\ExamType;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ExamPackageRepositoryInterface
{
    /**
     * Get the currently active academic year, if any.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Get a paginated listing of exam packages visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{
     *     search?: string,
     *     school_id?: int,
     *     exam_type_id?: int,
     *     status?: string|null,
     *     academic_year_id?: int
     * }  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given exam package filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{
     *     search?: string,
     *     school_id?: int,
     *     exam_type_id?: int,
     *     status?: string|null,
     *     academic_year_id?: int
     * }  $filters
     * @return array{total: int, draft: int, active: int, completed: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get the paginated exam packages together with summary statistics in minimal queries.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{
     *     search?: string,
     *     school_id?: int,
     *     exam_type_id?: int,
     *     status?: string|null,
     *     academic_year_id?: int
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     stats: array{total: int, draft: int, active: int, completed: int}
     * }
     */
    public function paginateWithStats(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): array;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable exam types for the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, ExamType>
     */
    public function examTypeOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get the active gurus that can be assigned as the exam package PIC.
     *
     * Headmasters are excluded because they are not eligible as committee chairs.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, User>
     */
    public function picOptions(array $accessibleSchoolIds): Collection;

    /**
     * Load the relations needed to present the given exam package.
     */
    public function loadForShow(ExamPackage $examPackage): ExamPackage;

    /**
     * Get the classes that belong to the school and academic year of the package.
     *
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(ExamPackage $examPackage): Collection;

    /**
     * Get the subjects that have a question bank for the package, grouped by class.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, array<int, array{id: int, code: string, name: string, question_banks: array<int, array{id: int, code: string, name: string}>}>>
     */
    public function subjectsByClass(ExamPackage $examPackage, array $classIds): array;

    /**
     * Get the sessions available to the package school.
     *
     * @return Collection<int, Session>
     */
    public function sessionOptions(ExamPackage $examPackage): Collection;

    /**
     * Get the rooms available to the package school.
     *
     * @return Collection<int, Room>
     */
    public function roomOptions(ExamPackage $examPackage): Collection;

    /**
     * Create a new exam package.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): ExamPackage;

    /**
     * Update an existing exam package.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamPackage $examPackage, array $attributes): ExamPackage;

    /**
     * Delete an exam package.
     */
    public function delete(ExamPackage $examPackage): bool;

    /**
     * Store a newly generated shared access token.
     */
    public function storeAccessToken(ExamPackage $examPackage, string $hash, string $token): ExamPackage;

    /**
     * Revoke the shared access token of the given package.
     */
    public function revokeAccessToken(ExamPackage $examPackage): ExamPackage;
}

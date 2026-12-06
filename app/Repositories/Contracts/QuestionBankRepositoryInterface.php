<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ExamType;
use App\Models\QuestionBank;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface QuestionBankRepositoryInterface
{
    /**
     * Get the currently active academic year, if any.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Get a paginated listing of question banks visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{
     *     search?: string,
     *     school_id?: int|null,
     *     subject_id?: int|null,
     *     status?: string|null,
     *     academic_year_id?: int,
     *     is_restricted_guru?: bool,
     *     allowed_assignments?: array<int, array{school_id: int, subject_id: int, class_ids: array<int, int>}>
     * }  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given question bank filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{
     *     search?: string,
     *     school_id?: int|null,
     *     subject_id?: int|null,
     *     status?: string|null,
     *     academic_year_id?: int,
     *     is_restricted_guru?: bool,
     *     allowed_assignments?: array<int, array{school_id: int, subject_id: int, class_ids: array<int, int>}>
     * }  $filters
     * @return array{total: int, active: int, inactive: int, question_total: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get the paginated question banks together with summary statistics in minimal queries.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{
     *     search?: string,
     *     school_id?: int|null,
     *     subject_id?: int|null,
     *     status?: string|null,
     *     academic_year_id?: int,
     *     is_restricted_guru?: bool,
     *     allowed_assignments?: array<int, array{school_id: int, subject_id: int, class_ids: array<int, int>}>
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     stats: array{total: int, active: int, inactive: int, question_total: int}
     * }
     */
    public function paginateWithStats(
        array $accessibleSchoolIds,
        array $filters = [],
        int $perPage = 10,
        bool $withAcademicYear = false,
    ): array;

    /**
     * Get all non-deleted schools for administrator selectors.
     *
     * @return Collection<int, School>
     */
    public function allSchoolOptions(): Collection;

    /**
     * Get selectable schools for the question bank filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable subjects for the question bank filters and forms.
     *
     * @param  array<int, int>  $taughtSubjectIds
     * @return Collection<int, Subject>
     */
    public function subjectOptions(bool $isRestrictedGuru = false, array $taughtSubjectIds = []): Collection;

    /**
     * Get selectable exam types for the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, ExamType>
     */
    public function examTypeOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable classes for the given schools and academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array<int, int>  $taughtClassIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(
        array $accessibleSchoolIds,
        int $academicYearId,
        bool $isRestrictedGuru = false,
        array $taughtClassIds = [],
    ): Collection;

    /**
     * Get the subjects mapped to each school's classes in the given academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array<int, array{school_id: int, subject_ids: array<int, int>, class_ids_by_subject?: array<string, array<int, int>>}>
     */
    public function subjectOptionsBySchool(
        array $accessibleSchoolIds,
        int $academicYearId,
        ?User $user = null,
        bool $filterByTeacher = false,
    ): array;

    /**
     * Get the class IDs currently assigned to the given question bank.
     *
     * @return array<int, int>
     */
    public function classIdsFor(QuestionBank $questionBank): array;

    /**
     * Create a new question bank and attach its classes.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int|string>  $classIds
     */
    public function create(array $attributes, array $classIds): QuestionBank;

    /**
     * Update an existing question bank and optionally sync its classes.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int|string>|null  $classIds
     */
    public function update(QuestionBank $questionBank, array $attributes, ?array $classIds = null): QuestionBank;

    /**
     * Delete a question bank.
     */
    public function delete(QuestionBank $questionBank): bool;
}

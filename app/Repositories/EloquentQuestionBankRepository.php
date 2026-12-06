<?php

namespace App\Repositories;

use App\Models\AcademicYear;
use App\Models\ExamType;
use App\Models\QuestionBank;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectTeacher;
use App\Models\User;
use App\Repositories\Contracts\QuestionBankRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

class EloquentQuestionBankRepository implements QuestionBankRepositoryInterface
{
    /**
     * Get the currently active academic year, if any.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::active();
    }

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
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with([
                'school:id,code,name',
                'subject:id,code,name',
                'examType:id,code,name',
                'academicYear:id,code,name',
                'classes:id,code,name',
            ])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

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
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array
    {
        $stats = $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->selectRaw('
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive,
                COALESCE(SUM(
                    COALESCE(pilihan_ganda_count, 0) +
                    COALESCE(pilihan_ganda_kompleks_count, 0) +
                    COALESCE(menjodohkan_count, 0) +
                    COALESCE(isian_count, 0) +
                    COALESCE(esai_count, 0)
                ), 0) AS question_total
            ')
            ->first();

        return [
            'total' => (int) ($stats?->total ?? 0),
            'active' => (int) ($stats?->active ?? 0),
            'inactive' => (int) ($stats?->inactive ?? 0),
            'question_total' => (int) ($stats?->question_total ?? 0),
        ];
    }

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
    ): array {
        $stats = $this->statsFor($accessibleSchoolIds, $filters);
        $page = Paginator::resolveCurrentPage('page');

        if ($stats['total'] === 0) {
            $paginator = (new ConcreteLengthAwarePaginator([], 0, $perPage, $page, [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]))->withQueryString();

            return [
                'paginator' => $paginator,
                'stats' => $stats,
            ];
        }

        $relations = ['classes:id,code,name'];

        if ($withAcademicYear) {
            $relations[] = 'academicYear:id,code,name';
        }

        $items = $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with($relations)
            ->latest()
            ->forPage($page, $perPage)
            ->get();

        $paginator = (new ConcreteLengthAwarePaginator($items, $stats['total'], $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]))->withQueryString();

        return [
            'paginator' => $paginator,
            'stats' => $stats,
        ];
    }

    /**
     * Get all non-deleted schools for administrator selectors.
     *
     * @return Collection<int, School>
     */
    public function allSchoolOptions(): Collection
    {
        return School::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active']);
    }

    /**
     * Get selectable schools for the question bank filters and forms.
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
     * Get selectable subjects for the question bank filters and forms.
     *
     * @param  array<int, int>  $taughtSubjectIds
     * @return Collection<int, Subject>
     */
    public function subjectOptions(bool $isRestrictedGuru = false, array $taughtSubjectIds = []): Collection
    {
        return Subject::query()
            ->when($isRestrictedGuru, fn (Builder $query) => $query->whereIn('id', $taughtSubjectIds))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_active']);
    }

    /**
     * Get selectable exam types for the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, ExamType>
     */
    public function examTypeOptions(array $accessibleSchoolIds): Collection
    {
        return ExamType::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->orderBy('name')
            ->get(['id', 'school_id', 'name', 'code', 'is_active']);
    }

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
    ): Collection {
        return SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($isRestrictedGuru, fn (Builder $query) => $query->whereIn('id', $taughtClassIds))
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'school_id']);
    }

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
    ): array {
        if ($academicYearId <= 0 || $accessibleSchoolIds === []) {
            return [];
        }

        return SubjectTeacher::query()
            ->where('subject_teachers.academic_year_id', $academicYearId)
            ->join('classes', 'classes.id', '=', 'subject_teachers.school_class_id')
            ->whereIn('classes.school_id', $accessibleSchoolIds)
            ->when($filterByTeacher, fn (Builder $query) => $query->where('subject_teachers.teacher_id', $user?->id))
            ->get(['classes.school_id', 'subject_teachers.subject_id', 'subject_teachers.school_class_id'])
            ->groupBy('school_id')
            ->map(function ($subjectTeachers, $schoolId) use ($filterByTeacher): array {
                $classIdsBySubject = [];

                foreach ($subjectTeachers as $subjectTeacher) {
                    $classIdsBySubject[(string) $subjectTeacher->subject_id][] = (int) $subjectTeacher->school_class_id;
                }

                $option = [
                    'school_id' => (int) $schoolId,
                    'subject_ids' => $subjectTeachers->pluck('subject_id')
                        ->map(fn ($subjectId): int => (int) $subjectId)
                        ->unique()
                        ->values()
                        ->all(),
                ];

                if ($filterByTeacher) {
                    $option['class_ids_by_subject'] = array_map(
                        fn (array $classIds): array => array_values(array_unique($classIds)),
                        $classIdsBySubject,
                    );
                }

                return $option;
            })
            ->values()
            ->all();
    }

    /**
     * Get the class IDs currently assigned to the given question bank.
     *
     * @return array<int, int>
     */
    public function classIdsFor(QuestionBank $questionBank): array
    {
        return $questionBank->classes()
            ->pluck('classes.id')
            ->map(fn ($classId): int => (int) $classId)
            ->all();
    }

    /**
     * Create a new question bank and attach its classes.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int|string>  $classIds
     */
    public function create(array $attributes, array $classIds): QuestionBank
    {
        return DB::transaction(function () use ($attributes, $classIds): QuestionBank {
            $questionBank = QuestionBank::query()->create($attributes);
            $questionBank->classes()->sync($classIds);

            return $questionBank;
        });
    }

    /**
     * Update an existing question bank and optionally sync its classes.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int|string>|null  $classIds
     */
    public function update(QuestionBank $questionBank, array $attributes, ?array $classIds = null): QuestionBank
    {
        DB::transaction(function () use ($questionBank, $attributes, $classIds): void {
            $questionBank->update($attributes);

            if ($classIds !== null) {
                $questionBank->classes()->sync($classIds);
            }
        });

        return $questionBank;
    }

    /**
     * Delete a question bank.
     */
    public function delete(QuestionBank $questionBank): bool
    {
        return (bool) $questionBank->delete();
    }

    /**
     * Build the base query scoped to accessible schools, teacher assignments, and filters.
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
     * @return Builder<QuestionBank>
     */
    private function queryVisibleTo(array $accessibleSchoolIds, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);
        $subjectId = (int) ($filters['subject_id'] ?? 0);
        $status = $filters['status'] ?? null;
        $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
        $isRestrictedGuru = (bool) ($filters['is_restricted_guru'] ?? false);
        $allowedAssignments = $filters['allowed_assignments'] ?? [];

        return QuestionBank::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($isRestrictedGuru, function (Builder $query) use ($allowedAssignments): void {
                if ($allowedAssignments === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->where(function (Builder $query) use ($allowedAssignments): void {
                    foreach ($allowedAssignments as $assignment) {
                        $query->orWhere(function (Builder $query) use ($assignment): void {
                            $query->where('school_id', $assignment['school_id'])
                                ->where('subject_id', $assignment['subject_id'])
                                ->whereHas('classes', function (Builder $query) use ($assignment): void {
                                    $query->whereIn('classes.id', $assignment['class_ids']);
                                });
                        });
                    }
                });
            })
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->when($schoolId > 0, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->when($subjectId > 0, fn (Builder $query) => $query->where('subject_id', $subjectId))
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('subject', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            }));
    }
}

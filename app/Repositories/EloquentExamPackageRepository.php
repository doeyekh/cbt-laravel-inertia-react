<?php

namespace App\Repositories;

use App\Enums\ExamPackageStatus;
use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\ExamPackage;
use App\Models\ExamType;
use App\Models\QuestionBank;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Models\Subject;
use App\Models\User;
use App\Repositories\Contracts\ExamPackageRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Pagination\Paginator;

class EloquentExamPackageRepository implements ExamPackageRepositoryInterface
{
    /**
     * Get the currently active academic year, if any.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::active();
    }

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
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with($this->listRelations())
            ->withCount('schedules')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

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
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array
    {
        $stats = $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->selectRaw(
                '
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS draft,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS active,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS completed
            ',
                [
                    ExamPackageStatus::Draft->value,
                    ExamPackageStatus::Aktif->value,
                    ExamPackageStatus::Selesai->value,
                ]
            )
            ->first();

        return [
            'total' => (int) ($stats?->total ?? 0),
            'draft' => (int) ($stats?->draft ?? 0),
            'active' => (int) ($stats?->active ?? 0),
            'completed' => (int) ($stats?->completed ?? 0),
        ];
    }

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
    public function paginateWithStats(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): array
    {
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

        $items = $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with($this->listRelations())
            ->withCount('schedules')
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
            ->get(['id', 'school_id', 'code', 'name', 'is_active']);
    }

    /**
     * Get the active gurus that can be assigned as the exam package PIC.
     *
     * Headmasters are excluded because they are not eligible as committee chairs.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, User>
     */
    public function picOptions(array $accessibleSchoolIds): Collection
    {
        return User::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('role', UserRole::Guru->value)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereDoesntHave('headmasterOf')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'school_id']);
    }

    /**
     * Load the relations needed to present the given exam package.
     */
    public function loadForShow(ExamPackage $examPackage): ExamPackage
    {
        return $examPackage->load([
            'school:id,name,code',
            'academicYear:id,code,name',
            'examType:id,code,name,is_active',
            'pic:id,name,username',
            'schedules' => fn ($query) => $query
                ->with([
                    'schoolClass:id,code,name',
                    'subject:id,code,name',
                    'session:id,code,name,start_time,end_time',
                    'room:id,code,name',
                ])
                ->orderBy('exam_date')
                ->orderBy('session_id'),
        ]);
    }

    /**
     * Get the classes that belong to the school and academic year of the package.
     *
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(ExamPackage $examPackage): Collection
    {
        return SchoolClass::query()
            ->where('school_id', $examPackage->school_id)
            ->where('academic_year_id', $examPackage->academic_year_id)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * Get the subjects that have a question bank for the package, grouped by class.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, array<int, array{id: int, code: string, name: string, question_banks: array<int, array{id: int, code: string, name: string}>}>>
     */
    public function subjectsByClass(ExamPackage $examPackage, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        $classIdLookup = array_fill_keys($classIds, true);
        $questionBanksByClassSubject = [];

        $questionBanks = QuestionBank::query()
            ->where('school_id', $examPackage->school_id)
            ->where('academic_year_id', $examPackage->academic_year_id)
            ->where('exam_type_id', $examPackage->exam_type_id)
            ->whereHas(
                'classes',
                fn ($query) => $query->whereIn('classes.id', $classIds)
            )
            ->with('classes:id')
            ->get(['id', 'subject_id', 'code', 'name']);

        foreach ($questionBanks as $questionBank) {
            foreach ($questionBank->classes as $schoolClass) {
                $classId = (int) $schoolClass->id;

                if (! isset($classIdLookup[$classId])) {
                    continue;
                }

                $subjectId = (int) $questionBank->subject_id;

                $questionBanksByClassSubject[$classId][$subjectId][] = [
                    'id' => (int) $questionBank->id,
                    'code' => (string) $questionBank->code,
                    'name' => (string) $questionBank->name,
                ];
            }
        }

        if ($questionBanksByClassSubject === []) {
            return [];
        }

        $subjectIds = collect($questionBanksByClassSubject)
            ->flatMap(fn ($subjects) => array_keys($subjects))
            ->unique()
            ->values();

        $subjects = Subject::query()
            ->whereIn('id', $subjectIds)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $subjectsByClass = [];

        foreach ($questionBanksByClassSubject as $classId => $banksBySubject) {
            $subjectsByClass[$classId] = [];

            foreach ($banksBySubject as $subjectId => $questionBanks) {
                $subject = $subjects->get($subjectId);

                if ($subject === null) {
                    continue;
                }

                $subjectsByClass[$classId][] = [
                    'id' => (int) $subject->id,
                    'code' => (string) $subject->code,
                    'name' => (string) $subject->name,
                    'question_banks' => $questionBanks,
                ];
            }
        }

        ksort($subjectsByClass);

        return $subjectsByClass;
    }

    /**
     * Get the sessions available to the package school.
     *
     * @return Collection<int, Session>
     */
    public function sessionOptions(ExamPackage $examPackage): Collection
    {
        return Session::query()
            ->where('school_id', $examPackage->school_id)
            ->orderBy('start_time')
            ->get(['id', 'code', 'name', 'start_time', 'end_time']);
    }

    /**
     * Get the rooms available to the package school.
     *
     * @return Collection<int, Room>
     */
    public function roomOptions(ExamPackage $examPackage): Collection
    {
        return Room::query()
            ->where('school_id', $examPackage->school_id)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * Create a new exam package.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): ExamPackage
    {
        return ExamPackage::query()->create($attributes);
    }

    /**
     * Update an existing exam package.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamPackage $examPackage, array $attributes): ExamPackage
    {
        $examPackage->update($attributes);

        return $examPackage;
    }

    /**
     * Delete an exam package.
     */
    public function delete(ExamPackage $examPackage): bool
    {
        return (bool) $examPackage->delete();
    }

    /**
     * Store a newly generated shared access token.
     */
    public function storeAccessToken(ExamPackage $examPackage, string $hash, string $token): ExamPackage
    {
        $examPackage->forceFill([
            'exam_access_token_hash' => $hash,
            'exam_access_token_encrypted' => $token,
            'exam_access_token_generated_at' => now(),
        ])->save();

        return $examPackage;
    }

    /**
     * Revoke the shared access token of the given package.
     */
    public function revokeAccessToken(ExamPackage $examPackage): ExamPackage
    {
        $examPackage->forceFill([
            'exam_access_token_hash' => null,
            'exam_access_token_encrypted' => null,
            'exam_access_token_generated_at' => null,
        ])->save();

        return $examPackage;
    }

    /**
     * Get the relations used by the exam package listing.
     *
     * @return array<int|string, string>
     */
    private function listRelations(): array
    {
        return [
            'school:id,name,code',
            'academicYear:id,code,name',
            'examType:id,code,name,is_active',
            'pic:id,name,username',
        ];
    }

    /**
     * Build the exam package query visible for the given filters.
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
    private function queryVisibleTo(array $accessibleSchoolIds, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);
        $examTypeId = (int) ($filters['exam_type_id'] ?? 0);
        $status = $filters['status'] ?? null;
        $academicYearId = (int) ($filters['academic_year_id'] ?? 0);

        return ExamPackage::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->when($schoolId > 0, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->when($examTypeId > 0, fn (Builder $query) => $query->where('exam_type_id', $examTypeId))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('school', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            }));
    }
}

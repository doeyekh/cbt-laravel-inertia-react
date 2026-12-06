<?php

namespace App\Repositories;

use App\Enums\ExamAttemptStatus;
use App\Models\AcademicYear;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Repositories\Contracts\LegerGradeRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class EloquentLegerGradeRepository implements LegerGradeRepositoryInterface
{
    /**
     * Get the identifiers of every school.
     *
     * @return array<int, int>
     */
    public function allSchoolIds(): array
    {
        return School::query()->pluck('id')->all();
    }

    /**
     * Get the schools included in the leger report.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, School>
     */
    public function schools(array $schoolIds, ?int $schoolId): EloquentCollection
    {
        return School::query()
            ->with([
                'headmaster:id,name',
                'admin:id,name',
            ])
            ->whereIn('id', $schoolIds)
            ->when($schoolId !== null, fn (Builder $query) => $query->where('id', $schoolId))
            ->orderBy('name')
            ->get(['id', 'name', 'headmaster_id', 'admin_id']);
    }

    /**
     * Get the academic year filter options.
     *
     * @return EloquentCollection<int, AcademicYear>
     */
    public function academicYears(): EloquentCollection
    {
        return AcademicYear::query()
            ->orderByDesc('is_active')
            ->orderByDesc('code')
            ->get(['id', 'code', 'name', 'semester', 'is_active']);
    }

    /**
     * Get the class filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, SchoolClass>
     */
    public function classes(array $schoolIds, ?int $schoolId): EloquentCollection
    {
        return SchoolClass::query()
            ->whereHas(
                'examSchedules.examPackage',
                fn (Builder $query) => $query
                    ->whereIn('school_id', $schoolIds)
                    ->when($schoolId !== null, fn (Builder $query) => $query->where('school_id', $schoolId))
            )
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Get the subject filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, Subject>
     */
    public function subjects(array $schoolIds, ?int $schoolId): EloquentCollection
    {
        return Subject::query()
            ->whereHas(
                'examSchedules.examPackage',
                fn (Builder $query) => $query
                    ->whereIn('school_id', $schoolIds)
                    ->when($schoolId !== null, fn (Builder $query) => $query->where('school_id', $schoolId))
            )
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Get the exam type filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, ExamType>
     */
    public function examTypes(array $schoolIds, ?int $schoolId): EloquentCollection
    {
        return ExamType::query()
            ->whereIn('school_id', $schoolIds)
            ->when($schoolId !== null, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);
    }

    /**
     * Get the scored attempts matching the leger filters.
     *
     * @param  array<int, int>  $schoolIds
     * @param  array{school_id?: int|null, academic_year_id?: int|null, class_id?: int|null, subject_id?: int|null, exam_type_id?: int|null, search?: string}  $filters
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attempts(array $schoolIds, array $filters, bool $hasRequiredFilters): EloquentCollection
    {
        if (! $hasRequiredFilters) {
            return new EloquentCollection;
        }

        $schoolId = $filters['school_id'] ?? null;
        $academicYearId = $filters['academic_year_id'] ?? null;
        $classId = $filters['class_id'] ?? null;
        $subjectId = $filters['subject_id'] ?? null;
        $examTypeId = $filters['exam_type_id'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        return ExamAttempt::query()
            ->select([
                'exam_attempts.id',
                'exam_attempts.exam_participant_id',
                'exam_attempts.exam_schedule_id',
                'exam_attempts.exam_package_id',
                'exam_attempts.status',
                'exam_attempts.score',
                'exam_attempts.max_score',
            ])
            ->with([
                'participant:id,student_id,school_id,academic_year_id,participant_number',
                'participant.student:id,name,nisn',
                'examSchedule:id,class_id,subject_id',
                'examSchedule.schoolClass:id,name',
                'examSchedule.subject:id,name',
                'examPackage:id,school_id,academic_year_id,exam_type_id,name,code',
                'examPackage.school:id,name',
                'examPackage.examType:id,name',
            ])
            ->whereNotNull('exam_attempts.score')
            ->whereIn('exam_attempts.status', [
                ExamAttemptStatus::Submitted->value,
                ExamAttemptStatus::Graded->value,
            ])
            ->whereHas('examPackage', function (Builder $query) use (
                $schoolIds,
                $schoolId,
                $academicYearId,
                $examTypeId,
            ): void {
                $query
                    ->whereIn('school_id', $schoolIds)
                    ->when($schoolId !== null, fn (Builder $query) => $query->where('school_id', $schoolId))
                    ->when($academicYearId !== null, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
                    ->when($examTypeId !== null, fn (Builder $query) => $query->where('exam_type_id', $examTypeId));
            })
            ->whereHas('examSchedule', function (Builder $query) use (
                $classId,
                $subjectId,
            ): void {
                $query
                    ->when($classId !== null, fn (Builder $query) => $query->where('class_id', $classId))
                    ->when($subjectId !== null, fn (Builder $query) => $query->where('subject_id', $subjectId));
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->whereHas('participant.student', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('nisn', 'like', "%{$search}%");
                        })
                        ->orWhereHas('participant', function (Builder $query) use ($search): void {
                            $query->where('participant_number', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('exam_participant_id')
            ->orderBy('exam_schedule_id')
            ->get();
    }
}

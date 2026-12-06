<?php

namespace App\Repositories;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\ExamType;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectTeacher;
use App\Repositories\Contracts\ExamAdministrationRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentExamAdministrationRepository implements ExamAdministrationRepositoryInterface
{
    /**
     * Get the first visible school for the administration page.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function school(array $accessibleSchoolIds): ?School
    {
        return School::query()
            ->whereIn('id', $accessibleSchoolIds)
            ->orderBy('name')
            ->first(['id', 'name', 'code']);
    }

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::active();
    }

    /**
     * Get the active exam types for the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, ExamType>
     */
    public function examTypes(array $accessibleSchoolIds): Collection
    {
        return ExamType::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'school_id', 'name', 'is_active']);
    }

    /**
     * Get the subjects of the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Subject>
     */
    public function subjects(array $accessibleSchoolIds): Collection
    {
        return Subject::query()
            ->where(function (Builder $query) use ($accessibleSchoolIds): void {
                $query
                    ->whereHas(
                        'examSchedules.examPackage',
                        fn (Builder $query) => $query->whereIn('school_id', $accessibleSchoolIds),
                    )
                    ->orWhereHas(
                        'subjectTeachers.schoolClass',
                        fn (Builder $query) => $query->whereIn('school_id', $accessibleSchoolIds),
                    );
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Get the classes of the given schools for the academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classes(array $accessibleSchoolIds, ?int $academicYearId): Collection
    {
        return SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when(
                $academicYearId !== null,
                fn (Builder $query) => $query->where('academic_year_id', $academicYearId),
                fn (Builder $query) => $query->whereRaw('1 = 0'),
            )
            ->orderBy('name')
            ->get(['id', 'school_id', 'academic_year_id', 'name']);
    }

    /**
     * Get the schedules for the selected exam type and subject.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, ExamSchedule>
     */
    public function schedules(array $data): Collection
    {
        return ExamSchedule::query()
            ->whereHas('examPackage', function (Builder $query) use ($data): void {
                $query
                    ->where('school_id', $data['school_id'])
                    ->where('academic_year_id', $data['academic_year_id'])
                    ->where('exam_type_id', $data['exam_type_id']);
            })
            ->when(
                $data['subject_id'] !== null,
                fn (Builder $query) => $query->where('subject_id', $data['subject_id']),
            )
            ->when(
                $data['class_id'] !== null,
                fn (Builder $query) => $query->where('class_id', $data['class_id']),
            )
            ->with([
                'examPackage.school:id,name,admin_id',
                'examPackage.school.admin:id,name',
                'examPackage.academicYear:id,name,code',
                'examPackage.examType:id,name',
                'subject:id,name',
                'schoolClass:id,name',
                'session:id,name',
                'room:id,name',
            ])
            ->orderBy('exam_date')
            ->orderBy('open_time')
            ->get();
    }

    /**
     * Get the participants that belong to a schedule's class, session, and room.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, ExamParticipant>
     */
    public function attendanceParticipants(ExamSchedule $schedule, array $data): Collection
    {
        return ExamParticipant::query()
            ->where('school_id', $data['school_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->when(
                $schedule->room_id !== null,
                fn (Builder $query) => $query->where('room_id', $schedule->room_id),
            )
            ->when(
                $schedule->session_id !== null,
                fn (Builder $query) => $query->where('session_id', $schedule->session_id),
            )
            ->whereHas(
                'student.classMembers',
                fn (Builder $query) => $query
                    ->where('class_id', $schedule->class_id)
                    ->where('academic_year_id', $data['academic_year_id']),
            )
            ->with('student:id,name')
            ->orderBy('participant_number')
            ->get();
    }

    /**
     * Find a school by its identifier or fail.
     */
    public function findSchoolOrFail(int $schoolId): School
    {
        return School::query()->findOrFail($schoolId);
    }

    /**
     * Find an academic year by its identifier or fail.
     */
    public function findAcademicYearOrFail(int $academicYearId): AcademicYear
    {
        return AcademicYear::query()->findOrFail($academicYearId);
    }

    /**
     * Find an exam type by its identifier or fail.
     */
    public function findExamTypeOrFail(int $examTypeId): ExamType
    {
        return ExamType::query()->findOrFail($examTypeId);
    }

    /**
     * Find a subject by its identifier or fail.
     */
    public function findSubjectOrFail(int $subjectId): Subject
    {
        return Subject::query()->findOrFail($subjectId);
    }

    /**
     * Find an exam type that belongs to the given school or fail.
     */
    public function findExamTypeForSchoolOrFail(int $examTypeId, int $schoolId): ExamType
    {
        return ExamType::query()
            ->whereKey($examTypeId)
            ->where('school_id', $schoolId)
            ->firstOrFail();
    }

    /**
     * Determine whether the class belongs to the given school.
     */
    public function classBelongsToSchool(int $classId, int $schoolId): bool
    {
        return SchoolClass::query()
            ->whereKey($classId)
            ->where('school_id', $schoolId)
            ->exists();
    }

    /**
     * Get the name of the given subject.
     */
    public function subjectName(int $subjectId): ?string
    {
        return Subject::query()->whereKey($subjectId)->value('name');
    }

    /**
     * Get the subject teacher assignments for the practical grade forms.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, SubjectTeacher>
     */
    public function subjectTeacherAssignments(array $data): Collection
    {
        return SubjectTeacher::query()
            ->with([
                'teacher:id,name',
                'schoolClass:id,name',
            ])
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('is_active', true)
            ->when(
                $data['class_id'] !== null,
                fn (Builder $query) => $query->where('school_class_id', $data['class_id']),
            )
            ->whereHas(
                'schoolClass',
                fn (Builder $query) => $query->where('school_id', $data['school_id']),
            )
            ->orderBy('school_class_id')
            ->get()
            ->unique('school_class_id')
            ->values();
    }

    /**
     * Get the class members for the practical grade forms.
     *
     * @return Collection<int, ClassMember>
     */
    public function classMembers(int $classId, int $academicYearId): Collection
    {
        return ClassMember::query()
            ->where('class_id', $classId)
            ->where('academic_year_id', $academicYearId)
            ->with('student:id,name,nisn')
            ->get();
    }
}

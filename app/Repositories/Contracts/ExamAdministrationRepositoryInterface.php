<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\ExamType;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectTeacher;
use Illuminate\Database\Eloquent\Collection;

interface ExamAdministrationRepositoryInterface
{
    /**
     * Get the first visible school for the administration page.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function school(array $accessibleSchoolIds): ?School;

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Get the active exam types for the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, ExamType>
     */
    public function examTypes(array $accessibleSchoolIds): Collection;

    /**
     * Get the subjects of the given schools.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Subject>
     */
    public function subjects(array $accessibleSchoolIds): Collection;

    /**
     * Get the classes of the given schools for the academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classes(array $accessibleSchoolIds, ?int $academicYearId): Collection;

    /**
     * Get the schedules for the selected exam type and subject.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, ExamSchedule>
     */
    public function schedules(array $data): Collection;

    /**
     * Get the participants that belong to a schedule's class, session, and room.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, ExamParticipant>
     */
    public function attendanceParticipants(ExamSchedule $schedule, array $data): Collection;

    /**
     * Find a school by its identifier or fail.
     */
    public function findSchoolOrFail(int $schoolId): School;

    /**
     * Find an academic year by its identifier or fail.
     */
    public function findAcademicYearOrFail(int $academicYearId): AcademicYear;

    /**
     * Find an exam type by its identifier or fail.
     */
    public function findExamTypeOrFail(int $examTypeId): ExamType;

    /**
     * Find a subject by its identifier or fail.
     */
    public function findSubjectOrFail(int $subjectId): Subject;

    /**
     * Find an exam type that belongs to the given school or fail.
     */
    public function findExamTypeForSchoolOrFail(int $examTypeId, int $schoolId): ExamType;

    /**
     * Determine whether the class belongs to the given school.
     */
    public function classBelongsToSchool(int $classId, int $schoolId): bool;

    /**
     * Get the name of the given subject.
     */
    public function subjectName(int $subjectId): ?string;

    /**
     * Get the subject teacher assignments for the practical grade forms.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, SubjectTeacher>
     */
    public function subjectTeacherAssignments(array $data): Collection;

    /**
     * Get the class members for the practical grade forms.
     *
     * @return Collection<int, ClassMember>
     */
    public function classMembers(int $classId, int $academicYearId): Collection;
}

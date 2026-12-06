<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Question;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

interface ExamReportRepositoryInterface
{
    /**
     * Get the schedules visible for the report filters.
     *
     * @param  array<int, int>  $schoolIds
     * @param  array{academic_year_id?: int, package_id?: int, subject_id?: int, class_id?: int}  $filters
     * @param  array<int, int>  $taughtSubjectIds
     * @param  array<int, int>  $taughtClassIds
     * @return EloquentCollection<int, ExamSchedule>
     */
    public function schedules(
        array $schoolIds,
        array $filters,
        bool $restrictedToTaught,
        array $taughtSubjectIds,
        array $taughtClassIds,
    ): EloquentCollection;

    /**
     * Get the attempts belonging to the given schedules.
     *
     * @param  Collection<int, int>  $scheduleIds
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForSchedules(Collection $scheduleIds): EloquentCollection;

    /**
     * Get the academic year filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, AcademicYear>
     */
    public function academicYearOptions(array $schoolIds): EloquentCollection;

    /**
     * Get the subject filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @param  array<int, int>  $taughtSubjectIds
     * @param  array<int, int>  $taughtClassIds
     * @return EloquentCollection<int, Subject>
     */
    public function subjectOptions(
        array $schoolIds,
        bool $restrictedToTaught,
        array $taughtSubjectIds,
        array $taughtClassIds,
    ): EloquentCollection;

    /**
     * Get the exam package filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @param  array<int, int>  $taughtSubjectIds
     * @param  array<int, int>  $taughtClassIds
     * @return EloquentCollection<int, ExamPackage>
     */
    public function packageOptions(
        array $schoolIds,
        bool $restrictedToTaught,
        array $taughtSubjectIds,
        array $taughtClassIds,
        int $academicYearId,
    ): EloquentCollection;

    /**
     * Get the class filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @param  array<int, int>  $taughtClassIds
     * @return EloquentCollection<int, SchoolClass>
     */
    public function classOptions(
        array $schoolIds,
        bool $restrictedToTaught,
        array $taughtClassIds,
        int $academicYearId,
    ): EloquentCollection;

    /**
     * Get the teacher name assigned to the schedule.
     */
    public function teacherName(ExamSchedule $examSchedule): ?string;

    /**
     * Get the class members of the schedule for the PDF report.
     *
     * @return EloquentCollection<int, ClassMember>
     */
    public function classMembersForSchedule(ExamSchedule $examSchedule): EloquentCollection;

    /**
     * Get the exam participants of the given students.
     *
     * @param  array<int, int>  $studentIds
     * @return EloquentCollection<int, ExamParticipant>
     */
    public function participantsForStudents(int $schoolId, int $academicYearId, array $studentIds): EloquentCollection;

    /**
     * Get the attempts of the given participants for the schedule.
     *
     * @param  array<int, int>  $participantIds
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForParticipants(int $scheduleId, array $participantIds): EloquentCollection;

    /**
     * Load the relations needed before authorizing a schedule.
     */
    public function loadForAuthorization(ExamSchedule $examSchedule): ExamSchedule;

    /**
     * Load the relations needed to review a participant attempt.
     */
    public function loadForAttemptReview(ExamSchedule $examSchedule): ExamSchedule;

    /**
     * Load the relations needed to review a participant attempt.
     */
    public function loadAttemptForReview(ExamAttempt $examAttempt): ExamAttempt;

    /**
     * Load the relations needed to export the schedule report.
     */
    public function loadForExport(ExamSchedule $examSchedule): ExamSchedule;

    /**
     * Load the relations needed to build the schedule report.
     */
    public function loadForReport(ExamSchedule $examSchedule): ExamSchedule;

    /**
     * Get the attempts for the schedule export.
     *
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForExport(ExamSchedule $examSchedule): EloquentCollection;

    /**
     * Get the attempts for the schedule report detail.
     *
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForReportDetail(ExamSchedule $examSchedule): EloquentCollection;

    /**
     * Get the active questions of the schedule question bank.
     *
     * @return EloquentCollection<int, Question>
     */
    public function questionBankQuestions(ExamSchedule $examSchedule): EloquentCollection;
}

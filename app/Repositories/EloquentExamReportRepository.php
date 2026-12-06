<?php

namespace App\Repositories;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Question;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectTeacher;
use App\Repositories\Contracts\ExamReportRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class EloquentExamReportRepository implements ExamReportRepositoryInterface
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
    ): EloquentCollection {
        $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
        $packageId = (int) ($filters['package_id'] ?? 0);
        $subjectId = (int) ($filters['subject_id'] ?? 0);
        $classId = (int) ($filters['class_id'] ?? 0);

        return ExamSchedule::query()
            ->with([
                'examPackage:id,name,code,school_id,academic_year_id,exam_type_id',
                'examPackage.academicYear:id,name',
                'subject:id,name',
                'schoolClass:id,name',
                'session:id,name',
                'room:id,name',
            ])
            ->whereHas('examPackage', fn (Builder $query) => $query->whereIn('school_id', $schoolIds))
            ->when($restrictedToTaught, fn (Builder $query) => $query
                ->whereIn('subject_id', $taughtSubjectIds)
                ->whereIn('class_id', $taughtClassIds))
            ->when($academicYearId > 0, fn (Builder $query) => $query
                ->whereHas('examPackage', fn (Builder $packageQuery) => $packageQuery
                    ->where('academic_year_id', $academicYearId)))
            ->when($packageId > 0, fn (Builder $query) => $query
                ->where('exam_package_id', $packageId))
            ->when($subjectId > 0, fn (Builder $query) => $query
                ->where('subject_id', $subjectId))
            ->when($classId > 0, fn (Builder $query) => $query
                ->where('class_id', $classId))
            ->orderByDesc('exam_date')
            ->orderByDesc('open_time')
            ->get();
    }

    /**
     * Get the attempts belonging to the given schedules.
     *
     * @param  Collection<int, int>  $scheduleIds
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForSchedules(Collection $scheduleIds): EloquentCollection
    {
        if ($scheduleIds->isEmpty()) {
            return new EloquentCollection;
        }

        return ExamAttempt::query()
            ->whereIn('exam_schedule_id', $scheduleIds)
            ->with(['participant.student'])
            ->get();
    }

    /**
     * Get the academic year filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, AcademicYear>
     */
    public function academicYearOptions(array $schoolIds): EloquentCollection
    {
        $academicYearIds = ExamPackage::query()
            ->whereIn('school_id', $schoolIds)
            ->distinct()
            ->pluck('academic_year_id');

        return AcademicYear::query()
            ->whereIn('id', $academicYearIds)
            ->orderByDesc('name')
            ->get(['id', 'name']);
    }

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
    ): EloquentCollection {
        $subjectIds = ExamSchedule::query()
            ->whereHas('examPackage', fn (Builder $query) => $query->whereIn('school_id', $schoolIds))
            ->when($restrictedToTaught, fn (Builder $query) => $query
                ->whereIn('subject_id', $taughtSubjectIds)
                ->whereIn('class_id', $taughtClassIds))
            ->distinct()
            ->pluck('subject_id');

        return Subject::query()
            ->whereIn('id', $subjectIds)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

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
    ): EloquentCollection {
        return ExamPackage::query()
            ->whereIn('school_id', $schoolIds)
            ->when($restrictedToTaught, fn (Builder $query) => $query
                ->whereHas('schedules', fn (Builder $scheduleQuery) => $scheduleQuery
                    ->whereIn('subject_id', $taughtSubjectIds)
                    ->whereIn('class_id', $taughtClassIds)))
            ->when($academicYearId > 0, fn (Builder $query) => $query
                ->where('academic_year_id', $academicYearId))
            ->orderByDesc('start_date')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
    }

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
    ): EloquentCollection {
        return SchoolClass::query()
            ->whereIn('school_id', $schoolIds)
            ->when($restrictedToTaught, fn (Builder $query) => $query->whereIn('id', $taughtClassIds))
            ->when($academicYearId > 0, fn (Builder $query) => $query
                ->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Get the teacher name assigned to the schedule.
     */
    public function teacherName(ExamSchedule $examSchedule): ?string
    {
        return SubjectTeacher::query()
            ->with('teacher:id,name')
            ->where('school_class_id', $examSchedule->class_id)
            ->where('academic_year_id', $examSchedule->examPackage->academic_year_id)
            ->where('subject_id', $examSchedule->subject_id)
            ->where('is_active', true)
            ->first()
            ?->teacher
            ?->name;
    }

    /**
     * Get the class members of the schedule for the PDF report.
     *
     * @return EloquentCollection<int, ClassMember>
     */
    public function classMembersForSchedule(ExamSchedule $examSchedule): EloquentCollection
    {
        return ClassMember::query()
            ->where('class_id', $examSchedule->class_id)
            ->where('academic_year_id', $examSchedule->examPackage->academic_year_id)
            ->with('student:id,name,nisn')
            ->get();
    }

    /**
     * Get the exam participants of the given students.
     *
     * @param  array<int, int>  $studentIds
     * @return EloquentCollection<int, ExamParticipant>
     */
    public function participantsForStudents(int $schoolId, int $academicYearId, array $studentIds): EloquentCollection
    {
        return ExamParticipant::query()
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('student_id', $studentIds)
            ->get();
    }

    /**
     * Get the attempts of the given participants for the schedule.
     *
     * @param  array<int, int>  $participantIds
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForParticipants(int $scheduleId, array $participantIds): EloquentCollection
    {
        return ExamAttempt::query()
            ->where('exam_schedule_id', $scheduleId)
            ->whereIn('exam_participant_id', $participantIds)
            ->with([
                'participant:id,student_id',
                'answers:id,exam_attempt_id,is_correct',
            ])
            ->get();
    }

    /**
     * Load the relations needed before authorizing a schedule.
     */
    public function loadForAuthorization(ExamSchedule $examSchedule): ExamSchedule
    {
        return $examSchedule->loadMissing('examPackage');
    }

    /**
     * Load the relations needed to review a participant attempt.
     */
    public function loadForAttemptReview(ExamSchedule $examSchedule): ExamSchedule
    {
        return $examSchedule->loadMissing([
            'examPackage:id,name,code,school_id,academic_year_id',
            'subject:id,name',
            'schoolClass:id,name',
        ]);
    }

    /**
     * Load the relations needed to review a participant attempt.
     */
    public function loadAttemptForReview(ExamAttempt $examAttempt): ExamAttempt
    {
        return $examAttempt->load([
            'participant.student',
            'answers.question.options',
            'answers.question.pairs',
            'answers.question.blanks',
        ]);
    }

    /**
     * Load the relations needed to export the schedule report.
     */
    public function loadForExport(ExamSchedule $examSchedule): ExamSchedule
    {
        return $examSchedule->loadMissing(['subject:id,name', 'schoolClass:id,name']);
    }

    /**
     * Load the relations needed to build the schedule report.
     */
    public function loadForReport(ExamSchedule $examSchedule): ExamSchedule
    {
        return $examSchedule->load([
            'examPackage:id,name,code,school_id,academic_year_id,exam_type_id',
            'examPackage.school:id,name',
            'examPackage.academicYear:id,name',
            'examPackage.examType:id,name',
            'subject:id,name',
            'schoolClass:id,name',
            'session:id,name',
            'room:id,name',
        ]);
    }

    /**
     * Get the attempts for the schedule export.
     *
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForExport(ExamSchedule $examSchedule): EloquentCollection
    {
        return ExamAttempt::query()
            ->where('exam_schedule_id', $examSchedule->id)
            ->with(['participant.student', 'answers:id,exam_attempt_id,is_correct'])
            ->orderBy('exam_participant_id')
            ->get();
    }

    /**
     * Get the attempts for the schedule report detail.
     *
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attemptsForReportDetail(ExamSchedule $examSchedule): EloquentCollection
    {
        return ExamAttempt::query()
            ->where('exam_schedule_id', $examSchedule->id)
            ->with(['participant.student', 'answers.question'])
            ->orderByDesc('submitted_at')
            ->get();
    }

    /**
     * Get the active questions of the schedule question bank.
     *
     * @return EloquentCollection<int, Question>
     */
    public function questionBankQuestions(ExamSchedule $examSchedule): EloquentCollection
    {
        if ($examSchedule->question_bank_id === null) {
            return new EloquentCollection;
        }

        $bank = $examSchedule->questionBank()
            ->with(['questions' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('number')
                ->with(['options'])])
            ->first();

        return $bank?->questions ?? new EloquentCollection;
    }
}

<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamAttendance;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use Illuminate\Database\Eloquent\Collection;

interface AttendanceRepositoryInterface
{
    /**
     * Get the exam schedules visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int}  $filters
     * @return Collection<int, ExamSchedule>
     */
    public function schedules(array $accessibleSchoolIds, array $filters = []): Collection;

    /**
     * Get the academic year that is currently active.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Get the class members that belong to the schedule class.
     *
     * @return Collection<int, ClassMember>
     */
    public function classMembersFor(ExamSchedule $schedule): Collection;

    /**
     * Get the attendance records of the given schedule.
     *
     * @return Collection<int, ExamAttendance>
     */
    public function attendancesFor(int $scheduleId): Collection;

    /**
     * Find the exam participant for the given schedule and student.
     */
    public function participantFor(ExamSchedule $schedule, int $studentId): ?ExamParticipant;

    /**
     * Find an exam schedule by its identifier or fail.
     */
    public function findScheduleOrFail(int $scheduleId): ExamSchedule;

    /**
     * Load the participant relation on the given attendance record.
     */
    public function loadParticipant(ExamAttendance $attendance): ExamAttendance;

    /**
     * Save the attendance records for the given schedule.
     *
     * @param  array<int, array{exam_participant_id: int|string, status: string}>  $records
     */
    public function saveAttendances(ExamSchedule $schedule, array $records): int;

    /**
     * Update an existing attendance record.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamAttendance $attendance, array $attributes): ExamAttendance;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable classes for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(array $accessibleSchoolIds, int $academicYearId = 0): Collection;

    /**
     * Get selectable sessions for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Session>
     */
    public function sessionOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable rooms for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Room>
     */
    public function roomOptions(array $accessibleSchoolIds): Collection;
}

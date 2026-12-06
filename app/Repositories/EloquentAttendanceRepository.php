<?php

namespace App\Repositories;

use App\Enums\ExamAttendanceStatus;
use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamAttendance;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentAttendanceRepository implements AttendanceRepositoryInterface
{
    /**
     * Get the exam schedules visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int}  $filters
     * @return Collection<int, ExamSchedule>
     */
    public function schedules(array $accessibleSchoolIds, array $filters = []): Collection
    {
        $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
        $classId = (int) ($filters['class_id'] ?? 0);
        $sessionId = (int) ($filters['session_id'] ?? 0);
        $roomId = (int) ($filters['room_id'] ?? 0);

        return ExamSchedule::query()
            ->with(['examPackage', 'subject', 'schoolClass', 'session', 'room'])
            ->whereHas('examPackage', fn (Builder $query) => $query->whereIn('school_id', $accessibleSchoolIds))
            ->when($academicYearId > 0, fn (Builder $query) => $query
                ->whereHas('examPackage', fn (Builder $packageQuery) => $packageQuery
                    ->where('academic_year_id', $academicYearId)))
            ->when($classId > 0, fn (Builder $query) => $query->where('class_id', $classId))
            ->when($sessionId > 0, fn (Builder $query) => $query->where('session_id', $sessionId))
            ->when($roomId > 0, fn (Builder $query) => $query->where('room_id', $roomId))
            ->orderBy('exam_date')
            ->orderBy('open_time')
            ->get();
    }

    /**
     * Get the academic year that is currently active.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::active();
    }

    /**
     * Get the class members that belong to the schedule class.
     *
     * @return Collection<int, ClassMember>
     */
    public function classMembersFor(ExamSchedule $schedule): Collection
    {
        return ClassMember::query()
            ->where('class_id', $schedule->class_id)
            ->where('academic_year_id', $schedule->examPackage->academic_year_id)
            ->with(['student:id,name,nisn', 'schoolClass:id,name'])
            ->orderBy('student_id')
            ->get();
    }

    /**
     * Get the attendance records of the given schedule.
     *
     * @return Collection<int, ExamAttendance>
     */
    public function attendancesFor(int $scheduleId): Collection
    {
        return ExamAttendance::query()
            ->where('exam_schedule_id', $scheduleId)
            ->get();
    }

    /**
     * Find the exam participant for the given schedule and student.
     */
    public function participantFor(ExamSchedule $schedule, int $studentId): ?ExamParticipant
    {
        return ExamParticipant::query()
            ->where('school_id', $schedule->examPackage->school_id)
            ->where('academic_year_id', $schedule->examPackage->academic_year_id)
            ->where('student_id', $studentId)
            ->first();
    }

    /**
     * Find an exam schedule by its identifier or fail.
     */
    public function findScheduleOrFail(int $scheduleId): ExamSchedule
    {
        return ExamSchedule::query()
            ->with('examPackage')
            ->findOrFail($scheduleId);
    }

    /**
     * Load the participant relation on the given attendance record.
     */
    public function loadParticipant(ExamAttendance $attendance): ExamAttendance
    {
        $attendance->load('participant');

        return $attendance;
    }

    /**
     * Save the attendance records for the given schedule.
     *
     * @param  array<int, array{exam_participant_id: int|string, status: string}>  $records
     */
    public function saveAttendances(ExamSchedule $schedule, array $records): int
    {
        return DB::transaction(function () use ($schedule, $records): int {
            $saved = 0;

            foreach ($records as $record) {
                $participantId = (int) $record['exam_participant_id'];
                $status = (string) $record['status'];
                $checkInTime = $status === ExamAttendanceStatus::Hadir->value ? now() : null;

                $existing = ExamAttendance::query()
                    ->where('exam_schedule_id', $schedule->id)
                    ->where('exam_participant_id', $participantId)
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'status' => $status,
                        'check_in_time' => $checkInTime,
                    ]);
                } else {
                    ExamAttendance::query()->create([
                        'exam_schedule_id' => $schedule->id,
                        'exam_participant_id' => $participantId,
                        'status' => $status,
                        'check_in_time' => $checkInTime,
                    ]);
                }

                $saved++;
            }

            return $saved;
        });
    }

    /**
     * Update an existing attendance record.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamAttendance $attendance, array $attributes): ExamAttendance
    {
        $attendance->update($attributes);

        return $attendance;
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
            ->get(['id', 'name']);
    }

    /**
     * Get selectable classes for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(array $accessibleSchoolIds, int $academicYearId = 0): Collection
    {
        return SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->orderBy('name')
            ->get(['id', 'school_id', 'academic_year_id', 'code', 'name']);
    }

    /**
     * Get selectable sessions for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Session>
     */
    public function sessionOptions(array $accessibleSchoolIds): Collection
    {
        return Session::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->orderBy('start_time')
            ->get(['id', 'school_id', 'code', 'name', 'start_time', 'end_time', 'is_active']);
    }

    /**
     * Get selectable rooms for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Room>
     */
    public function roomOptions(array $accessibleSchoolIds): Collection
    {
        return Room::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->orderBy('name')
            ->get(['id', 'school_id', 'code', 'name', 'capacity', 'is_active']);
    }
}

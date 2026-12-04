<?php

namespace App\Repositories;

use App\Models\ExamPackage;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\Session;
use App\Repositories\Contracts\ExamScheduleRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentExamScheduleRepository implements ExamScheduleRepositoryInterface
{
    /**
     * Create a new schedule for the given exam package.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForPackage(ExamPackage $examPackage, array $attributes): ExamSchedule
    {
        return DB::transaction(
            fn (): ExamSchedule => $examPackage->schedules()->create($attributes)
        );
    }

    /**
     * Update an existing exam schedule.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamSchedule $examSchedule, array $attributes): ExamSchedule
    {
        $examSchedule->update($attributes);

        return $examSchedule;
    }

    /**
     * Delete an exam schedule.
     */
    public function delete(ExamSchedule $examSchedule): bool
    {
        return (bool) $examSchedule->delete();
    }

    /**
     * Set the session and room for the selected schedules of the package.
     *
     * @param  array<int, int>  $scheduleIds
     */
    public function bulkAssign(ExamPackage $examPackage, array $scheduleIds, ?int $sessionId, ?int $roomId): int
    {
        $attributes = [];

        if ($sessionId !== null) {
            $attributes['session_id'] = $sessionId;
        }

        if ($roomId !== null) {
            $attributes['room_id'] = $roomId;
        }

        if ($attributes === []) {
            return 0;
        }

        return DB::transaction(
            fn (): int => ExamSchedule::query()
                ->where('exam_package_id', $examPackage->id)
                ->whereIn('id', $scheduleIds)
                ->update($attributes)
        );
    }

    /**
     * Find a session that belongs to the given school.
     */
    public function findSessionForSchool(int $sessionId, int $schoolId): ?Session
    {
        return Session::query()
            ->whereKey($sessionId)
            ->where('school_id', $schoolId)
            ->first();
    }

    /**
     * Find a room that belongs to the given school.
     */
    public function findRoomForSchool(int $roomId, int $schoolId): ?Room
    {
        return Room::query()
            ->whereKey($roomId)
            ->where('school_id', $schoolId)
            ->first();
    }

    /**
     * Load the relations needed to print the attendance list.
     */
    public function loadForPrint(ExamSchedule $examSchedule): ExamSchedule
    {
        return $examSchedule->load([
            'examPackage.school',
            'examPackage.academicYear',
            'examPackage.examType',
            'subject',
            'schoolClass',
            'session',
            'room',
        ]);
    }

    /**
     * Get the exam participants that belong to the schedule session and room.
     *
     * @return Collection<int, ExamParticipant>
     */
    public function participantsForPrint(ExamSchedule $examSchedule): Collection
    {
        return ExamParticipant::query()
            ->where('school_id', $examSchedule->examPackage->school_id)
            ->where('room_id', $examSchedule->room_id)
            ->where('session_id', $examSchedule->session_id)
            ->whereHas('student.classMembers', function ($query) use ($examSchedule): void {
                $query
                    ->where('class_id', $examSchedule->class_id)
                    ->where('academic_year_id', $examSchedule->examPackage->academic_year_id);
            })
            ->with('student')
            ->orderBy('participant_number')
            ->get();
    }
}

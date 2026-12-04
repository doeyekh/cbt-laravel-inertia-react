<?php

namespace App\Repositories\Contracts;

use App\Models\ExamPackage;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\Session;
use Illuminate\Database\Eloquent\Collection;

interface ExamScheduleRepositoryInterface
{
    /**
     * Create a new schedule for the given exam package.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForPackage(ExamPackage $examPackage, array $attributes): ExamSchedule;

    /**
     * Update an existing exam schedule.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamSchedule $examSchedule, array $attributes): ExamSchedule;

    /**
     * Delete an exam schedule.
     */
    public function delete(ExamSchedule $examSchedule): bool;

    /**
     * Set the session and room for the selected schedules of the package.
     *
     * @param  array<int, int>  $scheduleIds
     */
    public function bulkAssign(ExamPackage $examPackage, array $scheduleIds, ?int $sessionId, ?int $roomId): int;

    /**
     * Find a session that belongs to the given school.
     */
    public function findSessionForSchool(int $sessionId, int $schoolId): ?Session;

    /**
     * Find a room that belongs to the given school.
     */
    public function findRoomForSchool(int $roomId, int $schoolId): ?Room;

    /**
     * Load the relations needed to print the attendance list.
     */
    public function loadForPrint(ExamSchedule $examSchedule): ExamSchedule;

    /**
     * Get the exam participants that belong to the schedule session and room.
     *
     * @return Collection<int, ExamParticipant>
     */
    public function participantsForPrint(ExamSchedule $examSchedule): Collection;
}

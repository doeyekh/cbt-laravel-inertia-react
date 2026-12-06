<?php

namespace App\Repositories\Contracts;

use App\Models\ExamAttempt;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

interface PageRepositoryInterface
{
    /**
     * Get the dashboard statistics and upcoming schedules.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{participant_count: int, active_room_count: int, today_schedule_count: int, active_attempt_count: int, upcoming_schedules: Collection<int, ExamSchedule>}
     */
    public function dashboard(array $accessibleSchoolIds, Carbon $now): array;

    /**
     * Get the schedules that are currently open for monitoring.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, ExamSchedule>
     */
    public function monitoringSchedules(array $accessibleSchoolIds, Carbon $now): Collection;

    /**
     * Count the active questions of the given question bank.
     */
    public function activeQuestionCount(int $questionBankId): int;

    /**
     * Get the participants scheduled for the given schedule.
     *
     * @return Collection<int, ExamParticipant>
     */
    public function scheduledParticipants(ExamSchedule $schedule, int $schoolId, int $academicYearId): Collection;

    /**
     * Get the attempts of the given schedule keyed by participant identifier.
     *
     * @param  array<int, int>  $participantIds
     * @return Collection<int, ExamAttempt>
     */
    public function attemptsForSchedule(int $scheduleId, array $participantIds): Collection;
}

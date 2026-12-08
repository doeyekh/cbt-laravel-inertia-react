<?php

namespace App\Repositories;

use App\Enums\ExamAttemptStatus;
use App\Enums\ExamPackageStatus;
use App\Enums\ExamScheduleStatus;
use App\Models\ExamAttempt;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Question;
use App\Models\Room;
use App\Repositories\Contracts\PageRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class EloquentPageRepository implements PageRepositoryInterface
{
    /**
     * Get the dashboard statistics and upcoming schedules.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{participant_count: int, active_room_count: int, today_schedule_count: int, active_attempt_count: int, upcoming_schedules: Collection<int, ExamSchedule>}
     */
    public function dashboard(array $accessibleSchoolIds, Carbon $now): array
    {
        $activeScheduleQuery = $this->activeScheduleQuery($accessibleSchoolIds);

        $todayScheduleCount = (clone $activeScheduleQuery)
            ->whereDate('exam_date', $now->toDateString())
            ->count();

        $activeScheduleIds = (clone $activeScheduleQuery)
            ->whereDate('exam_date', $now->toDateString())
            ->whereTime('open_time', '<=', $now->format('H:i:s'))
            ->whereTime('close_time', '>=', $now->format('H:i:s'))
            ->pluck('id');

        $upcomingSchedules = (clone $activeScheduleQuery)
            ->where(function (Builder $query) use ($now): void {
                $query
                    ->whereDate('exam_date', '>', $now->toDateString())
                    ->orWhere(function (Builder $todayQuery) use ($now): void {
                        $todayQuery
                            ->whereDate('exam_date', $now->toDateString())
                            ->whereTime('close_time', '>=', $now->format('H:i:s'));
                    });
            })
            ->with([
                'examPackage:id,name,code',
                'subject:id,name',
                'schoolClass:id,name',
            ])
            ->orderBy('exam_date')
            ->orderBy('open_time')
            ->limit(5)
            ->get();

        return [
            'participant_count' => ExamParticipant::query()
                ->whereIn('school_id', $accessibleSchoolIds)
                ->distinct()
                ->count('student_id'),
            'active_room_count' => Room::query()
                ->whereIn('school_id', $accessibleSchoolIds)
                ->where('is_active', true)
                ->count(),
            'today_schedule_count' => $todayScheduleCount,
            'active_attempt_count' => ExamAttempt::query()
                ->whereIn('exam_schedule_id', $activeScheduleIds)
                ->where('status', ExamAttemptStatus::InProgress)
                ->count(),
            'upcoming_schedules' => $upcomingSchedules,
        ];
    }

    /**
     * Get the schedules that are currently open for monitoring.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array<int, int>|null  $roomIds
     * @return Collection<int, ExamSchedule>
     */
    public function monitoringSchedules(array $accessibleSchoolIds, Carbon $now, ?array $roomIds = null): Collection
    {
        return ExamSchedule::query()
            ->where('status', ExamScheduleStatus::Aktif->value)
            ->whereDate('exam_date', $now->toDateString())
            ->whereTime('open_time', '<=', $now->format('H:i:s'))
            ->whereTime('close_time', '>=', $now->format('H:i:s'))
            ->when($roomIds !== null, fn (Builder $query) => $query->whereIn('room_id', $roomIds))
            ->whereHas('examPackage', fn (Builder $query) => $query
                ->where('status', ExamPackageStatus::Aktif->value)
                ->whereIn('school_id', $accessibleSchoolIds))
            ->with(['examPackage', 'schoolClass', 'subject'])
            ->get();
    }

    /**
     * Get today's schedules used by the monitoring control panel.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array<int, int>|null  $roomIds
     * @return Collection<int, ExamSchedule>
     */
    public function monitoringScheduleControls(array $accessibleSchoolIds, Carbon $now, ?array $roomIds = null): Collection
    {
        return ExamSchedule::query()
            ->whereDate('exam_date', $now->toDateString())
            ->when($roomIds !== null, fn (Builder $query) => $query->whereIn('room_id', $roomIds))
            ->whereHas('examPackage', fn (Builder $query) => $query
                ->whereIn('school_id', $accessibleSchoolIds))
            ->with(['examPackage', 'schoolClass', 'subject', 'room'])
            ->orderBy('open_time')
            ->get();
    }

    /**
     * Count the active questions of the given question bank.
     */
    public function activeQuestionCount(int $questionBankId): int
    {
        return Question::query()
            ->where('question_bank_id', $questionBankId)
            ->where('is_active', true)
            ->count();
    }

    /**
     * Get the participants scheduled for the given schedule.
     *
     * @param  array<int, int>|null  $roomIds
     * @return Collection<int, ExamParticipant>
     */
    public function scheduledParticipants(
        ExamSchedule $schedule,
        int $schoolId,
        int $academicYearId,
        ?array $roomIds = null,
    ): Collection {
        return ExamParticipant::query()
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->when($roomIds !== null, fn (Builder $query) => $query->whereIn('room_id', $roomIds))
            ->whereHas('student.classMembers', fn (Builder $query) => $query
                ->where('class_id', $schedule->class_id)
                ->where('academic_year_id', $academicYearId))
            ->with(['student', 'room'])
            ->get();
    }

    /**
     * Get the attempts of the given schedule keyed by participant identifier.
     *
     * @param  array<int, int>  $participantIds
     * @return Collection<int, ExamAttempt>
     */
    public function attemptsForSchedule(int $scheduleId, array $participantIds): Collection
    {
        return ExamAttempt::query()
            ->where('exam_schedule_id', $scheduleId)
            ->whereIn('exam_participant_id', $participantIds)
            ->with(['answers.question'])
            ->get()
            ->keyBy('exam_participant_id');
    }

    /**
     * Build the base query for schedules that are currently active.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     */
    private function activeScheduleQuery(array $accessibleSchoolIds): Builder
    {
        return ExamSchedule::query()
            ->where('status', ExamScheduleStatus::Aktif)
            ->whereHas('examPackage', fn (Builder $query) => $query
                ->where('status', ExamPackageStatus::Aktif)
                ->whereIn('school_id', $accessibleSchoolIds));
    }
}

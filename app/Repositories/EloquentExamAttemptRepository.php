<?php

namespace App\Repositories;

use App\Enums\ExamAttemptStatus;
use App\Models\ExamAttempt;
use App\Repositories\Contracts\ExamAttemptRepositoryInterface;
use Illuminate\Support\Facades\DB;

class EloquentExamAttemptRepository implements ExamAttemptRepositoryInterface
{
    /**
     * Extend the time of an in-progress attempt.
     *
     * Returns null when the attempt is no longer in progress.
     */
    public function extendTime(int $attemptId, int $minutes): ?ExamAttempt
    {
        return DB::transaction(function () use ($attemptId, $minutes): ?ExamAttempt {
            $attempt = $this->lockOrFail($attemptId);

            if ($attempt->status !== ExamAttemptStatus::InProgress) {
                return null;
            }

            $this->extendDeadline($attempt, $minutes);

            return $attempt;
        });
    }

    /**
     * Reopen a finished attempt while keeping its answers.
     *
     * Returns null when the attempt is still in progress.
     */
    public function unlock(int $attemptId, int $minutes): ?ExamAttempt
    {
        return DB::transaction(function () use ($attemptId, $minutes): ?ExamAttempt {
            $attempt = $this->lockOrFail($attemptId);

            if ($attempt->status === ExamAttemptStatus::InProgress) {
                return null;
            }

            $this->extendDeadline($attempt, $minutes);
            $attempt->forceFill([
                'status' => ExamAttemptStatus::InProgress,
                'submitted_at' => null,
                'score' => null,
                'graded_at' => null,
                'graded_by' => null,
            ])->save();
            $attempt->answers()->update([
                'is_correct' => null,
                'score_awarded' => null,
            ]);

            return $attempt;
        });
    }

    /**
     * Reset the attempt by deleting its answers and the attempt itself.
     */
    public function reset(int $attemptId): void
    {
        DB::transaction(function () use ($attemptId): void {
            $attempt = $this->lockOrFail($attemptId);

            $attempt->answers()->delete();
            $attempt->delete();
        });
    }

    /**
     * Lock the attempt row for update or fail.
     */
    private function lockOrFail(int $attemptId): ExamAttempt
    {
        return ExamAttempt::query()
            ->lockForUpdate()
            ->findOrFail($attemptId);
    }

    /**
     * Extend the deadline and duration of the given attempt.
     */
    private function extendDeadline(ExamAttempt $attempt, int $minutes): void
    {
        $now = now();
        $deadline = $attempt->resolveDeadline();

        if ($deadline->lt($now)) {
            $deadline = $now;
        }

        $extendedDeadline = $deadline->addMinutes($minutes);
        $startedAt = $attempt->started_at ?? $attempt->created_at ?? $now;
        $requiredDurationMinutes = (int) ceil(
            max(0, $extendedDeadline->getTimestamp() - $startedAt->getTimestamp()) / 60,
        );

        $attempt->forceFill([
            'deadline_at' => $extendedDeadline,
            'duration_minutes' => max(
                (int) $attempt->duration_minutes + $minutes,
                $requiredDurationMinutes,
            ),
        ])->save();
    }
}

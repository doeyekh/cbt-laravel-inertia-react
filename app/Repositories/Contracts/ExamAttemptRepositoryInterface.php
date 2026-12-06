<?php

namespace App\Repositories\Contracts;

use App\Models\ExamAttempt;

interface ExamAttemptRepositoryInterface
{
    /**
     * Extend the time of an in-progress attempt.
     *
     * Returns null when the attempt is no longer in progress.
     */
    public function extendTime(int $attemptId, int $minutes): ?ExamAttempt;

    /**
     * Reopen a finished attempt while keeping its answers.
     *
     * Returns null when the attempt is still in progress.
     */
    public function unlock(int $attemptId, int $minutes): ?ExamAttempt;

    /**
     * Reset the attempt by deleting its answers and the attempt itself.
     */
    public function reset(int $attemptId): void;
}

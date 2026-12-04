<?php

namespace App\Repositories\Contracts;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionBank;
use Illuminate\Database\Eloquent\Collection;

interface QuestionRepositoryInterface
{
    /**
     * Load the relations needed to present the given question bank.
     */
    public function loadBankContext(QuestionBank $questionBank): QuestionBank;

    /**
     * Get the questions of the given type with their answers.
     *
     * @return Collection<int, Question>
     */
    public function forType(QuestionBank $questionBank, QuestionType $type): Collection;

    /**
     * Get every question of the given bank with its answers.
     *
     * @return Collection<int, Question>
     */
    public function allWithAnswers(QuestionBank $questionBank): Collection;

    /**
     * Get every question of the given bank together with its options.
     *
     * @return Collection<int, Question>
     */
    public function allWithOptions(QuestionBank $questionBank): Collection;

    /**
     * Get the number of questions of each type in the given bank.
     *
     * @return array<string, int>
     */
    public function countsByType(QuestionBank $questionBank): array;

    /**
     * Create a new question.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Question;

    /**
     * Update an existing question.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Question $question, array $attributes): bool;

    /**
     * Delete a question.
     */
    public function delete(Question $question): bool;
}

<?php

namespace App\Repositories;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Repositories\Contracts\QuestionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class EloquentQuestionRepository implements QuestionRepositoryInterface
{
    /**
     * Load the relations needed to present the given question bank.
     */
    public function loadBankContext(QuestionBank $questionBank): QuestionBank
    {
        return $questionBank->load(['school', 'subject', 'examType', 'academicYear', 'classes']);
    }

    /**
     * Get the questions of the given type with their answers.
     *
     * @return Collection<int, Question>
     */
    public function forType(QuestionBank $questionBank, QuestionType $type): Collection
    {
        return $questionBank->questions()
            ->where('type', $type->value)
            ->with($this->answerRelations())
            ->orderBy('number')
            ->get();
    }

    /**
     * Get every question of the given bank with its answers.
     *
     * @return Collection<int, Question>
     */
    public function allWithAnswers(QuestionBank $questionBank): Collection
    {
        return $questionBank->questions()
            ->with($this->answerRelations())
            ->orderBy('number')
            ->get();
    }

    /**
     * Get every question of the given bank together with its options.
     *
     * @return Collection<int, Question>
     */
    public function allWithOptions(QuestionBank $questionBank): Collection
    {
        return $questionBank->questions()
            ->with('options')
            ->get();
    }

    /**
     * Get the number of questions of each type in the given bank.
     *
     * @return array<string, int>
     */
    public function countsByType(QuestionBank $questionBank): array
    {
        $counts = $questionBank->questions()
            ->selectRaw('type, COUNT(*) AS aggregate')
            ->groupBy('type')
            ->pluck('aggregate', 'type');

        $result = [];

        foreach (QuestionType::cases() as $type) {
            $result[$type->value] = (int) ($counts[$type->value] ?? 0);
        }

        return $result;
    }

    /**
     * Create a new question.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Question
    {
        return Question::query()->create($attributes);
    }

    /**
     * Update an existing question.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Question $question, array $attributes): bool
    {
        return $question->update($attributes);
    }

    /**
     * Delete a question.
     */
    public function delete(Question $question): bool
    {
        return (bool) $question->delete();
    }

    /**
     * Get the relations that hold the answers of a question.
     *
     * @return array<string, callable>
     */
    private function answerRelations(): array
    {
        return [
            'options' => fn ($query) => $query->orderBy('order'),
            'pairs' => fn ($query) => $query->orderBy('order'),
            'blanks' => fn ($query) => $query->orderBy('order'),
        ];
    }
}

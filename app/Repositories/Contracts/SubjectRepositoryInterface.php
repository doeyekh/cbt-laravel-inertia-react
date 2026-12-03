<?php

namespace App\Repositories\Contracts;

use App\Models\Subject;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SubjectRepositoryInterface
{
    /**
     * Get a paginated listing of subjects filtered by code or name.
     */
    public function paginate(string $search = '', int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the subject statistics.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(): array;

    /**
     * Get the first subject that is currently active.
     */
    public function active(): ?Subject;

    /**
     * Create a new subject.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Subject;

    /**
     * Update an existing subject.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Subject $subject, array $attributes): Subject;

    /**
     * Delete a subject.
     */
    public function delete(Subject $subject): bool;

    /**
     * Get the subjects with the given identifiers and lock them for update.
     *
     * @param  array<int, int>  $subjectIds
     * @return Collection<int, Subject>
     */
    public function lockByIds(array $subjectIds): Collection;
}

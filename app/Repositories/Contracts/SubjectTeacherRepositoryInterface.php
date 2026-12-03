<?php

namespace App\Repositories\Contracts;

use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectTeacher;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SubjectTeacherRepositoryInterface
{
    /**
     * Get a paginated listing of the subject teachers of the given class.
     */
    public function paginateFor(SchoolClass $schoolClass, string $search = '', int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the subject teacher statistics for the given class.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(SchoolClass $schoolClass): array;

    /**
     * Get the active subjects that can be assigned.
     *
     * @return Collection<int, Subject>
     */
    public function subjectOptions(): Collection;

    /**
     * Get the active teachers that can be assigned.
     *
     * @return Collection<int, User>
     */
    public function teacherOptions(): Collection;

    /**
     * Load the relations needed to present the given class.
     */
    public function loadClassContext(SchoolClass $schoolClass): SchoolClass;

    /**
     * Create a new subject teacher assignment.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SubjectTeacher;

    /**
     * Update an existing subject teacher assignment.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(SubjectTeacher $subjectTeacher, array $attributes): SubjectTeacher;

    /**
     * Delete a subject teacher assignment.
     */
    public function delete(SubjectTeacher $subjectTeacher): bool;
}

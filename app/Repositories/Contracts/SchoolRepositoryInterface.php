<?php

namespace App\Repositories\Contracts;

use App\Models\School;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SchoolRepositoryInterface
{
    /**
     * Get a paginated listing of schools visible to the given user.
     */
    public function paginate(User $user, string $search = '', int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the school statistics visible to the given user.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(User $user): array;

    /**
     * Get the teacher options that can be assigned to a school.
     *
     * @return array<int, array{id: int, name: string, username: string}>
     */
    public function teacherOptions(User $user): array;

    /**
     * Create a new school.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): School;

    /**
     * Update an existing school.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(School $school, array $attributes): School;

    /**
     * Delete a school.
     */
    public function delete(School $school): bool;
}

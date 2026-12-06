<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    /**
     * Get a paginated listing of users filtered by name, username, or email.
     *
     * @param  array{search?: string}  $filters
     */
    public function paginate(array $filters = [], int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the user statistics.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(): array;

    /**
     * Find a user by its identifier or fail.
     */
    public function findOrFail(int $userId): User;

    /**
     * Create a new user.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * Update an existing user.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;

    /**
     * Delete a user (soft delete).
     */
    public function delete(User $user): bool;
}

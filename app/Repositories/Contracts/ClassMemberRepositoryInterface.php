<?php

namespace App\Repositories\Contracts;

use App\Models\ClassMember;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ClassMemberRepositoryInterface
{
    /**
     * Get a paginated listing of the members of the given class.
     */
    public function paginateFor(SchoolClass $schoolClass, string $search = '', int $perPage = 10): LengthAwarePaginator;

    /**
     * Get the member statistics for the given class.
     *
     * @return array{total: int, male: int, female: int}
     */
    public function statsFor(SchoolClass $schoolClass): array;

    /**
     * Get the students that can be added to the given class.
     *
     * @return Collection<int, Student>
     */
    public function availableStudents(SchoolClass $schoolClass, string $search = '', int $limit = 50): Collection;

    /**
     * Load the relations needed to present the given class.
     */
    public function loadClassContext(SchoolClass $schoolClass): SchoolClass;

    /**
     * Create a new class member.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): ClassMember;

    /**
     * Add multiple students to the given class in a single transaction.
     *
     * @param  array<int, int>  $studentIds
     */
    public function createMany(SchoolClass $schoolClass, array $studentIds): int;

    /**
     * Delete a class member.
     */
    public function delete(ClassMember $classMember): bool;
}

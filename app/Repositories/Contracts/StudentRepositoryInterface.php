<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface StudentRepositoryInterface
{
    /**
     * Get a paginated listing of students visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, class_id?: int, gender?: string|null, status?: string|null, scope?: string}  $filters
     */
    public function paginate(array $accessibleSchoolIds, bool $isAdministrator, array $filters = [], int $activeAcademicYearId = 0, int $perPage = 10): LengthAwarePaginator;

    /**
     * Get the student statistics for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, class_id?: int, gender?: string|null, status?: string|null}  $filters
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, bool $isAdministrator, array $filters = []): array;

    /**
     * Mark the active registrations of the selected students as graduated.
     *
     * @param  array<int, int>  $studentIds
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function graduateRegistrations(array $studentIds, bool $isAdministrator, array $accessibleSchoolIds, ?int $exitAcademicYearId): int;

    /**
     * Resolve the active academic year id, falling back to the latest one.
     */
    public function activeAcademicYearId(): int;

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Get the selectable academic year options.
     *
     * @return Collection<int, AcademicYear>
     */
    public function academicYearOptions(): Collection;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable classes for the given academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(array $accessibleSchoolIds, int $academicYearId): Collection;

    /**
     * Create a student together with its first registration.
     *
     * @param  array<string, mixed>  $studentAttributes
     * @param  array<string, mixed>  $registrationAttributes
     */
    public function createWithRegistration(array $studentAttributes, array $registrationAttributes): Student;

    /**
     * Update an existing student.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Student $student, array $attributes): Student;

    /**
     * Delete a student (soft delete).
     */
    public function delete(Student $student): bool;

    /**
     * Determine whether the student still has an active registration.
     */
    public function hasActiveRegistration(Student $student): bool;

    /**
     * Determine whether the student is still a member of a class.
     */
    public function hasClassMembers(Student $student): bool;

    /**
     * Determine whether the student has a registration in the given schools.
     *
     * @param  array<int, int>  $schoolIds
     */
    public function hasRegistrationInSchools(Student $student, array $schoolIds): bool;
}

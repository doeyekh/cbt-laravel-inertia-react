<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentRegistration;
use Illuminate\Database\Eloquent\Collection;

interface StudentRegistrationRepositoryInterface
{
    /**
     * Get the school registrations of the given student.
     *
     * @return Collection<int, StudentRegistration>
     */
    public function forStudent(Student $student): Collection;

    /**
     * Search existing students that can be registered at the given school.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Student>
     */
    public function availableStudents(array $accessibleSchoolIds, bool $isAdministrator, int $schoolId, string $search): Collection;

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Create a new registration for the student.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForStudent(Student $student, array $attributes, bool $deactivateOthers = false): StudentRegistration;

    /**
     * Update an existing registration.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateForStudent(StudentRegistration $registration, array $attributes, bool $deactivateOthers = false): StudentRegistration;

    /**
     * Delete a registration.
     */
    public function delete(StudentRegistration $registration): bool;

    /**
     * Determine whether the student is still a class member in the given school.
     */
    public function hasClassMemberInSchool(Student $student, int $schoolId): bool;

    /**
     * Determine whether the student has a registration in the given schools.
     *
     * @param  array<int, int>  $schoolIds
     */
    public function hasRegistrationInSchools(Student $student, array $schoolIds): bool;

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get the selectable academic year options.
     *
     * @return Collection<int, AcademicYear>
     */
    public function academicYearOptions(): Collection;
}

<?php

namespace App\Repositories\Contracts;

use App\Enums\AcademicYearSemester;
use App\Models\AcademicYear;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AcademicYearRepositoryInterface
{
    /**
     * Get a paginated listing of academic years filtered by name or code.
     */
    public function paginate(string $search = '', int $perPage = 5): LengthAwarePaginator;

    /**
     * Get the academic year that is currently active.
     */
    public function active(): ?AcademicYear;

    /**
     * Get the academic year statistics.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(): array;

    /**
     * Create a new academic year.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): AcademicYear;

    /**
     * Update an existing academic year.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(AcademicYear $academicYear, array $attributes): AcademicYear;

    /**
     * Delete an academic year.
     */
    public function delete(AcademicYear $academicYear): bool;

    /**
     * Find the academic year for the given period or create it when missing.
     */
    public function firstOrCreateForPeriod(string $name, AcademicYearSemester $semester): AcademicYear;
}

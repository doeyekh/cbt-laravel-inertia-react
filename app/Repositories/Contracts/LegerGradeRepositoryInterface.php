<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

interface LegerGradeRepositoryInterface
{
    /**
     * Get the identifiers of every school.
     *
     * @return array<int, int>
     */
    public function allSchoolIds(): array;

    /**
     * Get the schools included in the leger report.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, School>
     */
    public function schools(array $schoolIds, ?int $schoolId): EloquentCollection;

    /**
     * Get the academic year filter options.
     *
     * @return EloquentCollection<int, AcademicYear>
     */
    public function academicYears(): EloquentCollection;

    /**
     * Get the class filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, SchoolClass>
     */
    public function classes(array $schoolIds, ?int $schoolId): EloquentCollection;

    /**
     * Get the subject filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, Subject>
     */
    public function subjects(array $schoolIds, ?int $schoolId): EloquentCollection;

    /**
     * Get the exam type filter options.
     *
     * @param  array<int, int>  $schoolIds
     * @return EloquentCollection<int, ExamType>
     */
    public function examTypes(array $schoolIds, ?int $schoolId): EloquentCollection;

    /**
     * Get the scored attempts matching the leger filters.
     *
     * @param  array<int, int>  $schoolIds
     * @param  array{school_id?: int|null, academic_year_id?: int|null, class_id?: int|null, subject_id?: int|null, exam_type_id?: int|null, search?: string}  $filters
     * @return EloquentCollection<int, ExamAttempt>
     */
    public function attempts(array $schoolIds, array $filters, bool $hasRequiredFilters): EloquentCollection;
}

<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamParticipant;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Models\Subject;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface NominalListRepositoryInterface
{
    /**
     * Get a paginated listing of class members for the nominal list.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, search?: string}  $filters
     */
    public function paginateClassMembers(array $accessibleSchoolIds, array $filters, int $perPage = 25): LengthAwarePaginator;

    /**
     * Get the class members for the nominal list export.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, search?: string}  $filters
     * @return Collection<int, ClassMember>
     */
    public function classMembers(array $accessibleSchoolIds, array $filters): Collection;

    /**
     * Find the exam participant of the given student for the academic year.
     */
    public function participantFor(int $academicYearId, int $studentId): ?ExamParticipant;

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Get the filter option lists for the nominal list.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{subjects: Collection<int, Subject>, classes: Collection<int, SchoolClass>, schools: Collection<int, School>, sessions: Collection<int, Session>, rooms: Collection<int, Room>}
     */
    public function filterOptions(array $accessibleSchoolIds, int $academicYearId): array;
}

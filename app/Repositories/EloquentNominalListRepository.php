<?php

namespace App\Repositories;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Models\Subject;
use App\Repositories\Contracts\NominalListRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentNominalListRepository implements NominalListRepositoryInterface
{
    /**
     * Get a paginated listing of class members for the nominal list.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, search?: string}  $filters
     */
    public function paginateClassMembers(array $accessibleSchoolIds, array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->queryClassMembers($accessibleSchoolIds, $filters)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the class members for the nominal list export.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, search?: string}  $filters
     * @return Collection<int, ClassMember>
     */
    public function classMembers(array $accessibleSchoolIds, array $filters): Collection
    {
        return $this->queryClassMembers($accessibleSchoolIds, $filters)->get();
    }

    /**
     * Find the exam participant of the given student for the academic year.
     */
    public function participantFor(int $academicYearId, int $studentId): ?ExamParticipant
    {
        return ExamParticipant::query()
            ->with(['session:id,name', 'room:id,name'])
            ->where('academic_year_id', $academicYearId)
            ->where('student_id', $studentId)
            ->first();
    }

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::active();
    }

    /**
     * Get the filter option lists for the nominal list.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{subjects: Collection<int, Subject>, classes: Collection<int, SchoolClass>, schools: Collection<int, School>, sessions: Collection<int, Session>, rooms: Collection<int, Room>}
     */
    public function filterOptions(array $accessibleSchoolIds, int $academicYearId): array
    {
        $subjectIds = ExamSchedule::query()
            ->whereHas('examPackage', fn (Builder $query) => $query->whereIn('school_id', $accessibleSchoolIds))
            ->distinct()
            ->pluck('subject_id');

        return [
            'subjects' => Subject::query()
                ->whereIn('id', $subjectIds)
                ->orderBy('name')
                ->get(['id', 'name']),
            'classes' => SchoolClass::query()
                ->whereIn('school_id', $accessibleSchoolIds)
                ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
                ->orderBy('name')
                ->get(['id', 'school_id', 'academic_year_id', 'code', 'name']),
            'schools' => School::query()
                ->whereIn('id', $accessibleSchoolIds)
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->get(['id', 'name']),
            'sessions' => Session::query()
                ->whereIn('school_id', $accessibleSchoolIds)
                ->orderBy('start_time')
                ->get(['id', 'school_id', 'code', 'name', 'start_time', 'end_time', 'is_active']),
            'rooms' => Room::query()
                ->whereIn('school_id', $accessibleSchoolIds)
                ->orderBy('name')
                ->get(['id', 'school_id', 'code', 'name', 'capacity', 'is_active']),
        ];
    }

    /**
     * Build the class member query for the nominal list.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{academic_year_id?: int, class_id?: int, search?: string}  $filters
     */
    private function queryClassMembers(array $accessibleSchoolIds, array $filters): Builder
    {
        $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
        $classId = (int) ($filters['class_id'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));

        return ClassMember::query()
            ->whereHas('schoolClass', fn (Builder $query) => $query->whereIn('school_id', $accessibleSchoolIds))
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->when($classId > 0, fn (Builder $query) => $query->where('class_id', $classId))
            ->when($search !== '', fn (Builder $query) => $query->whereHas('student', function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            }))
            ->with([
                'student:id,name,nisn',
                'schoolClass:id,name',
            ])
            ->orderBy('student_id');
    }
}

<?php

namespace App\Repositories;

use App\Enums\RegistrationStatus;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentRegistration;
use App\Repositories\Contracts\StudentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentStudentRepository implements StudentRepositoryInterface
{
    /**
     * Get a paginated listing of students visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, class_id?: int, gender?: string|null, status?: string|null, scope?: string}  $filters
     */
    public function paginate(array $accessibleSchoolIds, bool $isAdministrator, array $filters = [], int $activeAcademicYearId = 0, int $perPage = 10): LengthAwarePaginator
    {
        $scope = (string) ($filters['scope'] ?? 'all');

        return $this->queryVisibleTo($accessibleSchoolIds, $isAdministrator, $filters)
            ->when($scope === 'active', function (Builder $query): void {
                $query->whereHas('registrations', function (Builder $query): void {
                    $query->where('status', RegistrationStatus::Aktif->value);
                });
            })
            ->when($scope === 'alumni', function (Builder $query): void {
                $query->whereDoesntHave('registrations', function (Builder $query): void {
                    $query->where('status', RegistrationStatus::Aktif->value);
                });
            })
            ->with([
                'registrations' => fn ($query) => $query
                    ->with([
                        'school:id,name,code',
                        'entryAcademicYear:id,code,name',
                        'exitAcademicYear:id,code,name',
                    ])
                    ->orderByDesc('id'),
                'classMembers' => fn ($query) => $query
                    ->where('academic_year_id', $activeAcademicYearId)
                    ->with('schoolClass:id,code,name'),
            ])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the student statistics for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, class_id?: int, gender?: string|null, status?: string|null}  $filters
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, bool $isAdministrator, array $filters = []): array
    {
        $query = $this->queryVisibleTo($accessibleSchoolIds, $isAdministrator, $filters);

        $total = (clone $query)->count();

        $active = (clone $query)
            ->whereHas('registrations', function (Builder $query): void {
                $query->where('status', RegistrationStatus::Aktif->value);
            })
            ->count();

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $total - $active,
        ];
    }

    /**
     * Mark the active registrations of the selected students as graduated.
     *
     * @param  array<int, int>  $studentIds
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function graduateRegistrations(array $studentIds, bool $isAdministrator, array $accessibleSchoolIds, ?int $exitAcademicYearId): int
    {
        $query = StudentRegistration::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', RegistrationStatus::Aktif->value);

        if (! $isAdministrator) {
            $query->whereIn('school_id', $accessibleSchoolIds);
        }

        return $query->update([
            'status' => RegistrationStatus::Lulus->value,
            'exit_academic_year_id' => $exitAcademicYearId,
        ]);
    }

    /**
     * Resolve the active academic year id, falling back to the latest one.
     */
    public function activeAcademicYearId(): int
    {
        return (int) (AcademicYear::query()
            ->where('is_active', true)
            ->value('id')
            ?? AcademicYear::query()->orderByDesc('code')->value('id'));
    }

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_active', true)->first();
    }

    /**
     * Get the selectable academic year options.
     *
     * @return Collection<int, AcademicYear>
     */
    public function academicYearOptions(): Collection
    {
        return AcademicYear::query()
            ->orderByDesc('is_active')
            ->orderByDesc('code')
            ->get(['id', 'code', 'name', 'semester', 'is_active']);
    }

    /**
     * Get selectable schools for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection
    {
        return School::query()
            ->whereIn('id', $accessibleSchoolIds)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active']);
    }

    /**
     * Get selectable classes for the given academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(array $accessibleSchoolIds, int $academicYearId): Collection
    {
        return SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('academic_year_id', $academicYearId)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * Create a student together with its first registration.
     *
     * @param  array<string, mixed>  $studentAttributes
     * @param  array<string, mixed>  $registrationAttributes
     */
    public function createWithRegistration(array $studentAttributes, array $registrationAttributes): Student
    {
        return DB::transaction(function () use ($studentAttributes, $registrationAttributes): Student {
            $student = Student::query()->create($studentAttributes);

            StudentRegistration::query()->create([
                ...$registrationAttributes,
                'student_id' => $student->id,
            ]);

            return $student;
        });
    }

    /**
     * Update an existing student.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Student $student, array $attributes): Student
    {
        $student->update($attributes);

        return $student;
    }

    /**
     * Delete a student (soft delete).
     */
    public function delete(Student $student): bool
    {
        return (bool) $student->delete();
    }

    /**
     * Determine whether the student still has an active registration.
     */
    public function hasActiveRegistration(Student $student): bool
    {
        return $student->registrations()
            ->where('status', RegistrationStatus::Aktif->value)
            ->exists();
    }

    /**
     * Determine whether the student is still a member of a class.
     */
    public function hasClassMembers(Student $student): bool
    {
        return $student->classMembers()->exists();
    }

    /**
     * Determine whether the student has a registration in the given schools.
     *
     * @param  array<int, int>  $schoolIds
     */
    public function hasRegistrationInSchools(Student $student, array $schoolIds): bool
    {
        return $student->registrations()
            ->whereIn('school_id', $schoolIds)
            ->exists();
    }

    /**
     * Build the student query visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, class_id?: int, gender?: string|null, status?: string|null}  $filters
     */
    private function queryVisibleTo(array $accessibleSchoolIds, bool $isAdministrator, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);
        $classId = (int) ($filters['class_id'] ?? 0);
        $gender = $filters['gender'] ?? null;
        $status = $filters['status'] ?? null;

        return Student::query()
            ->when(! $isAdministrator, function (Builder $query) use ($accessibleSchoolIds): void {
                $query->whereHas('registrations', function (Builder $query) use ($accessibleSchoolIds): void {
                    $query->whereIn('school_id', $accessibleSchoolIds);
                });
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%")
                        ->orWhereHas('registrations', function (Builder $query) use ($search): void {
                            $query->where('nis', 'like', "%{$search}%");
                        });
                });
            })
            ->when($schoolId > 0, function (Builder $query) use ($schoolId): void {
                $query->whereHas('registrations', function (Builder $query) use ($schoolId): void {
                    $query->where('school_id', $schoolId);
                });
            })
            ->when($classId > 0, function (Builder $query) use ($classId): void {
                $query->whereHas('classMembers', function (Builder $query) use ($classId): void {
                    $query->where('class_id', $classId);
                });
            })
            ->when($gender !== null, fn (Builder $query) => $query->where('gender', $gender))
            ->when($status !== null, function (Builder $query) use ($status): void {
                $query->whereHas('registrations', function (Builder $query) use ($status): void {
                    $query->where('status', $status);
                });
            });
    }
}

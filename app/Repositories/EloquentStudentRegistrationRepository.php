<?php

namespace App\Repositories;

use App\Enums\RegistrationStatus;
use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentRegistration;
use App\Repositories\Contracts\StudentRegistrationRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentStudentRegistrationRepository implements StudentRegistrationRepositoryInterface
{
    /**
     * Get the school registrations of the given student.
     *
     * @return Collection<int, StudentRegistration>
     */
    public function forStudent(Student $student): Collection
    {
        return $student->registrations()
            ->with([
                'school:id,name,code',
                'entryAcademicYear:id,code,name',
                'exitAcademicYear:id,code,name',
            ])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Search existing students that can be registered at the given school.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Student>
     */
    public function availableStudents(array $accessibleSchoolIds, bool $isAdministrator, int $schoolId, string $search): Collection
    {
        return Student::query()
            ->when(! $isAdministrator, function (Builder $query) use ($accessibleSchoolIds): void {
                $query->whereHas('registrations', function (Builder $query) use ($accessibleSchoolIds): void {
                    $query->whereIn('school_id', $accessibleSchoolIds);
                });
            })
            ->whereDoesntHave('registrations', function (Builder $query) use ($schoolId): void {
                $query->where('school_id', $schoolId);
            })
            ->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%")
                    ->orWhereHas('registrations', function (Builder $query) use ($search): void {
                        $query->where('nis', 'like', "%{$search}%");
                    });
            })
            ->with([
                'registrations' => fn ($query) => $query
                    ->with('school:id,name,code')
                    ->orderByDesc('id'),
            ])
            ->orderBy('name')
            ->limit(20)
            ->get();
    }

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_active', true)->first();
    }

    /**
     * Create a new registration for the student.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForStudent(Student $student, array $attributes, bool $deactivateOthers = false): StudentRegistration
    {
        return DB::transaction(function () use ($student, $attributes, $deactivateOthers): StudentRegistration {
            if ($deactivateOthers) {
                $this->deactivateOtherRegistrations((int) $student->id);
            }

            return StudentRegistration::query()->create([
                ...$attributes,
                'student_id' => $student->id,
            ]);
        });
    }

    /**
     * Update an existing registration.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateForStudent(StudentRegistration $registration, array $attributes, bool $deactivateOthers = false): StudentRegistration
    {
        return DB::transaction(function () use ($registration, $attributes, $deactivateOthers): StudentRegistration {
            if ($deactivateOthers) {
                $this->deactivateOtherRegistrations((int) $registration->student_id, $registration->id);
            }

            $registration->update($attributes);

            return $registration;
        });
    }

    /**
     * Delete a registration.
     */
    public function delete(StudentRegistration $registration): bool
    {
        return (bool) $registration->delete();
    }

    /**
     * Determine whether the student is still a class member in the given school.
     */
    public function hasClassMemberInSchool(Student $student, int $schoolId): bool
    {
        return ClassMember::query()
            ->where('student_id', $student->id)
            ->whereHas('schoolClass', function (Builder $query) use ($schoolId): void {
                $query->where('school_id', $schoolId);
            })
            ->exists();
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
     * Mark the student's other active registrations as transferred.
     */
    private function deactivateOtherRegistrations(int $studentId, ?int $ignoreRegistrationId = null): void
    {
        StudentRegistration::query()
            ->where('student_id', $studentId)
            ->where('status', RegistrationStatus::Aktif->value)
            ->when($ignoreRegistrationId !== null, fn ($query) => $query->whereKeyNot($ignoreRegistrationId))
            ->update([
                'status' => RegistrationStatus::Pindah->value,
                'exit_academic_year_id' => AcademicYear::query()
                    ->where('is_active', true)
                    ->value('id'),
            ]);
    }
}

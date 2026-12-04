<?php

namespace App\Repositories;

use App\Enums\Gender;
use App\Enums\RegistrationStatus;
use App\Models\ClassMember;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Repositories\Contracts\ClassMemberRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentClassMemberRepository implements ClassMemberRepositoryInterface
{
    /**
     * Get a paginated listing of the members of the given class.
     */
    public function paginateFor(SchoolClass $schoolClass, string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        return ClassMember::query()
            ->where('class_id', $schoolClass->id)
            ->with([
                'student.registrations' => fn ($query) => $query->where('school_id', $schoolClass->school_id),
            ])
            ->when($search !== '', function (Builder $query) use ($search, $schoolClass): void {
                $query->where(function (Builder $query) use ($search, $schoolClass): void {
                    $query->whereHas('student', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('nisn', 'like', "%{$search}%");
                    })->orWhereHas('student.registrations', function (Builder $query) use ($search, $schoolClass): void {
                        $query->where('school_id', $schoolClass->school_id)
                            ->where('nis', 'like', "%{$search}%");
                    });
                });
            })
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the member statistics for the given class.
     *
     * @return array{total: int, male: int, female: int}
     */
    public function statsFor(SchoolClass $schoolClass): array
    {
        $stats = ClassMember::query()
            ->leftJoin('students', 'students.id', '=', 'class_members.student_id')
            ->where('class_members.class_id', $schoolClass->id)
            ->selectRaw('count(*) as total')
            ->selectRaw(
                'sum(case when students.gender = ? and students.deleted_at is null then 1 else 0 end) as male',
                [Gender::LakiLaki->value]
            )
            ->first();

        $total = (int) ($stats?->total ?? 0);
        $male = (int) ($stats?->male ?? 0);

        return [
            'total' => $total,
            'male' => $male,
            'female' => $total - $male,
        ];
    }

    /**
     * Get the students that can be added to the given class.
     *
     * @return Collection<int, Student>
     */
    public function availableStudents(SchoolClass $schoolClass, string $search = '', int $limit = 50): Collection
    {
        return Student::query()
            ->whereHas('registrations', function (Builder $query) use ($schoolClass): void {
                $query->where('school_id', $schoolClass->school_id)
                    ->where('status', RegistrationStatus::Aktif->value);
            })
            ->whereDoesntHave('classMembers', function (Builder $query) use ($schoolClass): void {
                $query->where('academic_year_id', $schoolClass->academic_year_id);
            })
            ->when($search !== '', function (Builder $query) use ($search, $schoolClass): void {
                $query->where(function (Builder $query) use ($search, $schoolClass): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%")
                        ->orWhereHas('registrations', function (Builder $query) use ($search, $schoolClass): void {
                            $query->where('school_id', $schoolClass->school_id)
                                ->where('nis', 'like', "%{$search}%");
                        });
                });
            })
            ->with([
                'registrations' => fn ($query) => $query
                    ->where('school_id', $schoolClass->school_id)
                    ->where('status', RegistrationStatus::Aktif->value),
            ])
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Load the relations needed to present the given class.
     */
    public function loadClassContext(SchoolClass $schoolClass): SchoolClass
    {
        return $schoolClass->load(['school', 'academicYear']);
    }

    /**
     * Create a new class member.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): ClassMember
    {
        return ClassMember::query()->create($attributes);
    }

    /**
     * Add multiple students to the given class in a single transaction.
     *
     * @param  array<int, int>  $studentIds
     */
    public function createMany(SchoolClass $schoolClass, array $studentIds): int
    {
        $uniqueStudentIds = array_values(array_unique(array_map('intval', $studentIds)));

        if ($uniqueStudentIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($schoolClass, $uniqueStudentIds): int {
            $now = now();
            $rows = array_map(fn (int $studentId): array => [
                'class_id' => $schoolClass->id,
                'student_id' => $studentId,
                'academic_year_id' => $schoolClass->academic_year_id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $uniqueStudentIds);

            ClassMember::query()->insert($rows);

            return count($rows);
        });
    }

    /**
     * Delete a class member.
     */
    public function delete(ClassMember $classMember): bool
    {
        return (bool) $classMember->delete();
    }
}

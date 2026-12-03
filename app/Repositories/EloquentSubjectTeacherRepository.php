<?php

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectTeacher;
use App\Models\User;
use App\Repositories\Contracts\SubjectTeacherRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentSubjectTeacherRepository implements SubjectTeacherRepositoryInterface
{
    /**
     * Get a paginated listing of the subject teachers of the given class.
     */
    public function paginateFor(SchoolClass $schoolClass, string $search = '', int $perPage = 5): LengthAwarePaginator
    {
        return SubjectTeacher::query()
            ->where('school_class_id', $schoolClass->id)
            ->with(['subject', 'teacher', 'academicYear'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereHas('subject', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%");
                    })
                        ->orWhereHas('teacher', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the subject teacher statistics for the given class.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(SchoolClass $schoolClass): array
    {
        $stats = SubjectTeacher::query()
            ->where('school_class_id', $schoolClass->id)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when is_active = 1 then 1 else 0 end) as active')
            ->first();

        $total = (int) ($stats?->total ?? 0);
        $active = (int) ($stats?->active ?? 0);

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $total - $active,
        ];
    }

    /**
     * Get the active subjects that can be assigned.
     *
     * @return Collection<int, Subject>
     */
    public function subjectOptions(): Collection
    {
        return Subject::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * Get the active teachers that can be assigned.
     *
     * @return Collection<int, User>
     */
    public function teacherOptions(): Collection
    {
        return User::query()
            ->where('role', UserRole::Guru->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'school_id']);
    }

    /**
     * Load the relations needed to present the given class.
     */
    public function loadClassContext(SchoolClass $schoolClass): SchoolClass
    {
        return $schoolClass->load(['school', 'academicYear']);
    }

    /**
     * Create a new subject teacher assignment.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SubjectTeacher
    {
        return SubjectTeacher::query()->create($attributes);
    }

    /**
     * Update an existing subject teacher assignment.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(SubjectTeacher $subjectTeacher, array $attributes): SubjectTeacher
    {
        $subjectTeacher->update($attributes);

        return $subjectTeacher;
    }

    /**
     * Delete a subject teacher assignment.
     */
    public function delete(SubjectTeacher $subjectTeacher): bool
    {
        return (bool) $subjectTeacher->delete();
    }
}

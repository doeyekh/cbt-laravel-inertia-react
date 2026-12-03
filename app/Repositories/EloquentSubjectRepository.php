<?php

namespace App\Repositories;

use App\Models\Subject;
use App\Repositories\Contracts\SubjectRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentSubjectRepository implements SubjectRepositoryInterface
{
    /**
     * Get a paginated listing of subjects filtered by code or name.
     */
    public function paginate(string $search = '', int $perPage = 5): LengthAwarePaginator
    {
        return Subject::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the subject statistics.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(): array
    {
        $stats = Subject::query()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when is_active = 1 then 1 else 0 end) as active')
            ->selectRaw('sum(case when is_active = 0 then 1 else 0 end) as inactive')
            ->first();

        return [
            'total' => (int) ($stats?->total ?? 0),
            'active' => (int) ($stats?->active ?? 0),
            'inactive' => (int) ($stats?->inactive ?? 0),
        ];
    }

    /**
     * Get the first subject that is currently active.
     */
    public function active(): ?Subject
    {
        return Subject::query()
            ->where('is_active', true)
            ->first();
    }

    /**
     * Create a new subject.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Subject
    {
        return Subject::query()->create($attributes);
    }

    /**
     * Update an existing subject.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Subject $subject, array $attributes): Subject
    {
        $subject->update($attributes);

        return $subject;
    }

    /**
     * Delete a subject.
     */
    public function delete(Subject $subject): bool
    {
        return (bool) $subject->delete();
    }

    /**
     * Get the subjects with the given identifiers and lock them for update.
     *
     * @param  array<int, int>  $subjectIds
     * @return Collection<int, Subject>
     */
    public function lockByIds(array $subjectIds): Collection
    {
        return Subject::query()
            ->whereIn('id', $subjectIds)
            ->lockForUpdate()
            ->get();
    }
}

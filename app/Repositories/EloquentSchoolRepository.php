<?php

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use App\Repositories\Contracts\SchoolRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentSchoolRepository implements SchoolRepositoryInterface
{
    /**
     * Get a paginated listing of schools visible to the given user.
     */
    public function paginate(User $user, string $search = '', int $perPage = 5): LengthAwarePaginator
    {
        return $this->queryVisibleTo($user)
            ->with([
                'headmaster:id,name,username',
                'admin:id,name,username',
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhereHas('headmaster', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('admin', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('is_active')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the school statistics visible to the given user.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(User $user): array
    {
        $stats = $this->queryVisibleTo($user)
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
     * Get the teacher options that can be assigned to a school.
     *
     * @return array<int, array{id: int, name: string, username: string}>
     */
    public function teacherOptions(User $user): array
    {
        if (! $user->isAdministrator()) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::Guru->value)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'username'])
            ->map(fn (User $teacher): array => [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'username' => $teacher->username,
            ])
            ->all();
    }

    /**
     * Create a new school.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): School
    {
        return School::query()->create($attributes);
    }

    /**
     * Update an existing school.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(School $school, array $attributes): School
    {
        $school->update($attributes);

        return $school;
    }

    /**
     * Delete a school.
     */
    public function delete(School $school): bool
    {
        return (bool) $school->delete();
    }

    /**
     * Build the base query scoped to the schools visible to the given user.
     *
     * @return Builder<School>
     */
    private function queryVisibleTo(User $user): Builder
    {
        return School::query()
            ->when(! $user->isAdministrator(), function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('headmaster_id', $user->id)
                        ->orWhere('admin_id', $user->id);
                });
            });
    }
}

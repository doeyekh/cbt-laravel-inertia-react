<?php

namespace App\Repositories;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Repositories\Contracts\ClassRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentClassRepository implements ClassRepositoryInterface
{
    /**
     * Get a paginated listing of classes for the given schools and academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     */
    public function paginate(array $accessibleSchoolIds, int $academicYearId, string $search = '', int $perPage = 5): LengthAwarePaginator
    {
        return SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('academic_year_id', $academicYearId)
            ->with(['school', 'academicYear'])
            ->withCount('classMembers')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('school', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        })
                        ->orWhereHas('academicYear', function (Builder $query) use ($search): void {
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
     * Get the class statistics for the given schools and academic year.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(array $accessibleSchoolIds, int $academicYearId): array
    {
        $stats = SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->where('academic_year_id', $academicYearId)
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
     * Get the selectable school options for the given schools.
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
     * Create a new class.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SchoolClass
    {
        return SchoolClass::create($attributes);
    }

    /**
     * Update an existing class.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(SchoolClass $schoolClass, array $attributes): SchoolClass
    {
        $schoolClass->update($attributes);

        return $schoolClass;
    }

    /**
     * Delete a class.
     */
    public function delete(SchoolClass $schoolClass): bool
    {
        return (bool) $schoolClass->delete();
    }
}

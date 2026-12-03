<?php

namespace App\Repositories;

use App\Enums\AcademicYearSemester;
use App\Models\AcademicYear;
use App\Repositories\Contracts\AcademicYearRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentAcademicYearRepository implements AcademicYearRepositoryInterface
{
    /**
     * Get a paginated listing of academic years filtered by name or code.
     */
    public function paginate(string $search = '', int $perPage = 5): LengthAwarePaginator
    {
        return AcademicYear::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('is_active')
            ->orderByDesc('code')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the academic year that is currently active.
     */
    public function active(): ?AcademicYear
    {
        return AcademicYear::query()
            ->where('is_active', true)
            ->orderByDesc('code')
            ->first();
    }

    /**
     * Get the academic year statistics.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    public function statsFor(): array
    {
        $stats = AcademicYear::query()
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
     * Create a new academic year.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): AcademicYear
    {
        return AcademicYear::query()->create($attributes);
    }

    /**
     * Update an existing academic year.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(AcademicYear $academicYear, array $attributes): AcademicYear
    {
        $academicYear->update($attributes);

        return $academicYear;
    }

    /**
     * Delete an academic year.
     */
    public function delete(AcademicYear $academicYear): bool
    {
        return (bool) $academicYear->delete();
    }

    /**
     * Find the academic year for the given period or create it when missing.
     */
    public function firstOrCreateForPeriod(string $name, AcademicYearSemester $semester): AcademicYear
    {
        return AcademicYear::query()->firstOrCreate(
            [
                'name' => $name,
                'semester' => $semester->value,
            ],
            [
                'is_active' => false,
            ]
        );
    }
}

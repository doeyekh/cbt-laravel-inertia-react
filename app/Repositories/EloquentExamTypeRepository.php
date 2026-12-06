<?php

namespace App\Repositories;

use App\Enums\ExamPackageStatus;
use App\Models\ExamType;
use App\Models\School;
use App\Repositories\Contracts\ExamTypeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentExamTypeRepository implements ExamTypeRepositoryInterface
{
    /**
     * @param  array<int, int>  $accessibleSchoolIds
     */
    private function baseQuery(array $accessibleSchoolIds, int $schoolId = 0): Builder
    {
        return ExamType::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($schoolId > 0, fn (Builder $query): Builder => $query->where('school_id', $schoolId));
    }

    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 5): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);

        return $this->baseQuery($accessibleSchoolIds, $schoolId)
            ->with('school:id,name,code,is_active')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $subQuery) use ($search): void {
                    $subQuery->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('school', function (Builder $schoolQuery) use ($search): void {
                            $schoolQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    public function statsFor(array $accessibleSchoolIds, array $filters = []): array
    {
        $schoolId = (int) ($filters['school_id'] ?? 0);

        $summary = $this->baseQuery($accessibleSchoolIds, $schoolId)
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active_count')
            ->first();

        $firstActive = $this->baseQuery($accessibleSchoolIds, $schoolId)
            ->with('school:id,name,code,is_active')
            ->where('is_active', true)
            ->first();

        return [
            'total' => (int) ($summary?->total_count ?? 0),
            'active_count' => (int) ($summary?->active_count ?? 0),
            'first_active' => $firstActive,
        ];
    }

    public function schoolOptions(array $accessibleSchoolIds): Collection
    {
        return School::query()
            ->whereIn('id', $accessibleSchoolIds)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active']);
    }

    public function findOrFail(int $examTypeId): ExamType
    {
        return ExamType::query()->findOrFail($examTypeId);
    }

    public function create(array $attributes): ExamType
    {
        return DB::transaction(
            fn (): ExamType => ExamType::query()->create([
                'school_id' => $attributes['school_id'],
                'code' => $attributes['code'],
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'is_active' => $attributes['is_active'] ?? false,
            ])
        );
    }

    public function update(ExamType $examType, array $attributes): ExamType
    {
        DB::transaction(function () use ($examType, $attributes): void {
            $examType->update($attributes);
        });

        return $examType->refresh();
    }

    public function countNonDraftPackages(ExamType $examType): int
    {
        return $examType->examPackages()
            ->where('status', '!=', ExamPackageStatus::Draft->value)
            ->count();
    }

    public function countPackages(ExamType $examType): int
    {
        return $examType->examPackages()->count();
    }

    public function delete(ExamType $examType): bool
    {
        return (bool) DB::transaction(fn (): ?bool => $examType->delete());
    }
}

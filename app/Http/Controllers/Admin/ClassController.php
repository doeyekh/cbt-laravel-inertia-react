<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreClassRequest;
use App\Http\Requests\Admin\UpdateClassRequest;
use App\Models\SchoolClass;
use App\Models\User;
use App\Repositories\Contracts\ClassRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClassController extends Controller
{
    public function __construct(
        private readonly ClassRepositoryInterface $classes,
    ) {}

    /**
     * Display a paginated listing of classes.
     */
    public function index(Request $request): Response
    {
        $this->authorizeClassAccess($request->user());

        $accessibleSchoolIds = $request->user()->accessibleSchoolIds();

        $search = trim((string) $request->string('search'));

        $activeAcademicYearId = $this->classes->activeAcademicYearId();

        $classes = $this->classes
            ->paginate($accessibleSchoolIds, $activeAcademicYearId, $search)
            ->through(fn (SchoolClass $schoolClass): array => $this->presentClass($schoolClass));

        $stats = $this->classes->statsFor($accessibleSchoolIds, $activeAcademicYearId);

        $academicYears = $this->classes->academicYearOptions();
        $schools = $this->classes->schoolOptions($accessibleSchoolIds);

        return Inertia::render('Classes/Index', [
            'title' => 'Manajemen Kelas',
            'classes' => $classes,
            'filters' => [
                'search' => $search,
            ],
            'schools' => $schools,
            'academicYears' => $academicYears,
            'stats' => [
                'total' => $stats['total'],
                'active' => $stats['active'],
                'inactive' => $stats['inactive'],
            ],
        ]);
    }

    /**
     * Store a newly created class.
     */
    public function store(StoreClassRequest $request): RedirectResponse
    {
        $this->authorizeClassManage($request->user());

        $schoolClass = $this->classes->create([
            'school_id' => $request->schoolId(),
            'academic_year_id' => $this->classes->activeAcademicYearId(),
            'code' => strtoupper((string) $request->validated('code')),
            'name' => trim((string) $request->validated('name')),
            'is_active' => false,
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Ditambahkan',
            'description' => "Kelas \"{$schoolClass->name}\" (kode {$schoolClass->code}) telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified class.
     */
    public function update(UpdateClassRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeClassManage($request->user());

        $this->classes->update($schoolClass, [
            'code' => strtoupper((string) $request->validated('code')),
            'name' => trim((string) $request->validated('name')),
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Diperbarui',
            'description' => "Kelas \"{$schoolClass->fresh()->name}\" (kode {$schoolClass->fresh()->code}) telah diperbarui.",
        ]);
    }

    /**
     * Toggle the active status of the specified class.
     */
    public function toggleStatus(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeClassManage($request->user());

        $wasActive = $schoolClass->is_active;

        $this->classes->update($schoolClass, [
            'is_active' => ! $wasActive,
        ]);

        $isActive = $schoolClass->fresh()->is_active;

        return back()->with('toast', [
            'type' => 'success',
            'title' => $isActive ? 'Kelas Diaktifkan' : 'Kelas Dinonaktifkan',
            'description' => "Kelas \"{$schoolClass->fresh()->name}\" sekarang ".($isActive ? 'aktif' : 'tidak aktif').'.',
        ]);
    }

    /**
     * Remove the specified class.
     */
    public function destroy(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeClassManage($request->user());

        if ($schoolClass->is_active) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Tidak Dapat Dihapus',
                'description' => "Kelas \"{$schoolClass->name}\" masih aktif. Nonaktifkan terlebih dahulu sebelum menghapusnya.",
            ]);
        }

        $name = $schoolClass->name;

        $this->classes->delete($schoolClass);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Dihapus',
            'description' => "Kelas \"{$name}\" telah dihapus.",
        ]);
    }

    /**
     * Determine whether the user may access the class module.
     */
    private function authorizeClassAccess(?User $user): void
    {
        if ($user === null) {
            abort(403);
        }

        if (! $user->isAdministrator() && ! $user->isHeadmaster() && ! $user->isSchoolAdmin()) {
            abort(403);
        }
    }

    /**
     * Determine whether the user may make changes to classes.
     * Kepala sekolah (headmaster) hanya boleh melihat.
     */
    private function authorizeClassManage(User $user): void
    {
        if ($user->isAdministrator() || $user->isSchoolAdmin()) {
            return;
        }

        abort(403);
    }

    /**
     * Transform a class into its frontend representation.
     *
     * @return array<string, mixed>
     */
    private function presentClass(SchoolClass $schoolClass): array
    {
        return [
            'id' => $schoolClass->id,
            'code' => $schoolClass->code,
            'name' => $schoolClass->name,
            'school_id' => $schoolClass->school_id,
            'school_name' => $schoolClass->school?->name,
            'school_code' => $schoolClass->school?->code,
            'academic_year_id' => $schoolClass->academic_year_id,
            'academic_year_code' => $schoolClass->academicYear?->code,
            'academic_year_name' => $schoolClass->academicYear?->name,
            'academic_year_semester' => $schoolClass->academicYear?->semester?->value,
            'academic_year_semester_label' => $schoolClass->academicYear?->semester?->label(),
            'students_count' => (int) ($schoolClass->class_members_count ?? 0),
            'is_active' => (bool) $schoolClass->is_active,
        ];
    }
}

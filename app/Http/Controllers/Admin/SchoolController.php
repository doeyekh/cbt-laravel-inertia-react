<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\School\StoreSchoolRequest;
use App\Http\Requests\Admin\School\UpdateSchoolRequest;
use App\Models\School;
use App\Models\User;
use App\Repositories\Contracts\SchoolRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SchoolController extends Controller
{
    public function __construct(
        private readonly SchoolRepositoryInterface $schools,
    ) {}

    /**
     * Display a paginated listing of schools.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', School::class);

        $user = $request->user();
        $search = trim((string) $request->string('search'));

        $schools = $this->schools
            ->paginate($user, $search)
            ->through(fn (School $school): array => $this->presentSchool($school, $user));

        return Inertia::render('Schools/Index', [
            'title' => 'Manajemen Sekolah',
            'schools' => $schools,
            'filters' => [
                'search' => $search,
            ],
            'teachers' => $this->schools->teacherOptions($user),
            'permissions' => [
                'can_create' => $user->can('create', School::class),
            ],
            'stats' => $this->schools->statsFor($user),
        ]);
    }

    /**
     * Store a newly created school.
     */
    public function store(StoreSchoolRequest $request): RedirectResponse
    {
        Gate::authorize('create', School::class);

        $data = $request->validated();
        $logoPath = $request->hasFile('logo')
            ? $request->file('logo')->store('schools/logos', 'public')
            : null;

        unset($data['logo']);

        try {
            $school = $this->schools->create([
                ...$data,
                'logo_path' => $logoPath,
                'is_active' => false,
            ]);
        } catch (Throwable $exception) {
            if ($logoPath !== null) {
                Storage::disk('public')->delete($logoPath);
            }

            throw $exception;
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Ditambahkan',
            'description' => "Sekolah \"{$school->name}\" (kode {$school->code}) telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified school.
     */
    public function update(UpdateSchoolRequest $request, School $school): RedirectResponse
    {
        Gate::authorize('update', $school);

        $user = $request->user();
        $data = $request->validated();

        $oldLogoPath = $school->logo_path;
        $logoPath = $oldLogoPath;

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('schools/logos', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $logoPath = null;
        }

        $updateData = [
            'name' => $data['name'] ?? $school->name,
            'address' => array_key_exists('address', $data) ? $data['address'] : $school->address,
            'logo_path' => $logoPath,
        ];

        // Hanya administrator yang dapat mengubah kode, kepala sekolah, atau admin sekolah
        if ($user->isAdministrator()) {
            $updateData['code'] = $data['code'] ?? $school->code;

            if (array_key_exists('headmaster_id', $data)) {
                $updateData['headmaster_id'] = $data['headmaster_id'];
            }

            if (array_key_exists('admin_id', $data)) {
                $updateData['admin_id'] = $data['admin_id'];
            }
        }

        try {
            $this->schools->update($school, $updateData);
        } catch (Throwable $exception) {
            if ($logoPath !== $oldLogoPath && $logoPath !== null) {
                Storage::disk('public')->delete($logoPath);
            }

            throw $exception;
        }

        if ($oldLogoPath !== null && $oldLogoPath !== $logoPath) {
            Storage::disk('public')->delete($oldLogoPath);
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Diperbarui',
            'description' => "Sekolah \"{$school->name}\" (kode {$school->code}) telah diperbarui.",
        ]);
    }

    /**
     * Toggle the active status of the specified school.
     * Lebih dari satu sekolah boleh aktif sekaligus.
     */
    public function toggleStatus(School $school): RedirectResponse
    {
        Gate::authorize('toggleStatus', $school);

        $this->schools->update($school, [
            'is_active' => ! $school->is_active,
        ]);

        $isActive = (bool) $school->is_active;

        return back()->with('toast', [
            'type' => 'success',
            'title' => $isActive ? 'Sekolah Diaktifkan' : 'Sekolah Dinonaktifkan',
            'description' => "Sekolah \"{$school->name}\" sekarang ".($isActive ? 'aktif' : 'tidak aktif').'.',
        ]);
    }

    /**
     * Remove the specified school.
     */
    public function destroy(School $school): RedirectResponse
    {
        Gate::authorize('delete', $school);

        if ($school->is_active) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Tidak Dapat Dihapus',
                'description' => "Sekolah \"{$school->name}\" masih aktif. Nonaktifkan terlebih dahulu sebelum menghapusnya.",
            ]);
        }

        $name = $school->name;

        $this->schools->delete($school);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Dihapus',
            'description' => "Sekolah \"{$name}\" telah dihapus.",
        ]);
    }

    /**
     * Transform a school into its frontend representation.
     *
     * @return array{id: int, code: string, name: string, address: string|null, logo_url: string|null, headmaster_id: int|null, admin_id: int|null, headmaster_name: string|null, admin_name: string|null, is_active: bool, can_edit: bool, can_delete: bool, can_toggle_status: bool}
     */
    private function presentSchool(School $school, User $user): array
    {
        return [
            'id' => $school->id,
            'code' => $school->code,
            'name' => $school->name,
            'address' => $school->address,
            'logo_url' => $school->logo_path
                ? Storage::disk('public')->url($school->logo_path)
                : null,
            'headmaster_id' => $school->headmaster_id,
            'admin_id' => $school->admin_id,
            'headmaster_name' => $school->headmaster?->name,
            'admin_name' => $school->admin?->name,
            'is_active' => (bool) $school->is_active,
            'can_edit' => $user->can('update', $school),
            'can_delete' => $user->can('delete', $school),
            'can_toggle_status' => $user->can('toggleStatus', $school),
        ];
    }
}

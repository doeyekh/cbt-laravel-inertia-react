<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSessionRequest;
use App\Http\Requests\Admin\UpdateSessionRequest;
use App\Models\Session;
use App\Models\User;
use App\Repositories\Contracts\SessionRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionRepositoryInterface $sessions,
    ) {}

    /**
     * Display a paginated listing of sessions.
     */
    public function index(Request $request): Response
    {
        $this->authorizeSessionAccess($request->user());

        $accessibleSchoolIds = $request->user()->accessibleSchoolIds();
        $search = trim((string) $request->string('search'));

        $schoolFilter = (int) $request->integer('school_id');

        if (! in_array($schoolFilter, $accessibleSchoolIds, true)) {
            $schoolFilter = 0;
        }

        $sessions = $this->sessions
            ->paginate($accessibleSchoolIds, [
                'search' => $search,
                'school_id' => $schoolFilter,
            ])
            ->through(fn (Session $session): array => $this->presentSession($session));

        $stats = $this->sessions->statsFor($accessibleSchoolIds, [
            'school_id' => $schoolFilter,
        ]);

        $activeSession = $this->sessions->activeSession($accessibleSchoolIds, [
            'school_id' => $schoolFilter,
        ]);

        $schools = $this->sessions->schoolOptions($accessibleSchoolIds);

        return Inertia::render('Sessions/Index', [
            'title' => 'Manajemen Sesi Ujian',
            'sessions' => $sessions,
            'schools' => $schools,
            'filters' => [
                'search' => $search,
                'school_id' => $schoolFilter > 0 ? $schoolFilter : null,
            ],
            'stats' => [
                'total' => $stats['total'],
                'active' => $activeSession ? $this->presentSession($activeSession) : null,
                'inactive' => $stats['inactive'],
            ],
        ]);
    }

    /**
     * Store a newly created session.
     */
    public function store(StoreSessionRequest $request): RedirectResponse
    {
        $this->authorizeSessionManage($request->user());

        $data = $request->validated();

        $this->authorizeSchoolAccess($request->user(), (int) $data['school_id']);

        $session = $this->sessions->create([
            'school_id' => (int) $data['school_id'],
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'is_active' => false,
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Ditambahkan',
            'description' => "Sesi \"{$session->name}\" (kode {$session->code}) telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified session.
     */
    public function update(UpdateSessionRequest $request, Session $session): RedirectResponse
    {
        $this->authorizeSessionManage($request->user());
        $this->authorizeRecordAccess($request->user(), $session);

        $data = $request->validated();

        $session = $this->sessions->update($session, [
            'code' => isset($data['code']) ? strtoupper(trim((string) $data['code'])) : $session->code,
            'name' => isset($data['name']) ? trim((string) $data['name']) : $session->name,
            'start_time' => $data['start_time'] ?? $session->start_time,
            'end_time' => $data['end_time'] ?? $session->end_time,
            'is_active' => array_key_exists('is_active', $data) ? $data['is_active'] : $session->is_active,
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Diperbarui',
            'description' => "Sesi \"{$session->name}\" (kode {$session->code}) telah diperbarui.",
        ]);
    }

    /**
     * Toggle the active status of the specified session.
     * Lebih dari satu sesi boleh aktif sekaligus.
     */
    public function toggleStatus(Request $request, $sessionId): RedirectResponse
    {
        $this->authorizeSessionManage($request->user());

        $session = $this->sessions->findOrFail((int) $sessionId);

        $this->authorizeRecordAccess($request->user(), $session);

        $wasActive = $session->is_active;

        $this->sessions->update($session, [
            'is_active' => ! $wasActive,
        ]);

        $isActive = $session->is_active;

        return back()->with('toast', [
            'type' => 'success',
            'title' => $isActive ? 'Sesi Diaktifkan' : 'Sesi Dinonaktifkan',
            'description' => "Sesi \"{$session->name}\" sekarang ".($isActive ? 'aktif' : 'tidak aktif').'.',
        ]);
    }

    /**
     * Remove the specified session.
     */
    public function destroy(Request $request, Session $session): RedirectResponse
    {
        $this->authorizeSessionManage($request->user());
        $this->authorizeRecordAccess($request->user(), $session);

        $name = $session->name;

        $this->sessions->delete($session);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Dihapus',
            'description' => "Sesi \"{$name}\" telah dihapus.",
        ]);
    }

    /**
     * Determine whether the user may access the session module.
     */
    private function authorizeSessionAccess(?User $user): void
    {
        if ($user === null) {
            abort(403);
        }

        if (! $user->isAdministrator() && ! $user->isHeadmaster() && ! $user->isSchoolAdmin()) {
            abort(403);
        }
    }

    /**
     * Determine whether the user may make changes to session data.
     */
    private function authorizeSessionManage(User $user): void
    {
        if ($user->isAdministrator() || $user->isSchoolAdmin()) {
            return;
        }

        abort(403);
    }

    /**
     * Determine whether the user may use the given school.
     */
    private function authorizeSchoolAccess(User $user, int $schoolId): void
    {
        if (! in_array($schoolId, $user->accessibleSchoolIds(), true)) {
            abort(403);
        }
    }

    /**
     * Determine whether the user may access the given session.
     */
    private function authorizeRecordAccess(User $user, Session $session): void
    {
        $this->authorizeSchoolAccess($user, (int) $session->school_id);
    }

    /**
     * Transform a session into its frontend representation.
     *
     * @return array{id: int, school_id: int|null, school_name: string|null, school_code: string|null, code: string, name: string, start_time: string, end_time: string, is_active: bool}
     */
    private function presentSession(Session $session): array
    {
        return [
            'id' => $session->id,
            'school_id' => $session->school_id,
            'school_name' => $session->school?->name,
            'school_code' => $session->school?->code,
            'code' => $session->code,
            'name' => $session->name,
            'start_time' => $session->start_time,
            'end_time' => $session->end_time,
            'is_active' => (bool) $session->is_active,
        ];
    }
}

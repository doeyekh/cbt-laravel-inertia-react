<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExamPackageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreExamPackageRequest;
use App\Http\Requests\Admin\UpdateExamPackageRequest;
use App\Models\ExamPackage;
use App\Models\ExamSchedule;
use App\Models\User;
use App\Repositories\Contracts\ExamPackageRepositoryInterface;
use App\Services\ExamAccessTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExamPackageController extends Controller
{
    public function __construct(
        private readonly ExamPackageRepositoryInterface $examPackages,
    ) {}

    /**
     * Display a paginated listing of exam packages.
     */
    public function index(Request $request): Response
    {
        $this->authorizeExamAccess($request->user());

        $user = $request->user();
        $accessibleSchoolIds = $user->accessibleSchoolIds();

        $search = trim((string) $request->string('search'));
        $schoolFilter = $request->integer('school_id');
        $examTypeFilter = $request->integer('exam_type_id');

        $statusFilter = ExamPackageStatus::tryFrom(
            (string) $request->string('status')
        );

        if (! in_array($schoolFilter, $accessibleSchoolIds, true)) {
            $schoolFilter = 0;
        }

        $activeAcademicYear = $this->examPackages->activeAcademicYear();
        $activeAcademicYearId = (int) ($activeAcademicYear?->id ?? 0);

        $filters = [
            'search' => $search,
            'school_id' => $schoolFilter,
            'exam_type_id' => $examTypeFilter,
            'status' => $statusFilter?->value,
            'academic_year_id' => $activeAcademicYearId,
        ];

        ['paginator' => $paginator, 'stats' => $stats] = $this->examPackages->paginateWithStats(
            $accessibleSchoolIds,
            $filters,
        );

        $packages = $paginator
            ->through(
                fn (ExamPackage $package) => $this->presentExamPackage($package)
            );

        $schools = $this->examPackages->schoolOptions($accessibleSchoolIds);
        $examTypes = $this->examPackages->examTypeOptions($accessibleSchoolIds);
        $pics = $this->examPackages->picOptions($accessibleSchoolIds)
            ->map(fn (User $pic): array => [
                'id' => $pic->id,
                'name' => $pic->name,
                'username' => $pic->username,
                'school_id' => $pic->school_id,
            ])
            ->values();

        return Inertia::render('ExamPackages/Index', [
            'title' => 'Paket Ujian',
            'examPackages' => $packages,
            'schools' => $schools,
            'activeAcademicYear' => $activeAcademicYear
                ? [
                    'id' => $activeAcademicYear->id,
                    'code' => $activeAcademicYear->code,
                    'name' => $activeAcademicYear->name,
                ]
                : null,
            'examTypes' => $examTypes,
            'pics' => $pics,
            'statuses' => $this->statusOptions(),
            'filters' => [
                'search' => $search,
                'school_id' => $schoolFilter ?: null,
                'exam_type_id' => $examTypeFilter ?: null,
                'status' => $statusFilter?->value,
            ],
            'stats' => $stats,
        ]);
    }

    /**
     * Display the specified exam package with its schedules.
     */
    public function show(Request $request, ExamPackage $examPackage): Response
    {
        $user = $request->user();

        $this->authorizeExamAccess($user);
        $this->authorizeRecordAccess($user, $examPackage);

        $examPackage = $this->examPackages->loadForShow($examPackage);

        $classes = $this->examPackages->classOptions($examPackage);
        $subjectsByClass = $this->examPackages->subjectsByClass(
            $examPackage,
            $classes->pluck('id')->all(),
        );

        $sessions = $this->examPackages->sessionOptions($examPackage);
        $rooms = $this->examPackages->roomOptions($examPackage);

        $presentedExamPackage = $this->presentExamPackage($examPackage);

        if ($user->isAdministrator() || $user->isSchoolAdmin()) {
            $presentedExamPackage['access_token'] =
                $examPackage->exam_access_token_encrypted;
        }

        return Inertia::render('ExamPackages/Show', [
            'title' => 'Detail Paket Ujian',
            'examPackage' => $presentedExamPackage,
            'schedules' => $examPackage->schedules
                ->map(
                    fn (ExamSchedule $schedule) => $this->presentExamSchedule($schedule)
                )
                ->values(),
            'classes' => $classes,
            'subjectsByClass' => $subjectsByClass,
            'sessions' => $sessions,
            'rooms' => $rooms,
        ]);
    }

    /**
     * Generate or rotate the shared access token for the exam package.
     */
    public function generateAccessToken(
        Request $request,
        ExamPackage $examPackage,
        ExamAccessTokenService $tokenService,
    ): RedirectResponse {
        $this->authorizeExamManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);

        if ($examPackage->status === ExamPackageStatus::Selesai) {
            abort(403);
        }

        $token = $tokenService->generateToken();

        $this->examPackages->storeAccessToken(
            $examPackage,
            $tokenService->hashToken($token),
            $token,
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Token Akses Dibuat',
            'description' => 'Token tersimpan dan dapat dilihat kembali oleh pengelola paket.',
        ]);
    }

    /**
     * Revoke the shared access token for the exam package.
     */
    public function revokeAccessToken(Request $request, ExamPackage $examPackage): RedirectResponse
    {
        $this->authorizeExamManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);

        $this->examPackages->revokeAccessToken($examPackage);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Token Akses Dicabut',
            'description' => 'Peserta tidak dapat memakai token sebelumnya.',
        ]);
    }

    /**
     * Store a newly created exam package.
     */
    public function store(StoreExamPackageRequest $request): RedirectResponse
    {
        $this->authorizeExamManage($request->user());

        $data = $request->validated();

        $this->authorizeSchoolAccess($request->user(), (int) $data['school_id']);

        $activeAcademicYear = $this->examPackages->activeAcademicYear();

        if ($activeAcademicYear === null) {
            return back()
                ->withErrors(['academic_year_id' => 'Belum ada tahun pelajaran aktif.'])
                ->withInput();
        }

        $examPackage = $this->examPackages->create([
            'school_id' => (int) $data['school_id'],
            'academic_year_id' => $activeAcademicYear->id,
            'exam_type_id' => (int) $data['exam_type_id'],
            'pic_id' => (int) $data['pic_id'],
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'status' => ExamPackageStatus::from((string) $data['status']),
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Ditambahkan',
            'description' => "Paket ujian \"{$examPackage->name}\" (kode {$examPackage->code}) telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified exam package.
     */
    public function update(UpdateExamPackageRequest $request, ExamPackage $examPackage): RedirectResponse
    {
        $this->authorizeExamManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);

        $data = $request->validated();

        $examPackage = $this->examPackages->update($examPackage, [
            'exam_type_id' => $data['exam_type_id'] ?? $examPackage->exam_type_id,
            'pic_id' => $data['pic_id'] ?? $examPackage->pic_id,
            'code' => isset($data['code']) ? strtoupper(trim((string) $data['code'])) : $examPackage->code,
            'name' => isset($data['name']) ? trim((string) $data['name']) : $examPackage->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $examPackage->description,
            'start_date' => $data['start_date'] ?? $examPackage->start_date,
            'end_date' => $data['end_date'] ?? $examPackage->end_date,
            'status' => isset($data['status']) ? ExamPackageStatus::from((string) $data['status']) : $examPackage->status,
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Diperbarui',
            'description' => "Paket ujian \"{$examPackage->name}\" (kode {$examPackage->code}) telah diperbarui.",
        ]);
    }

    /**
     * Remove the specified exam package.
     */
    public function destroy(Request $request, ExamPackage $examPackage): RedirectResponse
    {
        $this->authorizeExamManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);

        $name = $examPackage->name;

        $this->examPackages->delete($examPackage);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Dihapus',
            'description' => "Paket ujian \"{$name}\" beserta jadwalnya telah dihapus.",
        ]);
    }

    /**
     * Determine whether the user may access the exam management module.
     */
    private function authorizeExamAccess(?User $user): void
    {
        if ($user === null) {
            abort(403);
        }

        if (! $user->isAdministrator() && ! $user->isHeadmaster() && ! $user->isSchoolAdmin()) {
            abort(403);
        }
    }

    /**
     * Determine whether the user may make changes to exam packages.
     */
    private function authorizeExamManage(User $user): void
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
     * Determine whether the user may access the given exam package.
     */
    private function authorizeRecordAccess(User $user, ExamPackage $examPackage): void
    {
        $this->authorizeSchoolAccess($user, (int) $examPackage->school_id);
    }

    /**
     * Transform an exam package into its frontend representation.
     *
     * @return array<string, mixed>
     */
    private function presentExamPackage(ExamPackage $examPackage): array
    {
        return [
            'id' => $examPackage->id,
            'school_id' => $examPackage->school_id,
            'school_name' => $examPackage->school?->name,
            'school_code' => $examPackage->school?->code,
            'academic_year_id' => $examPackage->academic_year_id,
            'academic_year_name' => $examPackage->academicYear?->name,
            'academic_year_semester' => $examPackage->academicYear?->semester?->value,
            'exam_type_id' => $examPackage->exam_type_id,
            'exam_type_name' => $examPackage->examType?->name,
            'exam_type_code' => $examPackage->examType?->code,
            'exam_type_is_active' => (bool) ($examPackage->examType?->is_active),
            'pic_id' => $examPackage->pic_id,
            'pic_name' => $examPackage->pic?->name,
            'pic_username' => $examPackage->pic?->username,
            'code' => $examPackage->code,
            'name' => $examPackage->name,
            'description' => $examPackage->description,
            'start_date' => $examPackage->start_date?->toDateString(),
            'end_date' => $examPackage->end_date?->toDateString(),
            'status' => $examPackage->status->value,
            'status_label' => $examPackage->status->label(),
            'has_access_token' => $examPackage->exam_access_token_hash !== null,
            'schedule_count' => $examPackage->schedules_count ?? $examPackage->schedules->count(),
        ];
    }

    /**
     * Transform an exam schedule into its frontend representation.
     *
     * @return array<string, mixed>
     */
    private function presentExamSchedule(ExamSchedule $examSchedule): array
    {
        return [
            'id' => $examSchedule->id,
            'class_id' => $examSchedule->class_id,
            'class_name' => $examSchedule->schoolClass?->name,
            'class_code' => $examSchedule->schoolClass?->code,
            'subject_id' => $examSchedule->subject_id,
            'question_bank_id' => $examSchedule->question_bank_id,
            'subject_name' => $examSchedule->subject?->name,
            'subject_code' => $examSchedule->subject?->code,
            'session_id' => $examSchedule->session_id,
            'session_name' => $examSchedule->session?->name,
            'session_start_time' => $examSchedule->session?->start_time,
            'session_end_time' => $examSchedule->session?->end_time,
            'room_id' => $examSchedule->room_id,
            'room_name' => $examSchedule->room?->name,
            'room_code' => $examSchedule->room?->code,
            'exam_date' => $examSchedule->exam_date?->toDateString(),
            'duration_minutes' => $examSchedule->duration_minutes,
            'open_time' => $examSchedule->open_time,
            'close_time' => $examSchedule->close_time,
            'shuffle_questions' => (bool) $examSchedule->shuffle_questions,
            'shuffle_options' => (bool) $examSchedule->shuffle_options,
            'show_score_to_student' => (bool) $examSchedule->show_score_to_student,
            'status' => $examSchedule->status->value,
            'status_label' => $examSchedule->status->label(),
        ];
    }

    /**
     * Get the status options for filters and forms.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (ExamPackageStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            ExamPackageStatus::cases(),
        );
    }
}

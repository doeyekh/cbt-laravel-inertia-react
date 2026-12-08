<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExamAttemptStatus;
use App\Enums\ExamPackageStatus;
use App\Enums\ExamScheduleStatus;
use App\Http\Controllers\Controller;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\User;
use App\Repositories\Contracts\ExamPackageRepositoryInterface;
use App\Repositories\Contracts\ExamScheduleRepositoryInterface;
use App\Repositories\Contracts\PageRepositoryInterface;
use App\Services\ExamAccessTokenService;
use App\Services\ExamScheduleAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly PageRepositoryInterface $pages,
        private readonly ExamPackageRepositoryInterface $examPackages,
        private readonly ExamScheduleRepositoryInterface $examSchedules,
    ) {}

    /**
     * Display the live exam monitoring page.
     */
    public function index(Request $request, ExamScheduleAccessService $examAccess): Response
    {
        $now = now();
        $user = $request->user();
        $schoolIds = $user->accessibleSchoolIds();
        $roomIds = $user->canMonitorAllRooms() ? null : $user->responsibleRoomIds();

        $schedules = $this->pages->monitoringSchedules($schoolIds, $now, $roomIds);
        $controls = $this->pages->monitoringScheduleControls($schoolIds, $now, $roomIds);

        $participants = [];

        foreach ($schedules as $examSchedule) {
            $examPackage = $examSchedule->examPackage;
            $questionBank = $examAccess->resolveQuestionBank($examSchedule, $examPackage);
            $totalQuestions = $questionBank === null
                ? 0
                : $this->pages->activeQuestionCount($questionBank->id);
            $scheduledParticipants = $this->pages->scheduledParticipants(
                $examSchedule,
                (int) $examPackage->school_id,
                (int) $examPackage->academic_year_id,
                $roomIds,
            );
            $attempts = $this->pages->attemptsForSchedule(
                $examSchedule->id,
                $scheduledParticipants->pluck('id')->all(),
            );

            foreach ($scheduledParticipants as $participant) {
                $participants[] = $this->presentMonitoringParticipant(
                    $examSchedule,
                    $participant,
                    $attempts->get($participant->id),
                    $totalQuestions,
                    $now,
                );
            }
        }

        $packages = $controls
            ->pluck('examPackage')
            ->filter()
            ->unique('id')
            ->map(fn (ExamPackage $examPackage): array => $this->presentMonitoringPackage($examPackage, $user))
            ->values();

        return Inertia::render('Monitoring/Index', [
            'title' => 'Monitoring Ujian',
            'classes' => $schedules
                ->map(fn (ExamSchedule $examSchedule): array => [
                    'id' => $examSchedule->class_id,
                    'name' => $examSchedule->schoolClass?->name ?? 'Kelas',
                ])
                ->unique('id')
                ->sortBy('name')
                ->values(),
            'participants' => $participants,
            'schedules' => $controls
                ->map(fn (ExamSchedule $examSchedule): array => $this->presentMonitoringSchedule($examSchedule, $user))
                ->values(),
            'packages' => $packages,
        ]);
    }

    /**
     * Toggle the active status of a schedule owned by the current PIC room.
     */
    public function toggleSchedule(Request $request, ExamSchedule $examSchedule): RedirectResponse
    {
        $user = $request->user();
        $examSchedule->loadMissing(['examPackage', 'subject', 'schoolClass']);

        $this->authorizeScheduleAccess($user, $examSchedule);

        if ($examSchedule->examPackage?->status === ExamPackageStatus::Selesai) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Gagal Mengubah Status',
                'description' => 'Status jadwal tidak dapat diubah karena paket ujian sudah selesai.',
            ]);
        }

        $nextStatus = $examSchedule->status === ExamScheduleStatus::Aktif
            ? ExamScheduleStatus::Nonaktif
            : ExamScheduleStatus::Aktif;

        $examSchedule = $this->examSchedules->update(
            $examSchedule,
            ['status' => $nextStatus],
        );

        $isActive = $examSchedule->status === ExamScheduleStatus::Aktif;

        return back()->with('toast', [
            'type' => 'success',
            'title' => $isActive ? 'Jadwal Diaktifkan' : 'Jadwal Dinonaktifkan',
            'description' => "Jadwal {$examSchedule->subject?->name} untuk {$examSchedule->schoolClass?->name} sekarang ".($isActive ? 'aktif' : 'nonaktif').'.',
        ]);
    }

    /**
     * Generate or rotate the access token of a monitored exam package.
     */
    public function generateAccessToken(
        Request $request,
        ExamPackage $examPackage,
        ExamAccessTokenService $tokenService,
    ): RedirectResponse {
        $this->authorizePackageAccess($request->user(), $examPackage);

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
            'description' => 'Token tersimpan dan dapat dilihat kembali oleh pengelola monitoring.',
        ]);
    }

    /**
     * Revoke the access token of a monitored exam package.
     */
    public function revokeAccessToken(Request $request, ExamPackage $examPackage): RedirectResponse
    {
        $this->authorizePackageAccess($request->user(), $examPackage);

        $this->examPackages->revokeAccessToken($examPackage);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Token Akses Dicabut',
            'description' => 'Peserta tidak dapat memakai token sebelumnya.',
        ]);
    }

    /**
     * Ensure the user may control the given schedule.
     */
    private function authorizeScheduleAccess(User $user, ExamSchedule $examSchedule): void
    {
        $schoolId = (int) ($examSchedule->examPackage?->school_id ?? 0);

        if (! in_array($schoolId, $user->accessibleSchoolIds(), true)) {
            abort(403);
        }

        if ($user->canMonitorAllRooms()) {
            return;
        }

        if (! in_array((int) $examSchedule->room_id, $user->responsibleRoomIds(), true)) {
            abort(403);
        }
    }

    /**
     * Ensure the user may manage the token of the given package.
     */
    private function authorizePackageAccess(User $user, ExamPackage $examPackage): void
    {
        if (! in_array((int) $examPackage->school_id, $user->accessibleSchoolIds(), true)) {
            abort(403);
        }

        if ($user->canMonitorAllRooms()) {
            return;
        }

        $ownsPackageRoom = ExamSchedule::query()
            ->where('exam_package_id', $examPackage->id)
            ->whereIn('room_id', $user->responsibleRoomIds())
            ->exists();

        if (! $ownsPackageRoom) {
            abort(403);
        }
    }

    /**
     * Transform an exam package into its monitoring representation.
     *
     * @return array<string, mixed>
     */
    private function presentMonitoringPackage(ExamPackage $examPackage, User $user): array
    {
        $isFinished = $examPackage->status === ExamPackageStatus::Selesai;

        return [
            'id' => $examPackage->id,
            'name' => $examPackage->name,
            'code' => $examPackage->code,
            'status' => $examPackage->status->value,
            'status_label' => $examPackage->status->label(),
            'has_access_token' => $examPackage->exam_access_token_hash !== null,
            'access_token' => $examPackage->exam_access_token_encrypted,
            'can_generate_token' => ! $isFinished,
        ];
    }

    /**
     * Transform an exam schedule into its monitoring control representation.
     *
     * @return array<string, mixed>
     */
    private function presentMonitoringSchedule(ExamSchedule $examSchedule, User $user): array
    {
        $isFinished = $examSchedule->examPackage?->status === ExamPackageStatus::Selesai;
        $canToggle = ! $isFinished && (
            $user->canMonitorAllRooms()
            || in_array((int) $examSchedule->room_id, $user->responsibleRoomIds(), true)
        );

        return [
            'id' => $examSchedule->id,
            'exam_package_id' => $examSchedule->exam_package_id,
            'package_name' => $examSchedule->examPackage?->name,
            'package_code' => $examSchedule->examPackage?->code,
            'subject' => $examSchedule->subject?->name ?? '-',
            'class' => $examSchedule->schoolClass?->name ?? '-',
            'room' => $examSchedule->room?->name ?? '-',
            'exam_date' => $examSchedule->exam_date?->toDateString(),
            'open_time' => substr((string) $examSchedule->open_time, 0, 5),
            'close_time' => substr((string) $examSchedule->close_time, 0, 5),
            'status' => $examSchedule->status->value,
            'status_label' => $examSchedule->status->label(),
            'can_toggle' => $canToggle,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMonitoringParticipant(
        ExamSchedule $examSchedule,
        ExamParticipant $participant,
        ?ExamAttempt $attempt,
        int $totalQuestions,
        Carbon $now,
    ): array {
        $answeredCount = $attempt?->answers
            ->filter(fn (ExamAnswer $answer): bool => $answer->answer !== null
                && $answer->answer !== ''
                && $answer->answer !== 'flagged')
            ->count() ?? 0;
        $isOnline = $attempt?->updated_at?->gte($now->copy()->subMinutes(5)) ?? false;
        $pendingEssayCount = $attempt?->answers
            ->filter(fn (ExamAnswer $answer): bool => $answer->question?->type?->value === 'esai'
                && $answer->answer !== null
                && trim($answer->answer) !== ''
                && $answer->score_awarded === null)
            ->count() ?? 0;

        return [
            'id' => "{$examSchedule->id}-{$participant->id}",
            'attempt_id' => $attempt?->id,
            'no' => (string) $participant->participant_number,
            'name' => $participant->student?->name ?? 'Peserta Ujian',
            'nisn' => $participant->student?->nisn ?? '-',
            'class_id' => $examSchedule->class_id,
            'class' => $examSchedule->schoolClass?->name ?? '-',
            'room' => $participant->room?->name ?? '-',
            'subject' => $examSchedule->subject?->name ?? '-',
            'progress' => [
                'current' => $answeredCount,
                'total' => $totalQuestions,
                'percent' => $totalQuestions > 0
                    ? (int) round($answeredCount / $totalQuestions * 100)
                    : 0,
            ],
            'connection' => $attempt === null
                ? 'not_started'
                : ($isOnline ? 'stable' : 'disconnected'),
            'last_activity' => $attempt?->updated_at?->toIso8601String(),
            'time_spent_seconds' => $attempt?->time_spent_seconds ?? 0,
            'flagged_count' => $attempt?->answers->where('is_flagged', true)->count() ?? 0,
            'status' => $attempt === null
                ? 'not_started'
                : ($attempt->status === ExamAttemptStatus::InProgress
                    ? ($isOnline ? 'active' : 'disconnected')
                    : 'submitted'),
            'can_extend_time' => $attempt?->status === ExamAttemptStatus::InProgress,
            'can_unlock' => $attempt?->isSubmitted() ?? false,
            'pending_essay_count' => $pendingEssayCount,
            'grade_url' => $pendingEssayCount > 0
                ? route('admin.exam-attempts.essays.index', $attempt)
                : null,
        ];
    }
}

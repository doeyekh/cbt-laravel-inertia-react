<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExamPackageStatus;
use App\Enums\ExamScheduleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkUpdateExamScheduleRequest;
use App\Http\Requests\Admin\StoreExamScheduleRequest;
use App\Http\Requests\Admin\UpdateExamScheduleRequest;
use App\Models\ExamPackage;
use App\Models\ExamParticipant;
use App\Models\ExamSchedule;
use App\Models\User;
use App\Repositories\Contracts\ExamScheduleRepositoryInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamScheduleController extends Controller
{
    public function __construct(
        private readonly ExamScheduleRepositoryInterface $examSchedules,
    ) {}

    /**
     * Store a newly created exam schedule.
     */
    public function store(StoreExamScheduleRequest $request, ExamPackage $examPackage): RedirectResponse
    {
        $this->authorizeScheduleManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);

        $examSchedule = $this->examSchedules->createForPackage(
            $examPackage,
            $request->validated(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Jadwal Ditambahkan',
            'description' => "Jadwal {$examSchedule->subject?->name} untuk {$examSchedule->schoolClass?->name} telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified exam schedule.
     */
    public function update(
        UpdateExamScheduleRequest $request,
        ExamPackage $examPackage,
        ExamSchedule $examSchedule,
    ): RedirectResponse {
        $this->authorizeScheduleManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);
        $this->ensureScheduleBelongsToPackage($examSchedule, $examPackage);

        $examSchedule = $this->examSchedules->update(
            $examSchedule,
            $request->validated(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Jadwal Diperbarui',
            'description' => "Jadwal {$examSchedule->subject?->name} untuk {$examSchedule->schoolClass?->name} telah diperbarui.",
        ]);
    }

    /**
     * Remove the specified exam schedule.
     */
    public function destroy(
        Request $request,
        ExamPackage $examPackage,
        ExamSchedule $examSchedule,
    ): RedirectResponse {
        $this->authorizeScheduleManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);
        $this->ensureScheduleBelongsToPackage($examSchedule, $examPackage);

        $this->examSchedules->delete($examSchedule);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Jadwal Dihapus',
            'description' => 'Jadwal ujian telah dihapus dari paket ini.',
        ]);
    }

    /**
     * Toggle the active status of the specified exam schedule.
     */
    public function toggleStatus(
        Request $request,
        ExamPackage $examPackage,
        ExamSchedule $examSchedule,
    ): RedirectResponse {
        $this->authorizeScheduleManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);
        $this->ensureScheduleBelongsToPackage($examSchedule, $examPackage);

        if ($examPackage->status === ExamPackageStatus::Selesai) {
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
     * Set the session and room for multiple exam schedules at once.
     */
    public function bulkUpdate(
        BulkUpdateExamScheduleRequest $request,
        ExamPackage $examPackage,
    ): RedirectResponse {
        $this->authorizeScheduleManage($request->user());
        $this->authorizeRecordAccess($request->user(), $examPackage);

        $data = $request->validated();

        $sessionId = isset($data['session_id']) ? (int) $data['session_id'] : null;
        $roomId = isset($data['room_id']) ? (int) $data['room_id'] : null;

        $session = null;
        $room = null;

        if ($sessionId !== null) {
            $session = $this->examSchedules->findSessionForSchool(
                $sessionId,
                (int) $examPackage->school_id,
            );

            if ($session === null) {
                return back()->withErrors(['session_id' => 'Sesi harus berasal dari sekolah paket ujian.']);
            }
        }

        if ($roomId !== null) {
            $room = $this->examSchedules->findRoomForSchool(
                $roomId,
                (int) $examPackage->school_id,
            );

            if ($room === null) {
                return back()->withErrors(['room_id' => 'Ruangan harus berasal dari sekolah paket ujian.']);
            }
        }

        $count = $this->examSchedules->bulkAssign(
            $examPackage,
            $data['schedule_ids'],
            $sessionId,
            $roomId,
        );

        if ($count === 0) {
            return back()->withErrors([
                'schedule_ids' => 'Jadwal ujian yang dipilih tidak ditemukan pada paket ini.',
            ]);
        }

        $parts = [];

        if ($session !== null) {
            $parts[] = "sesi {$session->name}";
        }

        if ($room !== null) {
            $parts[] = "ruangan {$room->name}";
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Sesi dan Ruang Diperbarui',
            'description' => "{$count} jadwal ujian telah diperbarui dengan ".implode(' dan ', $parts).'.',
        ]);
    }

    /**
     * Ensure the given schedule belongs to the package in the route.
     */
    private function ensureScheduleBelongsToPackage(ExamSchedule $examSchedule, ExamPackage $examPackage): void
    {
        if ((int) $examSchedule->exam_package_id !== (int) $examPackage->id) {
            abort(404);
        }
    }

    /**
     * Determine whether the user may make changes to exam schedules.
     */
    private function authorizeScheduleManage(?User $user): void
    {
        if ($user !== null && ($user->isAdministrator() || $user->isSchoolAdmin())) {
            return;
        }

        abort(403);
    }

    /**
     * Determine whether the user may access the given exam package.
     */
    private function authorizeRecordAccess(User $user, ExamPackage $examPackage): void
    {
        if (! in_array((int) $examPackage->school_id, $user->accessibleSchoolIds(), true)) {
            abort(403);
        }
    }

    /**
     * Print the attendance list for the given schedule.
     */
    public function printAttendance(Request $request, ExamSchedule $schedule): StreamedResponse
    {
        $this->authorizeScheduleManage($request->user());

        $schedule = $this->examSchedules->loadForPrint($schedule);

        $this->authorizeRecordAccess(
            $request->user(),
            $schedule->examPackage,
        );

        $participants = $this->examSchedules->participantsForPrint($schedule)
            ->map(function (ExamParticipant $participant): array {
                return [
                    'username' => $participant->username ?? '-',
                    'participant_number' => $participant->participant_number ?? '-',
                    'name' => $participant->student?->name ?? '-',
                ];
            })
            ->values()
            ->all();

        $options = new Options;
        $options->set([
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'chroot' => [
                public_path(),
                storage_path('app/public'),
            ],
            'defaultFont' => 'DejaVu Sans',
            'defaultPaperSize' => 'A4',
            'dpi' => 96,
            'isPhpEnabled' => false,
        ]);

        $dompdf = new Dompdf($options);

        $html = view('exam-packages.print-attendance', [
            'examPackage' => $schedule->examPackage,
            'schedule' => $schedule,
            'participants' => $participants,
            'print_date' => now()->format('d/m/Y H:i'),
        ])->render();

        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $canvas = $dompdf->getCanvas();
        $color = [0.35, 0.35, 0.4];

        $canvas->page_text(
            30,
            $canvas->get_height() - 24,
            'Daftar Hadir '.($schedule->examPackage->examType?->name ?? 'Ujian').' - '.($schedule->examPackage->school?->name ?? 'Sekolah'),
            'dejavu',
            8,
            $color,
        );

        $dompdf->render();

        $filename = 'Daftar-Hadir-'.($schedule->subject->name ?? 'Ujian').'-'.now()->format('Ymd').'.pdf';

        return response()->stream(
            fn () => print ($dompdf->output()),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]
        );
    }
}

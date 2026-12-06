<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExamAttendanceStatus;
use App\Http\Controllers\Admin\Concerns\AuthorizesExamParticipantAccess;
use App\Http\Controllers\Controller;
use App\Models\ClassMember;
use App\Models\ExamAttendance;
use App\Models\ExamSchedule;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    use AuthorizesExamParticipantAccess;

    public function __construct(
        private readonly AttendanceRepositoryInterface $attendances,
    ) {}

    /**
     * Display the attendance list for an exam schedule.
     */
    public function index(Request $request): Response
    {
        $this->authorizeExamParticipantAccess($request->user());

        $schoolIds = $request->user()->accessibleSchoolIds();

        $request->validate([
            'school_id' => ['nullable', 'integer'],
            'academic_year_id' => ['nullable', 'integer'],
            'class_id' => ['nullable', 'integer'],
            'session_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'exam_schedule_id' => ['nullable', 'integer', 'exists:exam_schedules,id'],
            'status' => ['nullable', 'string'],
        ]);

        $schoolId = (int) $request->integer('school_id');
        $academicYearId = (int) $request->integer('academic_year_id');
        $classId = (int) $request->integer('class_id');
        $sessionId = (int) $request->integer('session_id');
        $roomId = (int) $request->integer('room_id');
        $scheduleId = (int) $request->integer('exam_schedule_id');
        $statusFilter = $request->string('status')->toString();

        if ($schoolId > 0 && ! in_array($schoolId, $schoolIds, true)) {
            $schoolId = 0;
        }

        if ($academicYearId <= 0) {
            $academicYearId = (int) ($this->attendances->activeAcademicYear()?->id ?? 0);
        }

        $schedules = $this->attendances->schedules($schoolIds, [
            'academic_year_id' => $academicYearId,
            'class_id' => $classId,
            'session_id' => $sessionId,
            'room_id' => $roomId,
        ]);

        $participants = collect();
        $selectedSchedule = null;

        if ($scheduleId > 0) {
            $selectedSchedule = $schedules->firstWhere('id', $scheduleId);

            abort_unless($selectedSchedule !== null, 404);

            $this->authorizeParticipantSchoolAccess(
                $request->user(),
                (int) $selectedSchedule->examPackage?->school_id,
            );

            $classMembers = $this->attendances->classMembersFor($selectedSchedule);

            $existingAttendances = $this->attendances->attendancesFor($scheduleId)
                ->keyBy('exam_participant_id');

            $participants = $classMembers->map(function (ClassMember $classMember) use (
                $selectedSchedule,
                $existingAttendances,
            ): array {
                $student = $classMember->student;
                $participant = $this->attendances->participantFor($selectedSchedule, (int) $student->id);

                $attendance = $existingAttendances->get($participant?->id);

                return [
                    'participant_id' => $participant?->id,
                    'student_id' => $student->id,
                    'name' => $student->name,
                    'nisn' => $student->nisn,
                    'participant_number' => $participant?->participant_number ?? '-',
                    'class_name' => $classMember->schoolClass?->name,
                    'status' => $attendance?->status?->value ?? ExamAttendanceStatus::TidakHadir->value,
                    'check_in_time' => $attendance?->check_in_time?->toIso8601String(),
                    'has_credential' => $participant?->hasCredential() ?? false,
                ];
            });
        }

        $statuses = collect(ExamAttendanceStatus::cases())->map(fn (ExamAttendanceStatus $status): array => [
            'value' => $status->value,
            'label' => $status->label(),
        ])->values()->all();

        return Inertia::render('Admin/Attendance/Index', [
            'title' => 'Daftar Hadir Ujian',
            'schedules' => $schedules->map(fn (ExamSchedule $schedule): array => [
                'id' => $schedule->id,
                'subject' => $schedule->subject?->name,
                'class' => $schedule->schoolClass?->name,
                'session' => $schedule->session?->name,
                'room' => $schedule->room?->name,
                'exam_date' => $schedule->exam_date?->format('Y-m-d'),
                'open_time' => $schedule->open_time,
                'close_time' => $schedule->close_time,
                'package' => $schedule->examPackage?->name,
                'school' => $schedule->examPackage?->school?->name,
            ]),
            'selectedSchedule' => $selectedSchedule ? [
                'id' => $selectedSchedule->id,
                'subject' => $selectedSchedule->subject?->name,
                'class' => $selectedSchedule->schoolClass?->name,
                'session' => $selectedSchedule->session?->name,
                'room' => $selectedSchedule->room?->name,
                'exam_date' => $selectedSchedule->exam_date?->format('Y-m-d'),
                'open_time' => $selectedSchedule->open_time,
                'close_time' => $selectedSchedule->close_time,
                'package' => $selectedSchedule->examPackage?->name,
                'school' => $selectedSchedule->examPackage?->school?->name,
            ] : null,
            'participants' => $participants->values()->all(),
            'attendanceCount' => $participants->count(),
            'presentCount' => $participants->where('status', 'hadir')->count(),
            'statuses' => $statuses,
            'filters' => [
                'school_id' => $schoolId > 0 ? $schoolId : null,
                'academic_year_id' => $academicYearId > 0 ? $academicYearId : null,
                'class_id' => $classId > 0 ? $classId : null,
                'session_id' => $sessionId > 0 ? $sessionId : null,
                'room_id' => $roomId > 0 ? $roomId : null,
                'exam_schedule_id' => $scheduleId > 0 ? $scheduleId : null,
                'status' => $statusFilter !== '' ? $statusFilter : null,
            ],
            'schools' => $this->attendances->schoolOptions($schoolIds),
            'classes' => $this->attendances->classOptions($schoolIds, $academicYearId),
            'sessions' => $this->attendances->sessionOptions($schoolIds),
            'rooms' => $this->attendances->roomOptions($schoolIds),
            'activeAcademicYear' => $this->attendances->activeAcademicYear()?->only(['id', 'code', 'name']),
        ]);
    }

    /**
     * Bulk save attendance records for all participants of a schedule.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeExamParticipantAccess($request->user());

        $request->validate([
            'exam_schedule_id' => ['required', 'integer', 'exists:exam_schedules,id'],
            'attendances' => ['required', 'array'],
            'attendances.*' => ['array'],
            'attendances.*.exam_participant_id' => ['required', 'integer', 'exists:exam_participants,id'],
            'attendances.*.status' => ['required', 'string', 'in:'.implode(',', array_column(ExamAttendanceStatus::cases(), 'value'))],
        ]);

        $schedule = $this->attendances->findScheduleOrFail($request->integer('exam_schedule_id'));

        $this->authorizeParticipantSchoolAccess(
            $request->user(),
            (int) $schedule->examPackage?->school_id,
        );

        $saved = $this->attendances->saveAttendances($schedule, $request->array('attendances'));

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Kehadiran Disimpan',
            'description' => "{$saved} catatan kehadiran telah disimpan.",
        ]);
    }

    /**
     * Update the attendance status of a single participant.
     */
    public function update(Request $request, ExamAttendance $attendance): RedirectResponse
    {
        $this->authorizeExamParticipantAccess($request->user());

        $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_column(ExamAttendanceStatus::cases(), 'value'))],
        ]);

        $attendance = $this->attendances->loadParticipant($attendance);

        $this->authorizeParticipantAccess($request->user(), $attendance->participant);

        $status = (string) $request->string('status');

        $attendance = $this->attendances->update($attendance, [
            'status' => $status,
            'check_in_time' => $status === ExamAttendanceStatus::Hadir->value
                ? ($attendance->check_in_time ?? now())
                : null,
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Kehadiran Diperbarui',
            'description' => "Status kehadiran telah diperbarui menjadi {$attendance->status->label()}.",
        ]);
    }
}

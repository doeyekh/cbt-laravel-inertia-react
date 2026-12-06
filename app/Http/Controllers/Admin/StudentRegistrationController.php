<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStudentRegistrationRequest;
use App\Http\Requests\Admin\UpdateStudentRegistrationRequest;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentRegistration;
use App\Models\User;
use App\Repositories\Contracts\StudentRegistrationRepositoryInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class StudentRegistrationController extends Controller
{
    public function __construct(
        private readonly StudentRegistrationRepositoryInterface $registrations,
    ) {}

    /**
     * Display the school registrations of the given student.
     */
    public function index(Request $request, Student $student): Response
    {
        $this->authorizeStudentRecordAccess($request->user(), $student);

        $user = $request->user();

        $registrations = $this->registrations->forStudent($student)
            ->map(fn (StudentRegistration $registration): array => $this->presentRegistration($registration))
            ->all();

        $schools = $this->registrations->schoolOptions($user->accessibleSchoolIds());

        return Inertia::render('Students/Registrations', [
            'title' => 'Registrasi Siswa',
            'student' => [
                'id' => $student->id,
                'nisn' => $student->nisn,
                'name' => $student->name,
                'gender_label' => $student->gender->label(),
            ],
            'registrations' => $registrations,
            'schools' => $schools,
            'academicYears' => $this->academicYearOptions(),
            'canManage' => $user->isAdministrator() || $user->isSchoolAdmin(),
        ]);
    }

    /**
     * Search existing students that can be registered at the given school.
     */
    public function available(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null || (! $user->isAdministrator() && ! $user->isSchoolAdmin())) {
            abort(403);
        }

        $schoolId = $request->integer('school_id');

        if ($schoolId <= 0) {
            return response()->json([
                'message' => 'Sekolah wajib dipilih.',
            ], 422);
        }

        if (! in_array($schoolId, $user->accessibleSchoolIds(), true)) {
            abort(403);
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return response()->json(['data' => []]);
        }

        $students = $this->registrations->availableStudents(
            $user->accessibleSchoolIds(),
            $user->isAdministrator(),
            $schoolId,
            $search,
        );

        return response()->json([
            'data' => $students->map(function (Student $student): array {
                $registration = $student->registrations
                    ->firstWhere('status', RegistrationStatus::Aktif->value)
                    ?? $student->registrations->first();

                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'nisn' => $student->nisn,
                    'gender_label' => $student->gender->label(),
                    'photo_url' => $student->photo_path ? Storage::disk('public')->url($student->photo_path) : null,
                    'current_nis' => $registration?->nis,
                    'current_school_name' => $registration?->school?->name,
                    'current_school_code' => $registration?->school?->code,
                    'current_status' => $registration?->status->value,
                    'current_status_label' => $registration?->status->label(),
                    'has_active_registration' => $student->registrations
                        ->contains('status', RegistrationStatus::Aktif),
                ];
            })->values()->all(),
        ]);
    }

    /**
     * Store a new school registration for the student.
     */
    public function store(StoreStudentRegistrationRequest $request, Student $student): RedirectResponse
    {
        $this->authorizeStudentRecordManage($request->user(), $student);

        $activeAcademicYear = $this->registrations->activeAcademicYear();

        if ($activeAcademicYear === null) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Tahun Pelajaran Belum Aktif',
                'description' => 'Aktifkan tahun pelajaran terlebih dahulu sebelum menambah registrasi.',
            ]);
        }

        try {
            $status = RegistrationStatus::from((string) $request->validated('status'));

            $this->registrations->createForStudent(
                $student,
                [
                    'school_id' => $request->validated('school_id'),
                    'nis' => strtoupper(trim((string) $request->validated('nis'))),
                    'entry_academic_year_id' => $activeAcademicYear->id,
                    'exit_academic_year_id' => $status === RegistrationStatus::Aktif
                        ? null
                        : $request->validated('exit_academic_year_id'),
                    'status' => $status,
                    'registered_at' => now()->toDateString(),
                ],
                $status === RegistrationStatus::Aktif,
            );
        } catch (UniqueConstraintViolationException) {
            return back()
                ->withErrors(['school_id' => 'Data registrasi siswa tersebut sudah ada.'])
                ->withInput();
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Registrasi Ditambahkan',
            'description' => "Registrasi sekolah untuk \"{$student->name}\" telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified school registration.
     */
    public function update(UpdateStudentRegistrationRequest $request, Student $student, StudentRegistration $registration): RedirectResponse
    {
        $this->ensureRegistrationBelongsToStudent($registration, $student);
        $this->authorizeStudentRecordManage($request->user(), $student);

        try {
            $status = RegistrationStatus::from((string) $request->validated('status'));

            $this->registrations->updateForStudent(
                $registration,
                [
                    'school_id' => $request->validated('school_id'),
                    'nis' => strtoupper(trim((string) $request->validated('nis'))),
                    'entry_academic_year_id' => $request->validated('entry_academic_year_id'),
                    'exit_academic_year_id' => $status === RegistrationStatus::Aktif
                        ? null
                        : $request->validated('exit_academic_year_id'),
                    'status' => $status,
                ],
                $status === RegistrationStatus::Aktif,
            );
        } catch (UniqueConstraintViolationException) {
            return back()
                ->withErrors(['school_id' => 'Data registrasi siswa tersebut sudah ada.'])
                ->withInput();
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Registrasi Diperbarui',
            'description' => "Registrasi sekolah untuk \"{$student->name}\" telah diperbarui.",
        ]);
    }

    /**
     * Remove the specified school registration.
     */
    public function destroy(Request $request, Student $student, StudentRegistration $registration): RedirectResponse
    {
        $this->ensureRegistrationBelongsToStudent($registration, $student);
        $this->authorizeStudentRecordManage($request->user(), $student);

        if ($registration->status === RegistrationStatus::Aktif) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Tidak Dapat Dihapus',
                'description' => 'Registrasi masih aktif. Ubah statusnya terlebih dahulu sebelum menghapus.',
            ]);
        }

        if ($this->registrations->hasClassMemberInSchool($student, (int) $registration->school_id)) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Tidak Dapat Dihapus',
                'description' => 'Siswa masih tercatat sebagai anggota kelas di sekolah tersebut.',
            ]);
        }

        $this->registrations->delete($registration);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Registrasi Dihapus',
            'description' => "Registrasi sekolah untuk \"{$student->name}\" telah dihapus.",
        ]);
    }

    /**
     * Ensure the given registration belongs to the student in the route.
     */
    private function ensureRegistrationBelongsToStudent(StudentRegistration $registration, Student $student): void
    {
        if ((int) $registration->student_id !== (int) $student->id) {
            abort(404);
        }
    }

    /**
     * Determine whether the user may view the student's registrations.
     */
    private function authorizeStudentRecordAccess(?User $user, Student $student): void
    {
        if ($user === null) {
            abort(403);
        }

        if ($user->isAdministrator()) {
            return;
        }

        if ($user->isSchoolAdmin() || $user->isHeadmaster()) {
            $hasAccess = $this->registrations->hasRegistrationInSchools($student, $user->accessibleSchoolIds());

            if ($hasAccess) {
                return;
            }
        }

        abort(403);
    }

    /**
     * Determine whether the user may manage the student's registrations.
     */
    private function authorizeStudentRecordManage(User $user, Student $student): void
    {
        if ($user->isAdministrator()) {
            return;
        }

        if (! $user->isSchoolAdmin()) {
            abort(403);
        }

        $hasAccess = $this->registrations->hasRegistrationInSchools($student, $user->accessibleSchoolIds());

        if (! $hasAccess) {
            abort(403);
        }
    }

    /**
     * Transform a registration into its frontend representation.
     *
     * @return array<string, mixed>
     */
    private function presentRegistration(StudentRegistration $registration): array
    {
        return [
            'id' => $registration->id,
            'school_id' => $registration->school_id,
            'school_name' => $registration->school?->name,
            'school_code' => $registration->school?->code,
            'nis' => $registration->nis,
            'entry_academic_year_id' => $registration->entry_academic_year_id,
            'entry_academic_year_name' => $registration->entryAcademicYear?->name,
            'exit_academic_year_id' => $registration->exit_academic_year_id,
            'exit_academic_year_name' => $registration->exitAcademicYear?->name,
            'status' => $registration->status->value,
            'status_label' => $registration->status->label(),
            'registered_at' => $registration->registered_at?->toDateString(),
        ];
    }

    /**
     * Get the academic year options for the entry year selector.
     *
     * @return array<int, array<string, mixed>>
     */
    private function academicYearOptions(): array
    {
        return $this->registrations->academicYearOptions()
            ->map(fn (AcademicYear $academicYear): array => [
                'id' => $academicYear->id,
                'code' => $academicYear->code,
                'name' => $academicYear->name,
                'semester' => $academicYear->semester?->value,
                'semester_label' => $academicYear->semester?->label(),
                'is_active' => (bool) $academicYear->is_active,
            ])
            ->all();
    }
}

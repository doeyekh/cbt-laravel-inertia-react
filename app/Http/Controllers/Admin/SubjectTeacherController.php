<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubjectTeacherRequest;
use App\Http\Requests\Admin\UpdateSubjectTeacherRequest;
use App\Models\SchoolClass;
use App\Models\SubjectTeacher;
use App\Models\User;
use App\Repositories\Contracts\SubjectTeacherRepositoryInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SubjectTeacherController extends Controller
{
    public function __construct(
        private readonly SubjectTeacherRepositoryInterface $subjectTeachers,
    ) {}

    /**
     * Display a paginated listing of subject teachers for the given class.
     */
    public function index(Request $request, SchoolClass $schoolClass): Response
    {
        $this->authorizeSubjectTeacherAccess($request->user(), $schoolClass);

        $search = trim((string) $request->string('search'));

        $subjectTeachers = $this->subjectTeachers
            ->paginateFor($schoolClass, $search)
            ->through(fn (SubjectTeacher $subjectTeacher): array => $this->presentSubjectTeacher($subjectTeacher));

        $stats = $this->subjectTeachers->statsFor($schoolClass);
        $subjects = $this->subjectTeachers->subjectOptions();
        $teachers = $this->subjectTeachers->teacherOptions();
        $schoolClass = $this->subjectTeachers->loadClassContext($schoolClass);

        return Inertia::render('SubjectTeachers/Index', [
            'title' => 'Pembelajaran',
            'subjectTeachers' => $subjectTeachers,
            'schoolClass' => [
                'id' => $schoolClass->id,
                'code' => $schoolClass->code,
                'name' => $schoolClass->name,
                'academic_year_id' => $schoolClass->academic_year_id,
                'academic_year_code' => $schoolClass->academicYear?->code,
                'academic_year_name' => $schoolClass->academicYear?->name,
                'academic_year_semester_label' => $schoolClass->academicYear?->semester?->label(),
            ],
            'subjects' => $subjects,
            'teachers' => $teachers,
            'filters' => [
                'search' => $search,
            ],
            'stats' => $stats,
        ]);
    }

    /**
     * Store a newly created subject teacher assignment.
     */
    public function store(StoreSubjectTeacherRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeSubjectTeacherManage($request->user(), $schoolClass);

        try {
            $this->subjectTeachers->create([
                'school_class_id' => $schoolClass->id,
                'academic_year_id' => $schoolClass->academic_year_id,
                'subject_id' => $request->validated('subject_id'),
                'teacher_id' => $request->validated('teacher_id'),
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()
                ->withErrors([
                    'subject_id' => 'Mata pelajaran ini sudah memiliki guru pengampuh di kelas tersebut.',
                ])
                ->withInput();
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Ditambahkan',
            'description' => 'Guru pengampuh mata pelajaran telah ditentukan.',
        ]);
    }

    /**
     * Update the specified subject teacher assignment.
     */
    public function update(UpdateSubjectTeacherRequest $request, SchoolClass $schoolClass, SubjectTeacher $subjectTeacher): RedirectResponse
    {
        $this->ensureBelongsToClass($schoolClass, $subjectTeacher);
        $this->authorizeSubjectTeacherManage($request->user(), $schoolClass);

        $this->subjectTeachers->update($subjectTeacher, [
            'teacher_id' => $request->validated('teacher_id'),
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Diperbarui',
            'description' => 'Guru pengampuh mata pelajaran telah diperbarui.',
        ]);
    }

    /**
     * Toggle the active status of the specified subject teacher assignment.
     */
    public function toggleStatus(Request $request, SchoolClass $schoolClass, SubjectTeacher $subjectTeacher): RedirectResponse
    {
        $this->ensureBelongsToClass($schoolClass, $subjectTeacher);
        $this->authorizeSubjectTeacherManage($request->user(), $schoolClass);

        $this->subjectTeachers->update($subjectTeacher, [
            'is_active' => ! $subjectTeacher->is_active,
        ]);

        $isActive = (bool) $subjectTeacher->is_active;

        return back()->with('toast', [
            'type' => 'success',
            'title' => $isActive ? 'Penugasan Diaktifkan' : 'Penugasan Dinonaktifkan',
            'description' => 'Status guru pengampuh mata pelajaran berhasil diubah.',
        ]);
    }

    /**
     * Remove the specified subject teacher assignment.
     */
    public function destroy(Request $request, SchoolClass $schoolClass, SubjectTeacher $subjectTeacher): RedirectResponse
    {
        $this->ensureBelongsToClass($schoolClass, $subjectTeacher);
        $this->authorizeSubjectTeacherManage($request->user(), $schoolClass);

        if ($subjectTeacher->is_active) {
            return back()->with('toast', [
                'type' => 'error',
                'title' => 'Tidak Dapat Dihapus',
                'description' => 'Penugasan guru pengampuh masih aktif. Nonaktifkan terlebih dahulu sebelum menghapusnya.',
            ]);
        }

        $this->subjectTeachers->delete($subjectTeacher);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Berhasil Dihapus',
            'description' => 'Penugasan guru pengampuh mata pelajaran telah dihapus.',
        ]);
    }

    /**
     * Ensure the assignment belongs to the class from the route.
     */
    private function ensureBelongsToClass(SchoolClass $schoolClass, SubjectTeacher $subjectTeacher): void
    {
        if ((int) $subjectTeacher->school_class_id !== (int) $schoolClass->id) {
            abort(404);
        }
    }

    /**
     * Determine whether the user may access the subject teacher module.
     */
    private function authorizeSubjectTeacherAccess(?User $user, SchoolClass $schoolClass): void
    {
        if ($user === null) {
            abort(403);
        }

        if ($user->isAdministrator() || $user->isSchoolAdmin()) {
            return;
        }

        if (
            $user->isHeadmaster()
            && in_array($schoolClass->school_id, $user->accessibleSchoolIds())
        ) {
            return;
        }

        abort(403);
    }

    /**
     * Determine whether the user may make changes to subject teacher assignments.
     * Kepala sekolah (headmaster) hanya boleh melihat.
     */
    private function authorizeSubjectTeacherManage(User $user, SchoolClass $schoolClass): void
    {
        if ($user->isAdministrator()) {
            return;
        }

        if (
            $user->isSchoolAdmin()
            && in_array($schoolClass->school_id, $user->accessibleSchoolIds())
        ) {
            return;
        }

        abort(403);
    }

    /**
     * Transform a subject teacher into its frontend representation.
     *
     * @return array<string, mixed>
     */
    private function presentSubjectTeacher(SubjectTeacher $subjectTeacher): array
    {
        return [
            'id' => $subjectTeacher->id,
            'subject_id' => $subjectTeacher->subject_id,
            'subject_code' => $subjectTeacher->subject?->code,
            'subject_name' => $subjectTeacher->subject?->name,
            'teacher_id' => $subjectTeacher->teacher_id,
            'teacher_name' => $subjectTeacher->teacher?->name,
            'teacher_email' => $subjectTeacher->teacher?->email,
            'academic_year_id' => $subjectTeacher->academic_year_id,
            'academic_year_code' => $subjectTeacher->academicYear?->code,
            'academic_year_name' => $subjectTeacher->academicYear?->name,
            'academic_year_semester_label' => $subjectTeacher->academicYear?->semester?->label(),
            'is_active' => (bool) $subjectTeacher->is_active,
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Admin\Concerns\PresentsQuestionBank;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreQuestionBankRequest;
use App\Http\Requests\Admin\UpdateQuestionBankRequest;
use App\Models\QuestionBank;
use App\Models\User;
use App\Repositories\Contracts\QuestionBankRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QuestionBankController extends Controller
{
    use PresentsQuestionBank;

    public function __construct(
        private readonly QuestionBankRepositoryInterface $questionBanks,
    ) {}

    /**
     * Display a paginated listing of question banks.
     */
    public function index(Request $request): Response
    {
        $this->authorizeQuestionBankAccess($request->user());

        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'school_id' => ['nullable', 'integer', 'min:1'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        if ($user->isAdministrator()) {
            $schools = $this->questionBanks->allSchoolOptions();
            $accessibleSchoolIds = $schools->pluck('id')->map(fn ($id): int => (int) $id)->all();
        } else {
            $accessibleSchoolIds = $user->accessibleSchoolIds();
            $schools = $this->questionBanks->schoolOptions($accessibleSchoolIds);
        }

        $search = trim($filters['search'] ?? '');
        $schoolFilter = $filters['school_id'] ?? null;
        $subjectFilter = $filters['subject_id'] ?? null;
        $statusFilter = $filters['status'] ?? null;

        $activeAcademicYear = $this->questionBanks->activeAcademicYear();
        $activeAcademicYearId = (int) ($activeAcademicYear?->id ?? 0);
        $isRestrictedGuru = $user->isRestrictedGuru();
        $isScopedGuru = $this->shouldScopeGuru($user, $activeAcademicYearId);
        $taughtSubjectIds = $isRestrictedGuru ? $user->taughtSubjectIds($activeAcademicYearId) : [];
        $taughtClassIds = $isRestrictedGuru ? $user->taughtClassIds(null, $activeAcademicYearId) : [];

        $subjectOptions = $this->questionBanks->subjectOptionsBySchool(
            $accessibleSchoolIds,
            $activeAcademicYearId,
            $user,
            $isScopedGuru,
        );

        $allowedAssignments = $isRestrictedGuru
            ? $this->buildAllowedAssignments($subjectOptions)
            : [];

        $repositoryFilters = [
            'search' => $search,
            'school_id' => $schoolFilter,
            'subject_id' => $subjectFilter,
            'status' => $statusFilter,
            'academic_year_id' => $activeAcademicYearId,
            'is_restricted_guru' => $isRestrictedGuru,
            'allowed_assignments' => $allowedAssignments,
        ];

        $subjects = $this->questionBanks->subjectOptions($isRestrictedGuru, $taughtSubjectIds);
        $examTypes = $this->questionBanks->examTypeOptions($accessibleSchoolIds);

        ['paginator' => $paginator, 'stats' => $stats] = $this->questionBanks->paginateWithStats(
            $accessibleSchoolIds,
            $repositoryFilters,
            10,
            $activeAcademicYear === null,
        );

        $lookups = [
            'schools' => $schools->keyBy('id'),
            'subjects' => $subjects->keyBy('id'),
            'examTypes' => $examTypes->keyBy('id'),
            'academicYear' => $activeAcademicYear,
        ];

        $questionBanks = $paginator->through(
            fn (QuestionBank $questionBank): array => $this->presentQuestionBank($questionBank, $lookups)
        );

        return Inertia::render('QuestionBanks/Index', [
            'title' => 'Bank Soal',
            'questionBanks' => $questionBanks,
            'schools' => $schools,
            'subjects' => $subjects,
            'subjectOptions' => $subjectOptions,
            'examTypes' => $examTypes,
            'classes' => $this->questionBanks->classOptions(
                $accessibleSchoolIds,
                $activeAcademicYearId,
                $isRestrictedGuru,
                $taughtClassIds,
            ),
            'activeAcademicYear' => $activeAcademicYear === null ? null : [
                'id' => $activeAcademicYear->id,
                'code' => $activeAcademicYear->code,
                'name' => $activeAcademicYear->name,
            ],
            'types' => $this->typeOptions(),
            'filters' => [
                'search' => $search,
                'school_id' => $schoolFilter > 0 ? $schoolFilter : null,
                'subject_id' => $subjectFilter > 0 ? $subjectFilter : null,
                'status' => in_array($statusFilter, ['active', 'inactive'], true) ? $statusFilter : null,
            ],
            'stats' => $stats,
        ]);
    }

    /**
     * Store a newly created question bank.
     */
    public function store(StoreQuestionBankRequest $request): RedirectResponse
    {
        $this->authorizeQuestionBankManage($request->user());

        $data = $request->validated();

        $this->authorizeSchoolAccess($request->user(), (int) $data['school_id']);
        $this->authorizeSubjectClassScope(
            $request->user(),
            (int) $data['subject_id'],
            array_map('intval', $data['class_ids']),
        );

        $questionBank = $this->questionBanks->create([
            'school_id' => (int) $data['school_id'],
            'subject_id' => (int) $data['subject_id'],
            'academic_year_id' => $this->activeAcademicYearId(),
            'exam_type_id' => isset($data['exam_type_id']) ? (int) $data['exam_type_id'] : null,
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'pilihan_ganda_count' => (int) $data['pilihan_ganda_count'],
            'pilihan_ganda_kompleks_count' => (int) $data['pilihan_ganda_kompleks_count'],
            'menjodohkan_count' => (int) $data['menjodohkan_count'],
            'isian_count' => (int) $data['isian_count'],
            'esai_count' => (int) $data['esai_count'],
            'pilihan_ganda_score' => (float) $data['pilihan_ganda_score'],
            'pilihan_ganda_kompleks_score' => (float) $data['pilihan_ganda_kompleks_score'],
            'menjodohkan_score' => (float) $data['menjodohkan_score'],
            'isian_score' => (float) $data['isian_score'],
            'esai_score' => (float) $data['esai_score'],
            'pilihan_ganda_option_count' => (int) $data['pilihan_ganda_option_count'],
            'pilihan_ganda_kompleks_option_count' => (int) $data['pilihan_ganda_kompleks_option_count'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ], $data['class_ids']);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Bank Soal Ditambahkan',
            'description' => "Bank soal \"{$questionBank->name}\" (kode {$questionBank->code}) telah ditambahkan.",
        ]);
    }

    /**
     * Update the specified question bank.
     */
    public function update(UpdateQuestionBankRequest $request, QuestionBank $questionBank): RedirectResponse
    {
        $this->authorizeQuestionBankManage($request->user());
        $this->authorizeRecordAccess($request->user(), $questionBank);

        $data = $request->validated();

        $this->authorizeSchoolAccess($request->user(), (int) $data['school_id']);

        $classIds = array_key_exists('class_ids', $data)
            ? array_map('intval', $data['class_ids'])
            : $this->questionBanks->classIdsFor($questionBank);

        $this->authorizeSubjectClassScope(
            $request->user(),
            (int) $data['subject_id'],
            $classIds,
            $questionBank,
        );

        $this->questionBanks->update($questionBank, [
            'school_id' => (int) $data['school_id'],
            'subject_id' => (int) $data['subject_id'],
            'exam_type_id' => array_key_exists('exam_type_id', $data)
                ? $data['exam_type_id']
                : $questionBank->exam_type_id,
            'code' => isset($data['code']) ? strtoupper(trim((string) $data['code'])) : $questionBank->code,
            'name' => isset($data['name']) ? trim((string) $data['name']) : $questionBank->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $questionBank->description,
            'pilihan_ganda_count' => $data['pilihan_ganda_count'] ?? $questionBank->pilihan_ganda_count,
            'pilihan_ganda_kompleks_count' => $data['pilihan_ganda_kompleks_count'] ?? $questionBank->pilihan_ganda_kompleks_count,
            'menjodohkan_count' => $data['menjodohkan_count'] ?? $questionBank->menjodohkan_count,
            'isian_count' => $data['isian_count'] ?? $questionBank->isian_count,
            'esai_count' => $data['esai_count'] ?? $questionBank->esai_count,
            'pilihan_ganda_score' => $data['pilihan_ganda_score'] ?? $questionBank->pilihan_ganda_score,
            'pilihan_ganda_kompleks_score' => $data['pilihan_ganda_kompleks_score'] ?? $questionBank->pilihan_ganda_kompleks_score,
            'menjodohkan_score' => $data['menjodohkan_score'] ?? $questionBank->menjodohkan_score,
            'isian_score' => $data['isian_score'] ?? $questionBank->isian_score,
            'esai_score' => $data['esai_score'] ?? $questionBank->esai_score,
            'pilihan_ganda_option_count' => $data['pilihan_ganda_option_count'] ?? $questionBank->pilihan_ganda_option_count,
            'pilihan_ganda_kompleks_option_count' => $data['pilihan_ganda_kompleks_option_count'] ?? $questionBank->pilihan_ganda_kompleks_option_count,
            'is_active' => $data['is_active'] ?? $questionBank->is_active,
        ], $data['class_ids'] ?? null);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Bank Soal Diperbarui',
            'description' => "Bank soal \"{$questionBank->name}\" (kode {$questionBank->code}) telah diperbarui.",
        ]);
    }

    /**
     * Remove the specified question bank.
     */
    public function destroy(Request $request, QuestionBank $questionBank): RedirectResponse
    {
        $this->authorizeQuestionBankManage($request->user());
        $this->authorizeRecordAccess($request->user(), $questionBank);

        $name = $questionBank->name;

        $this->questionBanks->delete($questionBank);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Bank Soal Dihapus',
            'description' => "Bank soal \"{$name}\" telah dihapus.",
        ]);
    }

    /**
     * Build allowed school-subject-class triples for a restricted guru.
     *
     * @param  array<int, array{school_id: int, subject_ids: array<int, int>, class_ids_by_subject?: array<string, array<int, int>>}>  $subjectOptions
     * @return array<int, array{school_id: int, subject_id: int, class_ids: array<int, int>}>
     */
    private function buildAllowedAssignments(array $subjectOptions): array
    {
        $allowedAssignments = [];

        foreach ($subjectOptions as $option) {
            foreach ($option['subject_ids'] as $subjectId) {
                $classIds = $option['class_ids_by_subject'][(string) $subjectId] ?? [];

                // Abaikan mata pelajaran yang tidak memiliki kelas ampuan.
                if ($classIds === []) {
                    continue;
                }

                $allowedAssignments[] = [
                    'school_id' => $option['school_id'],
                    'subject_id' => $subjectId,
                    'class_ids' => $classIds,
                ];
            }
        }

        return $allowedAssignments;
    }

    /**
     * Determine whether the user may access the question bank module.
     */
    private function authorizeQuestionBankAccess(?User $user): void
    {
        if ($user === null) {
            abort(403);
        }

        if (! $user->isAdministrator() && ! $user->isGuru() && ! $user->isHeadmaster() && ! $user->isSchoolAdmin()) {
            abort(403);
        }
    }

    /**
     * Determine whether the user may make changes to question banks.
     */
    private function authorizeQuestionBankManage(User $user): void
    {
        if ($user->isAdministrator() || $user->isSchoolAdmin() || $user->isRestrictedGuru()) {
            return;
        }

        if ($user->isGuru() && $user->hasActiveTeachingAssignments($this->activeAcademicYearId())) {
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
     * Determine whether the user may access the given question bank.
     */
    private function authorizeRecordAccess(User $user, QuestionBank $questionBank): void
    {
        $this->authorizeSchoolAccess($user, (int) $questionBank->school_id);

        $academicYearId = (int) $questionBank->academic_year_id;

        if (! $this->shouldScopeGuru($user, $academicYearId)) {
            return;
        }

        $allowedClassIds = $user->taughtClassIds((int) $questionBank->subject_id, $academicYearId);
        $bankClassIds = $this->questionBanks->classIdsFor($questionBank);

        if (array_intersect($bankClassIds, $allowedClassIds) === []) {
            abort(403, 'Anda hanya dapat mengakses bank soal untuk mata pelajaran dan kelas yang Anda ampu.');
        }
    }

    /**
     * Determine whether the guru may manage the subject and the selected classes.
     *
     * @param  array<int, int>  $classIds
     */
    private function authorizeSubjectClassScope(
        User $user,
        int $subjectId,
        array $classIds,
        ?QuestionBank $questionBank = null,
    ): void {
        $academicYearId = (int) ($questionBank?->academic_year_id ?? $this->activeAcademicYearId());

        if (! $this->shouldScopeGuru($user, $academicYearId)) {
            return;
        }

        if (! in_array($subjectId, $user->taughtSubjectIds($academicYearId), true)) {
            abort(403, 'Anda hanya dapat mengelola bank soal mata pelajaran yang Anda ampu.');
        }

        $allowedClassIds = $user->taughtClassIds($subjectId, $academicYearId);

        if ($questionBank !== null && (int) $questionBank->subject_id === $subjectId) {
            $allowedClassIds = array_values(array_unique([
                ...$allowedClassIds,
                ...$this->questionBanks->classIdsFor($questionBank),
            ]));
        }

        if (array_diff($classIds, $allowedClassIds) !== []) {
            abort(403, 'Anda hanya dapat memilih kelas yang Anda ampu untuk mata pelajaran ini.');
        }
    }

    /**
     * Determine whether the guru's access must be limited to the subjects and classes they teach.
     */
    private function shouldScopeGuru(User $user, int $academicYearId): bool
    {
        if ($user->isSchoolAdmin() || $user->isHeadmaster()) {
            return false;
        }

        if ($user->isRestrictedGuru()) {
            return true;
        }

        return $user->isGuru() && $user->hasActiveTeachingAssignments($academicYearId);
    }

    /**
     * Get the id of the academic year a new question bank must belong to.
     */
    private function activeAcademicYearId(): int
    {
        return (int) ($this->questionBanks->activeAcademicYear()?->id ?? 0);
    }

    /**
     * Get the question type options used by the composition inputs.
     *
     * @return array<int, array{value: string, label: string, count_field: string}>
     */
    private function typeOptions(): array
    {
        return array_map(
            fn (QuestionType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'count_field' => $type->countColumn(),
            ],
            QuestionType::cases(),
        );
    }
}

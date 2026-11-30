<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExamAttemptStatus;
use App\Exports\LegerGradeExport;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegerGradeController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Legers/Index', $this->buildData($request));
    }

    public function pdf(Request $request): StreamedResponse
    {
        $data = $this->buildData($request);

        // Direktori temporary mPDF
        $tempDir = storage_path('app/mpdf/temp');

        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        // Konfigurasi mPDF
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            // 'format' => 'A4-L',

            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 16,
            'margin_bottom' => 10,

            'margin_header' => 4,
            'margin_footer' => 5,

            'default_font' => 'dejavusans',
            'default_font_size' => 8,

            'tempDir' => storage_path('app/mpdf/temp'),

            'autoScriptToLang' => true,
            'autoLangToFont' => true,

            'useSubstitutions' => true,
        ]);

        // Informasi dokumen
        $mpdf->SetTitle('Leger Nilai');
        $mpdf->SetAuthor(config('app.name'));
        $mpdf->SetCreator(config('app.name'));

        // Logo
        $logoPath = public_path('img/logo.png');
        $logoPath = is_file($logoPath) ? $logoPath : null;

        $labels = $data['filters']['labels'] ?? [];

        // Kop halaman konten: logo di paling kiri, identitas sekolah di sebelahnya.
        foreach ($data['school_reports'] ?? [] as $schoolReport) {
            $mpdf->DefHTMLHeaderByName(
                'legerKop'.$schoolReport['id'],
                view('leger-grades.header', [
                    'school' => $schoolReport['name'],
                    'academic_year' => $labels['academic_year'] ?? '-',
                    'exam_type' => $labels['exam_type'] ?? '-',
                    'logo_path' => $logoPath,
                ])->render()
            );
        }

        // Render Blade
        $html = view('leger-grades.pdf', [
            'title' => 'Leger Nilai',
            'logo_path' => $logoPath,
            'institution_name' => $labels['school'] ?? 'Seluruh Lembaga',
            'rows' => $data['rows'],
            'columns' => $data['columns'],
            'schools' => $data['school_reports'] ?? [],
            'summary' => $data['summary'],
            'filters' => $data['filters'],
            'print_date' => now()->format('d/m/Y H:i'),
            'data' => $data['schools'],
        ])->render();

        // Generate PDF
        $mpdf->WriteHTML($html);

        $filename = 'Leger-Nilai-'.now()->format('Ymd-His').'.pdf';

        // Output PDF ke browser
        return response()->stream(
            static function () use ($mpdf, $filename): void {
                echo $mpdf->Output(
                    $filename,
                    Destination::STRING_RETURN
                );
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Cache-Control' => 'private, max-age=0, must-revalidate',
            ],
        );
    }

    public function pdfDompdf(Request $request): StreamedResponse
    {
        $data = $this->buildData($request);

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

        $logoPath = public_path('img/logo.png');
        $labels = $data['filters']['labels'] ?? [];

        $html = view('leger-grades.pdf', [
            'title' => 'Leger Nilai',
            'logo_path' => is_file($logoPath) ? $logoPath : null,
            'institution_name' => $labels['school'] ?? 'Seluruh Lembaga',
            'rows' => $data['rows'],
            'columns' => $data['columns'],
            'schools' => $data['school_reports'] ?? [],
            'summary' => $data['summary'],
            'filters' => $data['filters'],
            'print_date' => now()->format('d/m/Y H:i'),
            'data' => $data['schools'],
        ])->render();

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = 'Leger-Nilai-'.now()->format('Ymd-His').'.pdf';

        return response()->stream(
            static function () use ($dompdf): void {
                echo $dompdf->output();
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ],
        );
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = $this->buildData($request);

        return Excel::download(
            new LegerGradeExport(collect($data['rows']), collect($data['columns'])),
            'Leger-Nilai-'.now()->format('Ymd').'.xlsx',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildData(Request $request): array
    {
        $filters = $this->validatedFilters($request);

        $user = $request->user();

        $isAdministrator = $user?->isAdministrator() === true;

        // ---------------------------------------------------------
        // 1. Tentukan cakupan sekolah berdasarkan hak akses.
        // ---------------------------------------------------------

        $accessibleSchoolIds = $user->accessibleSchoolIds();

        // Administrator dapat mengakses seluruh sekolah.
        if ($isAdministrator) {
            $accessibleSchoolIds = School::query()->pluck('id')->all();
        }

        $accessibleSchoolIds = array_values(
            array_unique(
                array_map('intval', $accessibleSchoolIds)
            )
        );

        $lockedSchoolId = $this->lockedSchoolId($request);

        $schoolIds = $lockedSchoolId !== null
            ? [$lockedSchoolId]
            : $accessibleSchoolIds;

        if ($schoolIds === [] && ! $isAdministrator) {
            abort(403, 'Tidak ada sekolah yang dapat diakses.');
        }

        // Validasi sekolah terkunci.
        if ($lockedSchoolId !== null) {
            if (! in_array((int) $lockedSchoolId, $accessibleSchoolIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke sekolah tersebut.');
            }

            $filters['school_id'] = $lockedSchoolId;
        } elseif (
            $filters['school_id'] !== null
            && ! in_array((int) $filters['school_id'], $schoolIds, true)
        ) {
            abort(403, 'Anda tidak memiliki akses ke sekolah tersebut.');
        }

        $filters['school_is_locked'] = $lockedSchoolId !== null;

        // ---------------------------------------------------------
        // 2. Data sekolah.
        // Jika filter sekolah kosong, ambil semua sekolah
        // yang dapat diakses pengguna.
        // ---------------------------------------------------------

        $schools = School::query()
            ->with([
                'headmaster:id,name',
                'admin:id,name',
            ])
            ->whereIn('id', $schoolIds)
            ->when(
                $filters['school_id'] !== null,
                fn ($query) => $query->where('id', $filters['school_id'])
            )
            ->orderBy('name')
            ->get(['id', 'name', 'headmaster_id', 'admin_id']);

        // ---------------------------------------------------------
        // 3. Data tahun ajaran.
        // ---------------------------------------------------------

        $academicYears = AcademicYear::query()
            ->orderByDesc('is_active')
            ->orderByDesc('code')
            ->get(['id', 'code', 'name', 'semester', 'is_active'])
            ->map(fn (AcademicYear $academicYear): array => [
                'id' => $academicYear->id,
                'name' => $academicYear->name,
                'semester_label' => $academicYear->semester?->label(),
                'is_active' => (bool) $academicYear->is_active,
            ])
            ->values();

        // ---------------------------------------------------------
        // 4. Data kelas.
        // Jika filter kelas kosong, ambil semua kelas yang
        // memiliki jadwal ujian dalam cakupan sekolah.
        // ---------------------------------------------------------

        $classes = SchoolClass::query()
            ->whereHas(
                'examSchedules.examPackage',
                fn ($query) => $query
                    ->whereIn('school_id', $schoolIds)
                    ->when(
                        $filters['school_id'] !== null,
                        fn ($query) => $query->where(
                            'school_id',
                            $filters['school_id']
                        )
                    )
            )
            ->orderBy('name')
            ->get(['id', 'name']);

        // ---------------------------------------------------------
        // 5. Data mata pelajaran.
        // ---------------------------------------------------------

        $subjects = Subject::query()
            ->whereHas(
                'examSchedules.examPackage',
                fn ($query) => $query
                    ->whereIn('school_id', $schoolIds)
                    ->when(
                        $filters['school_id'] !== null,
                        fn ($query) => $query->where(
                            'school_id',
                            $filters['school_id']
                        )
                    )
            )
            ->orderBy('name')
            ->get(['id', 'name']);

        // ---------------------------------------------------------
        // 6. Data jenis ujian.
        // ---------------------------------------------------------

        $examTypes = ExamType::query()
            ->whereIn('school_id', $schoolIds)
            ->when(
                $filters['school_id'] !== null,
                fn ($query) => $query->where(
                    'school_id',
                    $filters['school_id']
                )
            )
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        // ---------------------------------------------------------
        // 7. Tentukan tahun ajaran default.
        // ---------------------------------------------------------

        if ($filters['academic_year_id'] === null) {
            $activeAcademicYear = $academicYears->firstWhere('is_active', true);
            $firstAcademicYear = $academicYears->first();

            $filters['academic_year_id'] = $activeAcademicYear['id']
                ?? $firstAcademicYear['id']
                ?? null;
        }

        // ---------------------------------------------------------
        // 8. Tentukan jenis ujian default.
        // ---------------------------------------------------------

        if ($filters['exam_type_id'] === null) {
            $filters['exam_type_id'] = $examTypes->firstWhere('is_active', true)?->id
                ?? $examTypes->first()?->id;
        }

        $hasRequiredFilters = $filters['academic_year_id'] !== null
            && $filters['exam_type_id'] !== null;

        $filters['required_filters_selected'] = $hasRequiredFilters;

        // ---------------------------------------------------------
        // 9. Ambil nilai filter.
        // ---------------------------------------------------------

        $schoolId = $filters['school_id'];
        $academicYearId = $filters['academic_year_id'];
        $classId = $filters['class_id'];
        $subjectId = $filters['subject_id'];
        $examTypeId = $filters['exam_type_id'];
        $search = $filters['search'];

        // ---------------------------------------------------------
        // 10. Query nilai ujian.
        // ---------------------------------------------------------

        $attemptsQuery = ExamAttempt::query()
            ->select([
                'exam_attempts.id',
                'exam_attempts.exam_participant_id',
                'exam_attempts.exam_schedule_id',
                'exam_attempts.exam_package_id',
                'exam_attempts.status',
                'exam_attempts.score',
                'exam_attempts.max_score',
            ])
            ->with([
                'participant:id,student_id,school_id,academic_year_id,participant_number',
                'participant.student:id,name,nisn',
                'examSchedule:id,class_id,subject_id',
                'examSchedule.schoolClass:id,name',
                'examSchedule.subject:id,name',
                'examPackage:id,school_id,academic_year_id,exam_type_id,name,code',
                'examPackage.school:id,name',
                'examPackage.examType:id,name',
            ])
            ->whereNotNull('exam_attempts.score')
            ->whereIn('exam_attempts.status', [
                ExamAttemptStatus::Submitted->value,
                ExamAttemptStatus::Graded->value,
            ])
            ->whereHas('examPackage', function ($query) use (
                $schoolIds,
                $schoolId,
                $academicYearId,
                $examTypeId,
            ): void {
                $query
                    ->whereIn('school_id', $schoolIds)
                    ->when(
                        $schoolId !== null,
                        fn ($query) => $query->where('school_id', $schoolId)
                    )
                    ->when(
                        $academicYearId !== null,
                        fn ($query) => $query->where('academic_year_id', $academicYearId)
                    )
                    ->when(
                        $examTypeId !== null,
                        fn ($query) => $query->where('exam_type_id', $examTypeId)
                    );
            })
            ->whereHas('examSchedule', function ($query) use (
                $classId,
                $subjectId,
            ): void {
                $query
                    ->when(
                        $classId !== null,
                        fn ($query) => $query->where('class_id', $classId)
                    )
                    ->when(
                        $subjectId !== null,
                        fn ($query) => $query->where('subject_id', $subjectId)
                    );
            })
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->whereHas('participant.student', function ($query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('nisn', 'like', "%{$search}%");
                        })
                        ->orWhereHas('participant', function ($query) use ($search): void {
                            $query->where(
                                'participant_number',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            })
            ->orderBy('exam_participant_id')
            ->orderBy('exam_schedule_id');

        $attempts = $hasRequiredFilters
            ? $attemptsQuery->get()
            : collect();

        // ---------------------------------------------------------
        // 11. Kelompokkan nilai berdasarkan peserta.
        // ---------------------------------------------------------

        $columns = collect();
        $grouped = collect();

        foreach ($attempts as $attempt) {
            $participant = $attempt->participant;
            $student = $participant?->student;
            $schedule = $attempt->examSchedule;
            $subject = $schedule?->subject;

            if ($participant === null || $student === null || $subject === null) {
                continue;
            }

            $attemptSchoolId = $attempt->examPackage?->school_id;
            $attemptClassId = $schedule->class_id;

            $key = $participant->id;

            if (! $grouped->has($key)) {
                $grouped->put($key, [
                    'participant_id' => $participant->id,
                    'student_id' => $student->id,
                    'school_id' => $attemptSchoolId,
                    'school' => $attempt->examPackage?->school?->name ?? '-',
                    'class_id' => $attemptClassId,
                    'class' => $schedule->schoolClass?->name ?? '-',
                    'participant_number' => $participant->participant_number,
                    'nisn' => $student->nisn,
                    'name' => $student->name,
                    'scores' => [],
                    'average' => null,
                    'completed_count' => 0,
                    'passed_count' => 0,
                ]);
            }

            $percentage = $attempt->scorePercentage();

            if ($percentage === null) {
                continue;
            }

            $columns->put($subject->id, $subject->name);

            $row = $grouped->get($key);

            $row['scores'][$subject->id] ??= [
                'total' => 0.0,
                'count' => 0,
            ];

            $row['scores'][$subject->id]['total'] += $percentage;
            $row['scores'][$subject->id]['count']++;
            $row['completed_count']++;

            if ($percentage >= 70) {
                $row['passed_count']++;
            }

            $grouped->put($key, $row);
        }

        // ---------------------------------------------------------
        // 12. Urutkan kolom mata pelajaran.
        // ---------------------------------------------------------

        $columns = $columns->sortBy(
            fn (string $name): string => $name
        );

        // ---------------------------------------------------------
        // 13. Bentuk nilai akhir masing-masing siswa.
        // ---------------------------------------------------------

        $rows = $grouped
            ->map(function (array $row) use ($columns): array {
                $scores = [];
                $values = [];

                foreach ($columns as $subjectId => $subjectName) {
                    $entry = $row['scores'][$subjectId] ?? null;

                    $value = $entry !== null && $entry['count'] > 0
                        ? round($entry['total'] / $entry['count'], 2)
                        : null;

                    $scores[(string) $subjectId] = $value;

                    if ($value !== null) {
                        $values[] = $value;
                    }
                }

                $row['scores'] = $scores;

                $row['average'] = $values !== []
                    ? round(collect($values)->avg(), 2)
                    : null;

                return $row;
            })
            ->values()
            ->sortBy('name')
            ->values()
            ->all();

        // ---------------------------------------------------------
        // 14. Bentuk kolom untuk Blade.
        // ---------------------------------------------------------

        $columnProps = $columns
            ->map(fn (string $name, int $id): array => [
                'id' => $id,
                'name' => $name,
            ])
            ->values()
            ->all();

        // ---------------------------------------------------------
        // 15. Statistik keseluruhan.
        // ---------------------------------------------------------

        $summary = $this->summarizeRows(
            $rows,
            count($columnProps)
        );

        // ---------------------------------------------------------
        // 16. Kelompokkan siswa berdasarkan sekolah dan kelas.
        // ---------------------------------------------------------

        $schoolGroups = collect($rows)
            ->groupBy('school_id')
            ->map(function ($schoolRows): array {
                $firstStudent = $schoolRows->first();

                $classesData = $schoolRows
                    ->groupBy('class_id')
                    ->map(function ($classRows): array {
                        $firstStudent = $classRows->first();

                        $students = $classRows
                            ->sortBy('name')
                            ->values()
                            ->all();

                        return [
                            'id' => $firstStudent['class_id'],
                            'name' => $firstStudent['class'],
                            'summary' => $this->summarizeRows($students),
                            'students' => $students,
                        ];
                    })
                    ->sortBy('name')
                    ->values()
                    ->all();

                return [
                    'id' => $firstStudent['school_id'],
                    'name' => $firstStudent['school'],
                    'summary' => $this->summarizeRows(
                        $schoolRows->values()->all()
                    ),
                    'classes' => $classesData,
                ];
            })
            ->keyBy('id');

        // Setiap sekolah yang dapat diakses selalu mendapat laporan sendiri,
        // termasuk sekolah yang belum memiliki data nilai.

        $emptySummary = $this->summarizeRows([]);

        $schoolReports = $schools
            ->map(function (School $school) use ($schoolGroups, $emptySummary): array {
                $group = $schoolGroups->get($school->id);

                return [
                    'id' => $school->id,
                    'name' => $school->name,
                    'headmaster_name' => $school->headmaster?->name,
                    'admin_name' => $school->admin?->name,
                    'summary' => $group['summary'] ?? $emptySummary,
                    'classes' => $group['classes'] ?? [],
                ];
            })
            ->values()
            ->all();

        // ---------------------------------------------------------
        // 17. Label sekolah dan kelas terkunci.
        // ---------------------------------------------------------

        $lockedClassLabel = $lockedSchoolId !== null
            && $filters['class_id'] === null
            ? (
                collect($rows)
                    ->pluck('class')
                    ->filter()
                    ->unique()
                    ->sort()
                    ->implode(', ') ?: '-'
            )
            : null;

        // ---------------------------------------------------------
        // 18. Label tahun ajaran.
        // ---------------------------------------------------------

        $selectedAcademicYear = $filters['academic_year_id'] !== null
            ? $academicYears->firstWhere(
                'id',
                $filters['academic_year_id']
            )
            : null;

        $academicYearLabel = $filters['academic_year_id'] !== null
            ? trim(
                ($selectedAcademicYear['name'] ?? '-')
                    .' - '
                    .($selectedAcademicYear['semester_label'] ?? ''),
                ' -'
            )
            : 'Belum dipilih';

        // ---------------------------------------------------------
        // 19. Label filter.
        // ---------------------------------------------------------

        $filters['labels'] = [
            'school' => $filters['school_id'] !== null
                ? ($schools->firstWhere(
                    'id',
                    $filters['school_id']
                )?->name ?? '-')
                : 'Semua sekolah',

            'academic_year' => $academicYearLabel,

            'class' => $filters['class_id'] !== null
                ? ($classes->firstWhere(
                    'id',
                    $filters['class_id']
                )?->name ?? '-')
                : ($lockedClassLabel ?? 'Semua kelas'),

            'subject' => $filters['subject_id'] !== null
                ? ($subjects->firstWhere(
                    'id',
                    $filters['subject_id']
                )?->name ?? '-')
                : 'Semua mata pelajaran',

            'exam_type' => $filters['exam_type_id'] !== null
                ? ($examTypes->firstWhere(
                    'id',
                    $filters['exam_type_id']
                )?->name ?? '-')
                : 'Belum dipilih',
        ];

        // ---------------------------------------------------------
        // 20. Return data.
        // ---------------------------------------------------------

        return [
            'title' => 'Leger Nilai',
            'rows' => $rows,
            'schools' => $schools->values()->all(),
            'school_groups' => $schoolReports,
            'school_reports' => $schoolReports,
            'columns' => $columnProps,
            'summary' => $summary,
            'filters' => $filters,
            'academicYears' => $academicYears->values()->all(),
            'classes' => $classes->values()->all(),
            'subjects' => $subjects->values()->all(),
            'examTypes' => $examTypes->values()->all(),
        ];
    }

    private function summarizeRows(
        array $rows,
        ?int $subjectCount = null,
    ): array {
        $averageValues = collect($rows)
            ->pluck('average')
            ->filter(fn ($value): bool => $value !== null)
            ->values();

        $subjectCount ??= collect($rows)
            ->flatMap(fn (array $row) => collect($row['scores'])
                ->filter(fn ($value): bool => $value !== null)
                ->keys())
            ->unique()
            ->count();

        return [
            'student_count' => count($rows),
            'subject_count' => $subjectCount,

            'average_percentage' => $averageValues->isNotEmpty()
                ? round($averageValues->avg(), 2)
                : null,

            'passed_percentage' => $averageValues->isNotEmpty()
                ? round(
                    $averageValues->filter(
                        fn ($value): bool => $value >= 70
                    )->count() / $averageValues->count() * 100,
                    2,
                )
                : null,

            'highest_percentage' => $averageValues->max(),
            'lowest_percentage' => $averageValues->min(),
        ];
    }

    private function lockedSchoolId(Request $request): ?int
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $schoolId = $user->adminOf()->value('id')
            ?? $user->headmasterOf()->value('id')
            ?? $user->school_id;

        return $schoolId === null ? null : (int) $schoolId;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'school_id' => ['nullable', 'integer'],
            'academic_year_id' => ['nullable', 'integer'],
            'class_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'exam_type_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'school_id' => ! empty($validated['school_id']) ? (int) $validated['school_id'] : null,
            'academic_year_id' => ! empty($validated['academic_year_id']) ? (int) $validated['academic_year_id'] : null,
            'class_id' => ! empty($validated['class_id']) ? (int) $validated['class_id'] : null,
            'subject_id' => ! empty($validated['subject_id']) ? (int) $validated['subject_id'] : null,
            'exam_type_id' => ! empty($validated['exam_type_id']) ? (int) $validated['exam_type_id'] : null,
            'search' => trim((string) ($validated['search'] ?? '')),
        ];
    }
}

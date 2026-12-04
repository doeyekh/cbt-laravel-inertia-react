<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\AcademicYear;
use App\Models\ExamType;
use App\Models\QuestionBank;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Support\Collection;

trait PresentsQuestionBank
{
    /**
     * Transform a question bank into its frontend representation.
     *
     * @param  array{
     *     schools?: Collection<int, School>,
     *     subjects?: Collection<int, Subject>,
     *     examTypes?: Collection<int, ExamType>,
     *     academicYear?: ?AcademicYear
     * }  $lookups
     * @return array<string, mixed>
     */
    protected function presentQuestionBank(QuestionBank $questionBank, array $lookups = []): array
    {
        $school = $lookups['schools'][$questionBank->school_id] ?? $questionBank->school;
        $subject = $lookups['subjects'][$questionBank->subject_id] ?? $questionBank->subject;
        $examType = $questionBank->exam_type_id !== null
            ? ($lookups['examTypes'][$questionBank->exam_type_id] ?? $questionBank->examType)
            : null;
        $academicYear = ($lookups['academicYear'] ?? null)?->id === $questionBank->academic_year_id
            ? $lookups['academicYear']
            : $questionBank->academicYear;

        return [
            'id' => $questionBank->id,
            'school_id' => $questionBank->school_id,
            'school_name' => $school?->name,
            'school_code' => $school?->code,
            'subject_id' => $questionBank->subject_id,
            'subject_name' => $subject?->name,
            'subject_code' => $subject?->code,
            'academic_year_id' => $questionBank->academic_year_id,
            'academic_year_name' => $academicYear?->name,
            'academic_year_code' => $academicYear?->code,
            'exam_type_id' => $questionBank->exam_type_id,
            'exam_type_name' => $examType?->name,
            'exam_type_code' => $examType?->code,
            'code' => $questionBank->code,
            'name' => $questionBank->name,
            'description' => $questionBank->description,
            'composition' => $questionBank->composition,
            'scores' => $questionBank->scores,
            'option_counts' => $questionBank->option_counts,
            'total_question_count' => $questionBank->total_question_count,
            'total_score' => $questionBank->total_score,
            'classes' => $questionBank->classes->map(fn (SchoolClass $schoolClass): array => [
                'id' => $schoolClass->id,
                'code' => $schoolClass->code,
                'name' => $schoolClass->name,
            ])->values()->all(),
            'class_ids' => $questionBank->classes->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'is_active' => $questionBank->is_active,
        ];
    }
}

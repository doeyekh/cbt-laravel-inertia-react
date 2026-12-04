<?php

namespace App\Http\Requests\Admin;

use App\Enums\RegistrationStatus;
use App\Models\ClassMember;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreClassMemberRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdministrator() || $user->isSchoolAdmin());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->has('student_ids')) {
            return [
                'student_ids' => ['required', 'array', 'min:1'],
                'student_ids.*' => [
                    'required',
                    'integer',
                    'distinct',
                    Rule::exists('students', 'id')->whereNull('deleted_at'),
                ],
            ];
        }

        return [
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * Add validation rules that depend on the class and the students' registrations.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $schoolClass = $this->route('schoolClass');

                if (! $schoolClass instanceof SchoolClass) {
                    return;
                }

                $usesBulk = $this->has('student_ids');
                $errorKey = $usesBulk ? 'student_ids' : 'student_id';
                $studentIds = $this->selectedStudentIds();

                if ($studentIds === []) {
                    return;
                }

                $eligibleStudentIds = Student::query()
                    ->whereIn('id', $studentIds)
                    ->whereHas('registrations', function ($query) use ($schoolClass): void {
                        $query->where('school_id', $schoolClass->school_id)
                            ->where('status', RegistrationStatus::Aktif->value);
                    })
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                $ineligibleIds = array_values(array_diff($studentIds, $eligibleStudentIds));

                if ($ineligibleIds !== []) {
                    $message = $usesBulk
                        ? 'Siswa berikut tidak memiliki registrasi aktif di sekolah kelas ini: '.$this->studentNamesFor($ineligibleIds).'.'
                        : 'Siswa tidak memiliki registrasi aktif di sekolah kelas ini.';

                    $validator->errors()->add($errorKey, $message);

                    return;
                }

                $assignedStudentIds = ClassMember::query()
                    ->whereIn('student_id', $studentIds)
                    ->where('academic_year_id', $schoolClass->academic_year_id)
                    ->pluck('student_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                if ($assignedStudentIds !== []) {
                    $message = $usesBulk
                        ? 'Siswa berikut sudah terdaftar di kelas lain pada tahun pelajaran ini: '.$this->studentNamesFor($assignedStudentIds).'.'
                        : 'Siswa sudah terdaftar di kelas lain pada tahun pelajaran ini.';

                    $validator->errors()->add($errorKey, $message);
                }
            },
        ];
    }

    /**
     * Get the normalized list of selected student IDs.
     *
     * @return array<int, int>
     */
    public function selectedStudentIds(): array
    {
        if ($this->has('student_ids')) {
            return array_values(array_unique(array_map('intval', $this->input('student_ids', []))));
        }

        $studentId = $this->input('student_id');

        return $studentId !== null ? [(int) $studentId] : [];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'student_id.required' => 'Siswa wajib dipilih.',
            'student_id.exists' => 'Siswa tidak valid.',
            'student_ids.required' => 'Pilih minimal satu siswa.',
            'student_ids.array' => 'Daftar siswa tidak valid.',
            'student_ids.min' => 'Pilih minimal satu siswa.',
            'student_ids.*.integer' => 'Siswa tidak valid.',
            'student_ids.*.distinct' => 'Siswa tidak boleh dipilih lebih dari sekali.',
            'student_ids.*.exists' => 'Siswa tidak valid.',
        ];
    }

    /**
     * Format student names for validation feedback.
     *
     * @param  array<int, int>  $studentIds
     */
    private function studentNamesFor(array $studentIds): string
    {
        return Student::query()
            ->whereIn('id', $studentIds)
            ->orderBy('name')
            ->pluck('name')
            ->implode(', ');
    }
}

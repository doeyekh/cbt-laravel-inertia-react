<?php

namespace App\Http\Requests\Admin;

use App\Enums\RestoreFileMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RestoreBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'confirmation' => ['required', 'string', 'in:RESTORE'],
            'restore_files' => ['nullable', 'boolean'],
            'file_mode' => [
                Rule::requiredIf(fn (): bool => $this->boolean('restore_files')),
                'nullable',
                Rule::enum(RestoreFileMode::class),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'confirmation.required' => 'Ketik RESTORE untuk mengonfirmasi.',
            'confirmation.in' => 'Ketikan konfirmasi harus tepat RESTORE.',
            'file_mode.required' => 'Pilih cara pemulihan file: gabung atau timpa.',
            'file_mode.enum' => 'Cara pemulihan file harus gabung atau timpa.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('current_password')) {
                    return;
                }

                $matches = Hash::check(
                    $this->string('current_password')->toString(),
                    (string) $this->user()?->getAuthPassword()
                );

                if (! $matches) {
                    $validator->errors()->add('current_password', 'Kata sandi saat ini tidak benar.');
                }
            },
        ];
    }
}

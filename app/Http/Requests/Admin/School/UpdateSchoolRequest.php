<?php

namespace App\Http\Requests\Admin\School;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSchoolRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $school = $this->route('school');

        return $this->user()?->can('update', $school) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:150',
            ],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9-]+$/',
                Rule::unique('schools')->ignore($this->route('school')),
            ],
            'address' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'logo' => [
                'sometimes',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
            'remove_logo' => [
                'sometimes',
                'boolean',
            ],
            'headmaster_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::Guru->value)
                    ->whereNull('deleted_at'),
            ],
            'admin_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::Guru->value)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama sekolah wajib diisi.',
            'name.max' => 'Nama sekolah maksimal 150 karakter.',
            'code.required' => 'Kode sekolah wajib diisi.',
            'code.max' => 'Kode sekolah maksimal 20 karakter.',
            'code.regex' => 'Kode hanya boleh berisi huruf kapital, angka, dan tanda hubung.',
            'code.unique' => 'Kode sekolah sudah terdaftar.',
            'address.max' => 'Alamat maksimal 255 karakter.',
            'logo.image' => 'Logo sekolah harus berupa gambar.',
            'logo.mimes' => 'Logo sekolah harus berformat JPG, PNG, atau WEBP.',
            'logo.max' => 'Ukuran logo sekolah maksimal 2 MB.',
            'headmaster_id.exists' => 'Kepala sekolah harus dipilih dari pengguna dengan role Guru.',
            'admin_id.exists' => 'Admin sekolah harus dipilih dari pengguna dengan role Guru.',
        ];
    }
}

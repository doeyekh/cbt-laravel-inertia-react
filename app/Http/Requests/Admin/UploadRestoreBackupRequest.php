<?php

namespace App\Http\Requests\Admin;

class UploadRestoreBackupRequest extends RestoreBackupRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'file' => ['required', 'file', 'extensions:zip', 'max:524288'],
            'keep_in_history' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'file.required' => 'Pilih berkas backup (.zip) terlebih dahulu.',
            'file.file' => 'Berkas backup tidak valid.',
            'file.extensions' => 'Berkas backup harus berupa arsip ZIP.',
            'file.max' => 'Ukuran berkas backup maksimal 512 MB.',
        ]);
    }
}

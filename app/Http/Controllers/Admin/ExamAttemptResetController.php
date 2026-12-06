<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Repositories\Contracts\ExamAttemptRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExamAttemptResetController extends Controller
{
    public function __construct(
        private readonly ExamAttemptRepositoryInterface $attempts,
    ) {}

    public function destroy(Request $request, ExamAttempt $examAttempt): RedirectResponse
    {
        $examAttempt->loadMissing('examPackage');

        abort_unless(
            in_array((int) $examAttempt->examPackage?->school_id, $request->user()->accessibleSchoolIds(), true),
            404,
        );

        $this->attempts->reset((int) $examAttempt->id);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Ujian Peserta Direset',
            'description' => 'Semua jawaban dan nilai dihapus. Peserta dapat memulai ulang ujian.',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Repositories\Contracts\ExamAttemptRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExamAttemptTimeController extends Controller
{
    public function __construct(
        private readonly ExamAttemptRepositoryInterface $attempts,
    ) {}

    public function extend(Request $request, ExamAttempt $examAttempt): RedirectResponse
    {
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:240'],
        ]);
        $this->authorizeAttemptSchool($request, $examAttempt);

        $attempt = $this->attempts->extendTime(
            (int) $examAttempt->id,
            (int) $validated['minutes'],
        );

        abort_if(
            $attempt === null,
            409,
            'Waktu hanya dapat ditambahkan pada attempt yang masih berlangsung.',
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Waktu Ujian Diperpanjang',
            'description' => "Waktu peserta ditambah {$validated['minutes']} menit.",
        ]);
    }

    public function unlock(Request $request, ExamAttempt $examAttempt): RedirectResponse
    {
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:240'],
        ]);
        $this->authorizeAttemptSchool($request, $examAttempt);

        $attempt = $this->attempts->unlock(
            (int) $examAttempt->id,
            (int) $validated['minutes'],
        );

        abort_if(
            $attempt === null,
            409,
            'Attempt yang masih berlangsung tidak perlu dibuka kembali.',
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Attempt Dibuka Kembali',
            'description' => "Jawaban dipertahankan dan peserta mendapat tambahan waktu {$validated['minutes']} menit.",
        ]);
    }

    private function authorizeAttemptSchool(Request $request, ExamAttempt $examAttempt): void
    {
        $examAttempt->loadMissing('examPackage');

        abort_unless(
            in_array(
                (int) $examAttempt->examPackage?->school_id,
                $request->user()->accessibleSchoolIds(),
                true,
            ),
            404,
        );
    }
}

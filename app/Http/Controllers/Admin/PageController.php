<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSchedule;
use App\Repositories\Contracts\PageRepositoryInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    public function __construct(
        private readonly PageRepositoryInterface $pages,
    ) {}

    public function dashboard(Request $request): Response
    {
        $now = now();
        $schoolIds = $request->user()->accessibleSchoolIds();

        $dashboard = $this->pages->dashboard($schoolIds, $now);

        return Inertia::render('Home', [
            'title' => 'Beranda - CBT Panel',
            'dashboardStats' => [
                'participant_count' => $dashboard['participant_count'],
                'active_room_count' => $dashboard['active_room_count'],
                'today_schedule_count' => $dashboard['today_schedule_count'],
                'active_attempt_count' => $dashboard['active_attempt_count'],
            ],
            'upcomingSchedules' => $dashboard['upcoming_schedules']
                ->map(fn (ExamSchedule $schedule): array => [
                    'id' => $schedule->id,
                    'package' => $schedule->examPackage?->name,
                    'package_code' => $schedule->examPackage?->code,
                    'subject' => $schedule->subject?->name,
                    'class' => $schedule->schoolClass?->name,
                    'exam_date' => $schedule->exam_date?->format('Y-m-d'),
                    'open_time' => substr((string) $schedule->open_time, 0, 5),
                    'close_time' => substr((string) $schedule->close_time, 0, 5),
                    'is_ongoing' => $schedule->exam_date?->isSameDay($now) === true
                        && $schedule->open_time <= $now->format('H:i:s')
                        && $schedule->close_time >= $now->format('H:i:s'),
                ])
                ->values(),
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $isAdministrator = $user?->isAdministrator() ?? false;
        $isGuru = $user?->isGuru() ?? false;
        $isHeadmaster = $user !== null && ! $isAdministrator && $user->isHeadmaster();
        $isSchoolAdmin = $user !== null && ! $isAdministrator && $user->isSchoolAdmin();
        $isRestrictedGuru = $isGuru && ! $isSchoolAdmin && ! $isHeadmaster;
        $isRoomPic = $user?->isRoomPic() ?? false;

        return [
            ...parent::share($request),
            'routes' => (new Ziggy)->toArray(),
            'location' => $request->path(),
            'auth' => [
                'user' => $user ? [
                    ...$user->toArray(),
                    'is_administrator' => $isAdministrator,
                    'is_guru' => $isGuru,
                    'is_headmaster' => $isHeadmaster,
                    'is_school_admin' => $isSchoolAdmin,
                    'is_restricted_guru' => $isRestrictedGuru,
                    'is_room_pic' => $isRoomPic,
                    'can_access_monitoring' => $isSchoolAdmin || $isRoomPic,
                    'can_access_school' => $isAdministrator || $isHeadmaster || $isSchoolAdmin,
                    'can_manage_question_banks' => $isAdministrator
                        || $isSchoolAdmin
                        || $isRestrictedGuru
                        || ($isGuru && $user->hasActiveTeachingAssignments()),
                ] : null,
            ],
            'flash' => [
                'toast' => $request->session()->get('toast'),
            ],
        ];
    }
}

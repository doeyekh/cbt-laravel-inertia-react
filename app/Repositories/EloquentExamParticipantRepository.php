<?php

namespace App\Repositories;

use App\Models\AcademicYear;
use App\Models\ExamParticipant;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Repositories\Contracts\ExamParticipantRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentExamParticipantRepository implements ExamParticipantRepositoryInterface
{
    /**
     * Get a paginated listing of exam participants visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int, status?: string}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return $this->queryVisibleTo($accessibleSchoolIds, $filters)
            ->with([
                'student:id,name,nisn',
                'student.registrations' => fn ($query) => $query->whereIn('school_id', $accessibleSchoolIds),
                'student.classMembers' => fn ($query) => $query->with('schoolClass:id,code,name'),
                'academicYear:id,code,name',
                'session:id,code,name,start_time,end_time',
                'room:id,code,name',
            ])
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Get the summary statistics for the given participant filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int, status?: string}  $filters
     * @return array{total: int, with_credential: int, without_placement: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array
    {
        $baseQuery = $this->queryVisibleTo($accessibleSchoolIds, $filters);

        return [
            'total' => (clone $baseQuery)->count(),
            'with_credential' => (clone $baseQuery)
                ->whereNotNull('username')
                ->whereNotNull('participant_number')
                ->count(),
            'without_placement' => (clone $baseQuery)
                ->where(function (Builder $query): void {
                    $query->whereNull('room_id')->orWhereNull('session_id');
                })
                ->count(),
        ];
    }

    /**
     * Get selectable schools with their credential templates.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection
    {
        return School::query()
            ->whereIn('id', $accessibleSchoolIds)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
                'username_template',
                'participant_number_template',
                'number_width',
            ]);
    }

    /**
     * Get selectable classes for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(array $accessibleSchoolIds): Collection
    {
        return SchoolClass::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->orderBy('name')
            ->get(['id', 'school_id', 'academic_year_id', 'code', 'name']);
    }

    /**
     * Get selectable sessions for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Session>
     */
    public function sessionOptions(array $accessibleSchoolIds): Collection
    {
        return Session::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->orderBy('start_time')
            ->get(['id', 'school_id', 'code', 'name', 'start_time', 'end_time', 'is_active']);
    }

    /**
     * Get selectable rooms for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Room>
     */
    public function roomOptions(array $accessibleSchoolIds): Collection
    {
        return Room::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->orderBy('name')
            ->get(['id', 'school_id', 'code', 'name', 'capacity', 'is_active']);
    }

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear
    {
        return AcademicYear::active();
    }

    /**
     * Find a school by its identifier or fail.
     */
    public function findSchoolOrFail(int $schoolId): School
    {
        return School::query()->findOrFail($schoolId);
    }

    /**
     * Find a school with its headmaster or fail.
     */
    public function findSchoolWithHeadmasterOrFail(int $schoolId): School
    {
        return School::query()
            ->with('headmaster:id,name')
            ->findOrFail($schoolId);
    }

    /**
     * Find an academic year by its identifier or fail.
     */
    public function findAcademicYearOrFail(int $academicYearId): AcademicYear
    {
        return AcademicYear::query()->findOrFail($academicYearId);
    }

    /**
     * Find a room by its identifier.
     */
    public function findRoom(int $roomId): ?Room
    {
        return Room::query()->find($roomId);
    }

    /**
     * Find a session by its identifier.
     */
    public function findSession(int $sessionId): ?Session
    {
        return Session::query()->find($sessionId);
    }

    /**
     * Get the participant identifiers that belong to the given school and academic year.
     *
     * @param  array<int, int>  $participantIds
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function scopedParticipantIds(int $schoolId, int $academicYearId, array $participantIds): \Illuminate\Support\Collection
    {
        return ExamParticipant::query()
            ->where('school_id', $schoolId)
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->whereIn('id', $participantIds)
            ->pluck('id');
    }

    /**
     * Get the participants for the credential cards.
     *
     * @return Collection<int, ExamParticipant>
     */
    public function participantsForCards(int $schoolId, int $academicYearId, int $sessionId = 0, int $roomId = 0, int $classId = 0): Collection
    {
        return ExamParticipant::query()
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->when($sessionId > 0, fn (Builder $query) => $query->where('session_id', $sessionId))
            ->when($roomId > 0, fn (Builder $query) => $query->where('room_id', $roomId))
            ->when($classId > 0, fn (Builder $query) => $query->whereHas(
                'student.classMembers',
                fn (Builder $query) => $query->where('class_id', $classId)
                    ->where('academic_year_id', $academicYearId),
            ))
            ->with([
                'student.registrations' => fn ($query) => $query->where('school_id', $schoolId),
                'student.classMembers' => fn ($query) => $query->with('schoolClass:id,code,name'),
                'session:id,code,name,start_time,end_time',
                'room:id,code,name',
            ])
            ->orderBy('participant_number')
            ->get();
    }

    /**
     * Update an existing participant.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamParticipant $participant, array $attributes): ExamParticipant
    {
        $participant->update($attributes);

        return $participant;
    }

    /**
     * Delete a participant.
     */
    public function delete(ExamParticipant $participant): bool
    {
        return (bool) $participant->delete();
    }

    /**
     * Update the credential template of the given school.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateSchoolCredentialTemplate(School $school, array $attributes): School
    {
        $school->update($attributes);

        return $school;
    }

    /**
     * Build the exam participant query visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int, status?: string}  $filters
     */
    private function queryVisibleTo(array $accessibleSchoolIds, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $schoolId = (int) ($filters['school_id'] ?? 0);
        $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
        $classId = (int) ($filters['class_id'] ?? 0);
        $sessionId = (int) ($filters['session_id'] ?? 0);
        $roomId = (int) ($filters['room_id'] ?? 0);
        $status = (string) ($filters['status'] ?? '');

        return ExamParticipant::query()
            ->whereIn('school_id', $accessibleSchoolIds)
            ->when($schoolId > 0, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->when($academicYearId > 0, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->when($classId > 0, fn (Builder $query) => $query->whereHas(
                'student.classMembers',
                fn (Builder $query) => $query->where('class_id', $classId),
            ))
            ->when($sessionId > 0, fn (Builder $query) => $query->where('session_id', $sessionId))
            ->when($roomId > 0, fn (Builder $query) => $query->where('room_id', $roomId))
            ->when($status === 'lengkap', function (Builder $query): void {
                $query->whereNotNull('username')->whereNotNull('participant_number');
            })
            ->when($status === 'belum', function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->whereNull('username')->orWhereNull('participant_number');
                });
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('username', 'like', "%{$search}%")
                        ->orWhere('participant_number', 'like', "%{$search}%")
                        ->orWhereHas('student', function (Builder $query) use ($search): void {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('nisn', 'like', "%{$search}%")
                                ->orWhereHas('registrations', function (Builder $query) use ($search): void {
                                    $query->where('nis', 'like', "%{$search}%");
                                });
                        });
                });
            });
    }
}

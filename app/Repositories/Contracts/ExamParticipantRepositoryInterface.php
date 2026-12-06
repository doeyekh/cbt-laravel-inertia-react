<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicYear;
use App\Models\ExamParticipant;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Session;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ExamParticipantRepositoryInterface
{
    /**
     * Get a paginated listing of exam participants visible for the given filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int, status?: string}  $filters
     */
    public function paginate(array $accessibleSchoolIds, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * Get the summary statistics for the given participant filters.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @param  array{search?: string, school_id?: int, academic_year_id?: int, class_id?: int, session_id?: int, room_id?: int, status?: string}  $filters
     * @return array{total: int, with_credential: int, without_placement: int}
     */
    public function statsFor(array $accessibleSchoolIds, array $filters = []): array;

    /**
     * Get selectable schools with their credential templates.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, School>
     */
    public function schoolOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable classes for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, SchoolClass>
     */
    public function classOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable sessions for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Session>
     */
    public function sessionOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get selectable rooms for the filters and forms.
     *
     * @param  array<int, int>  $accessibleSchoolIds
     * @return Collection<int, Room>
     */
    public function roomOptions(array $accessibleSchoolIds): Collection;

    /**
     * Get the active academic year.
     */
    public function activeAcademicYear(): ?AcademicYear;

    /**
     * Find a school by its identifier or fail.
     */
    public function findSchoolOrFail(int $schoolId): School;

    /**
     * Find a school with its headmaster or fail.
     */
    public function findSchoolWithHeadmasterOrFail(int $schoolId): School;

    /**
     * Find an academic year by its identifier or fail.
     */
    public function findAcademicYearOrFail(int $academicYearId): AcademicYear;

    /**
     * Find a room by its identifier.
     */
    public function findRoom(int $roomId): ?Room;

    /**
     * Find a session by its identifier.
     */
    public function findSession(int $sessionId): ?Session;

    /**
     * Get the participant identifiers that belong to the given school and academic year.
     *
     * @param  array<int, int>  $participantIds
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function scopedParticipantIds(int $schoolId, int $academicYearId, array $participantIds): \Illuminate\Support\Collection;

    /**
     * Get the participants for the credential cards.
     *
     * @return Collection<int, ExamParticipant>
     */
    public function participantsForCards(int $schoolId, int $academicYearId, int $sessionId = 0, int $roomId = 0, int $classId = 0): Collection;

    /**
     * Update an existing participant.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(ExamParticipant $participant, array $attributes): ExamParticipant;

    /**
     * Delete a participant.
     */
    public function delete(ExamParticipant $participant): bool;

    /**
     * Update the credential template of the given school.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateSchoolCredentialTemplate(School $school, array $attributes): School;
}

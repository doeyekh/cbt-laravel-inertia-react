<?php

namespace Tests\Feature\Admin;

use App\Enums\RegistrationStatus;
use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClassMemberControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_index_lists_the_members_of_the_class(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();

        $male = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');
        $female = $this->createStudentWithRegistration($school, $academicYear, 'Siti Aminah', 'P');

        ClassMember::factory()->forClass($schoolClass, $male)->create();
        ClassMember::factory()->forClass($schoolClass, $female)->create();

        $this->get(route('admin.class-members.index', $schoolClass))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ClassMembers/Index')
                ->where('schoolClass.name', $schoolClass->name)
                ->has('members.data', 2)
                ->where('stats.total', 2)
                ->where('stats.male', 1)
                ->where('stats.female', 1)
                ->where('canManage', true)
            );
    }

    public function test_index_can_search_members_by_name(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();

        $male = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');
        $female = $this->createStudentWithRegistration($school, $academicYear, 'Siti Aminah', 'P');

        ClassMember::factory()->forClass($schoolClass, $male)->create();
        ClassMember::factory()->forClass($schoolClass, $female)->create();

        $this->get(route('admin.class-members.index', [
            'schoolClass' => $schoolClass,
            'search' => 'Budi',
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('members.data', 1)
                ->where('members.data.0.name', 'Budi Santoso')
            );
    }

    public function test_guru_cannot_access_class_members(): void
    {
        [, , $schoolClass] = $this->createClassContext();

        $this->actingAs(User::factory()->guru()->create())
            ->get(route('admin.class-members.index', $schoolClass))
            ->assertForbidden();
    }

    public function test_available_returns_only_students_that_can_join_the_class(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();

        $eligible = $this->createStudentWithRegistration($school, $academicYear, 'Budi Eligible', 'L');

        $alreadyAssigned = $this->createStudentWithRegistration($school, $academicYear, 'Budi Assigned', 'L');
        ClassMember::factory()->forClass($schoolClass, $alreadyAssigned)->create();

        $inactive = $this->createStudentWithRegistration(
            $school,
            $academicYear,
            'Budi Inactive',
            'L',
            RegistrationStatus::Pindah
        );

        $otherSchool = School::factory()->create();
        $otherSchoolStudent = $this->createStudentWithRegistration(
            $otherSchool,
            $academicYear,
            'Budi Other School',
            'L'
        );

        $response = $this->getJson(route('admin.class-members.available', [
            'schoolClass' => $schoolClass,
            'search' => 'Budi',
        ]))->assertOk();

        $data = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertSame($eligible->id, $data[0]['id']);
        $this->assertNotSame($alreadyAssigned->id, $data[0]['id']);
        $this->assertNotSame($inactive->id, $data[0]['id']);
        $this->assertNotSame($otherSchoolStudent->id, $data[0]['id']);
    }

    public function test_available_requires_a_search_term(): void
    {
        [, , $schoolClass] = $this->createClassContext();

        $this->getJson(route('admin.class-members.available', $schoolClass))
            ->assertOk()
            ->assertJson(['data' => []]);
    }

    public function test_available_returns_eligible_students_when_all_flag_is_requested(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();

        $studentA = $this->createStudentWithRegistration($school, $academicYear, 'Andi Wijaya', 'L');
        $studentB = $this->createStudentWithRegistration($school, $academicYear, 'Citra Lestari', 'P');
        $assigned = $this->createStudentWithRegistration($school, $academicYear, 'Budi Sudah Masuk', 'L');
        ClassMember::factory()->forClass($schoolClass, $assigned)->create();

        $response = $this->getJson(route('admin.class-members.available', [
            'schoolClass' => $schoolClass,
            'all' => 1,
        ]))->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame([$studentA->id, $studentB->id], $ids);
    }

    public function test_store_adds_an_eligible_student_to_the_class(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $student = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_id' => $student->id,
        ])->assertRedirect()->assertSessionHas('toast');

        $this->assertDatabaseHas('class_members', [
            'class_id' => $schoolClass->id,
            'student_id' => $student->id,
            'academic_year_id' => $academicYear->id,
        ]);
    }

    public function test_store_adds_multiple_eligible_students_to_the_class(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $firstStudent = $this->createStudentWithRegistration($school, $academicYear, 'Andi Wijaya', 'L');
        $secondStudent = $this->createStudentWithRegistration($school, $academicYear, 'Siti Aminah', 'P');
        $thirdStudent = $this->createStudentWithRegistration($school, $academicYear, 'Rina Putri', 'P');

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_ids' => [$firstStudent->id, $secondStudent->id, $thirdStudent->id],
        ])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'success')
            ->assertSessionHas('toast.description', '3 siswa telah dimasukkan ke anggota kelas.');

        foreach ([$firstStudent, $secondStudent, $thirdStudent] as $student) {
            $this->assertDatabaseHas('class_members', [
                'class_id' => $schoolClass->id,
                'student_id' => $student->id,
                'academic_year_id' => $academicYear->id,
            ]);
        }
    }

    public function test_store_rejects_empty_student_ids_array(): void
    {
        [, , $schoolClass] = $this->createClassContext();

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_ids' => [],
        ])->assertSessionHasErrors('student_ids');

        $this->assertDatabaseCount('class_members', 0);
    }

    public function test_store_rejects_bulk_add_if_any_student_lacks_active_registration(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $eligible = $this->createStudentWithRegistration($school, $academicYear, 'Andi Aktif', 'L');
        $inactive = $this->createStudentWithRegistration(
            $school,
            $academicYear,
            'Budi Pindah',
            'L',
            RegistrationStatus::Pindah
        );

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_ids' => [$eligible->id, $inactive->id],
        ])->assertSessionHasErrors('student_ids');

        $this->assertDatabaseCount('class_members', 0);
    }

    public function test_store_rejects_bulk_add_if_any_student_already_assigned_in_same_year(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $otherClass = SchoolClass::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $academicYear->id,
        ]);

        $eligible = $this->createStudentWithRegistration($school, $academicYear, 'Andi Baru', 'L');
        $alreadyAssigned = $this->createStudentWithRegistration($school, $academicYear, 'Budi Sudah Ada', 'L');
        ClassMember::factory()->forClass($otherClass, $alreadyAssigned)->create();

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_ids' => [$eligible->id, $alreadyAssigned->id],
        ])->assertSessionHasErrors('student_ids');

        $this->assertDatabaseCount('class_members', 1);
    }

    public function test_store_rejects_duplicate_student_ids_in_bulk_request(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $student = $this->createStudentWithRegistration($school, $academicYear, 'Andi Wijaya', 'L');

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_ids' => [$student->id, $student->id],
        ])->assertSessionHasErrors('student_ids.1');

        $this->assertDatabaseCount('class_members', 0);
    }

    public function test_store_rejects_a_student_without_an_active_registration_in_the_school(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $student = $this->createStudentWithRegistration(
            $school,
            $academicYear,
            'Budi Santoso',
            'L',
            RegistrationStatus::Pindah
        );

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_id' => $student->id,
        ])->assertSessionHasErrors('student_id');

        $this->assertDatabaseCount('class_members', 0);
    }

    public function test_store_rejects_a_student_already_assigned_to_another_class_in_the_same_year(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $otherClass = SchoolClass::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $academicYear->id,
        ]);

        $student = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');
        ClassMember::factory()->forClass($otherClass, $student)->create();

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_id' => $student->id,
        ])->assertSessionHasErrors('student_id');

        $this->assertDatabaseCount('class_members', 1);
    }

    public function test_store_rejects_a_student_registered_at_another_school(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $otherSchool = School::factory()->create();
        $student = $this->createStudentWithRegistration($otherSchool, $academicYear, 'Budi Santoso', 'L');

        $this->post(route('admin.class-members.store', $schoolClass), [
            'student_id' => $student->id,
        ])->assertSessionHasErrors('student_id');

        $this->assertDatabaseCount('class_members', 0);
    }

    public function test_destroy_removes_a_member_from_the_class(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $student = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');
        $member = ClassMember::factory()->forClass($schoolClass, $student)->create();

        $this->delete(route('admin.class-members.destroy', [
            'schoolClass' => $schoolClass,
            'classMember' => $member,
        ]))->assertRedirect()->assertSessionHas('toast');

        $this->assertDatabaseMissing('class_members', ['id' => $member->id]);
    }

    public function test_destroy_rejects_a_member_that_belongs_to_another_class(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();
        $otherClass = SchoolClass::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $academicYear->id,
        ]);

        $student = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');
        $member = ClassMember::factory()->forClass($otherClass, $student)->create();

        $this->delete(route('admin.class-members.destroy', [
            'schoolClass' => $schoolClass,
            'classMember' => $member,
        ]))->assertNotFound();

        $this->assertDatabaseHas('class_members', ['id' => $member->id]);
    }

    public function test_headmaster_can_view_members_but_cannot_add_them(): void
    {
        $headmaster = User::factory()->guru()->create();
        [$school, $academicYear, $schoolClass] = $this->createClassContext($headmaster);

        $student = $this->createStudentWithRegistration($school, $academicYear, 'Budi Santoso', 'L');

        $this->actingAs($headmaster)
            ->get(route('admin.class-members.index', $schoolClass))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

        $this->actingAs($headmaster)
            ->post(route('admin.class-members.store', $schoolClass), [
                'student_id' => $student->id,
            ])
            ->assertForbidden();
    }

    public function test_school_admin_cannot_manage_a_class_from_another_school(): void
    {
        $schoolAdmin = User::factory()->guru()->create();
        School::factory()->create(['admin_id' => $schoolAdmin->id]);
        [, , $schoolClass] = $this->createClassContext();

        $this->actingAs($schoolAdmin)
            ->get(route('admin.class-members.index', $schoolClass))
            ->assertForbidden();
    }

    public function test_index_query_count_does_not_grow_with_member_count(): void
    {
        [$school, $academicYear, $schoolClass] = $this->createClassContext();

        foreach (range(1, 3) as $index) {
            $student = $this->createStudentWithRegistration($school, $academicYear, "Anggota {$index}", 'L');
            ClassMember::factory()->forClass($schoolClass, $student)->create();
        }

        $queriesForFewMembers = $this->countIndexQueries($schoolClass);

        foreach (range(1, 5) as $index) {
            $student = $this->createStudentWithRegistration(
                $school,
                $academicYear,
                "Tambahan {$index}",
                $index % 2 === 0 ? 'P' : 'L'
            );
            ClassMember::factory()->forClass($schoolClass, $student)->create();
        }

        $queriesForManyMembers = $this->countIndexQueries($schoolClass);

        $this->assertSame(
            $queriesForFewMembers,
            $queriesForManyMembers,
            'Jumlah query halaman anggota kelas tidak boleh bertambah seiring jumlah data (N+1).'
        );
    }

    private function countIndexQueries(SchoolClass $schoolClass): int
    {
        // Gunakan pengguna baru agar cache status pada model User tidak
        // mengurangi jumlah query dan membuat perbandingan menyesatkan.
        $this->actingAs(User::factory()->administrator()->create());

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get(route('admin.class-members.index', $schoolClass))->assertOk();

        return count(DB::getQueryLog());
    }

    /**
     * Create a school, an academic year and a class in it.
     *
     * @return array{0: School, 1: AcademicYear, 2: SchoolClass}
     */
    private function createClassContext(?User $headmaster = null): array
    {
        $school = School::factory()->create(
            $headmaster !== null ? ['headmaster_id' => $headmaster->id] : []
        );
        $academicYear = AcademicYear::factory()->create(['is_active' => true]);
        $schoolClass = SchoolClass::factory()->create([
            'school_id' => $school->id,
            'academic_year_id' => $academicYear->id,
        ]);

        return [$school, $academicYear, $schoolClass];
    }

    private function createStudentWithRegistration(
        School $school,
        AcademicYear $academicYear,
        string $name,
        string $gender,
        RegistrationStatus $status = RegistrationStatus::Aktif
    ): Student {
        $student = Student::factory()->create([
            'name' => $name,
            'gender' => $gender,
        ]);

        StudentRegistration::factory()
            ->forStudent($student)
            ->forSchool($school, $academicYear)
            ->create(['status' => $status]);

        return $student;
    }
}

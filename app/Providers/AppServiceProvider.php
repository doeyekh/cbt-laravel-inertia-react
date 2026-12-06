<?php

namespace App\Providers;

use App\Models\School;
use App\Models\Subject;
use App\Policies\SchoolPolicy;
use App\Policies\SubjectPolicy;
use App\Repositories\Contracts\AcademicYearRepositoryInterface;
use App\Repositories\Contracts\AssessmentTypeRepositoryInterface;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use App\Repositories\Contracts\ClassMemberRepositoryInterface;
use App\Repositories\Contracts\ClassRepositoryInterface;
use App\Repositories\Contracts\ExamAdministrationRepositoryInterface;
use App\Repositories\Contracts\ExamAttemptRepositoryInterface;
use App\Repositories\Contracts\ExamPackageRepositoryInterface;
use App\Repositories\Contracts\ExamParticipantRepositoryInterface;
use App\Repositories\Contracts\ExamReportRepositoryInterface;
use App\Repositories\Contracts\ExamScheduleRepositoryInterface;
use App\Repositories\Contracts\ExamTypeRepositoryInterface;
use App\Repositories\Contracts\LegerGradeRepositoryInterface;
use App\Repositories\Contracts\NominalListRepositoryInterface;
use App\Repositories\Contracts\PageRepositoryInterface;
use App\Repositories\Contracts\QuestionBankRepositoryInterface;
use App\Repositories\Contracts\QuestionRepositoryInterface;
use App\Repositories\Contracts\RoomRepositoryInterface;
use App\Repositories\Contracts\SchoolRepositoryInterface;
use App\Repositories\Contracts\SessionRepositoryInterface;
use App\Repositories\Contracts\StudentRegistrationRepositoryInterface;
use App\Repositories\Contracts\StudentRepositoryInterface;
use App\Repositories\Contracts\SubjectRepositoryInterface;
use App\Repositories\Contracts\SubjectTeacherRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\EloquentAcademicYearRepository;
use App\Repositories\EloquentAssessmentTypeRepository;
use App\Repositories\EloquentAttendanceRepository;
use App\Repositories\EloquentClassMemberRepository;
use App\Repositories\EloquentClassRepository;
use App\Repositories\EloquentExamAdministrationRepository;
use App\Repositories\EloquentExamAttemptRepository;
use App\Repositories\EloquentExamPackageRepository;
use App\Repositories\EloquentExamParticipantRepository;
use App\Repositories\EloquentExamReportRepository;
use App\Repositories\EloquentExamScheduleRepository;
use App\Repositories\EloquentExamTypeRepository;
use App\Repositories\EloquentLegerGradeRepository;
use App\Repositories\EloquentNominalListRepository;
use App\Repositories\EloquentPageRepository;
use App\Repositories\EloquentQuestionBankRepository;
use App\Repositories\EloquentQuestionRepository;
use App\Repositories\EloquentRoomRepository;
use App\Repositories\EloquentSchoolRepository;
use App\Repositories\EloquentSessionRepository;
use App\Repositories\EloquentStudentRegistrationRepository;
use App\Repositories\EloquentStudentRepository;
use App\Repositories\EloquentSubjectRepository;
use App\Repositories\EloquentSubjectTeacherRepository;
use App\Repositories\EloquentUserRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AcademicYearRepositoryInterface::class, EloquentAcademicYearRepository::class);
        $this->app->bind(AssessmentTypeRepositoryInterface::class, EloquentAssessmentTypeRepository::class);
        $this->app->bind(AttendanceRepositoryInterface::class, EloquentAttendanceRepository::class);
        $this->app->bind(ClassRepositoryInterface::class, EloquentClassRepository::class);
        $this->app->bind(ClassMemberRepositoryInterface::class, EloquentClassMemberRepository::class);
        $this->app->bind(SchoolRepositoryInterface::class, EloquentSchoolRepository::class);
        $this->app->bind(SubjectRepositoryInterface::class, EloquentSubjectRepository::class);
        $this->app->bind(SubjectTeacherRepositoryInterface::class, EloquentSubjectTeacherRepository::class);
        $this->app->bind(ExamTypeRepositoryInterface::class, EloquentExamTypeRepository::class);
        $this->app->bind(ExamAdministrationRepositoryInterface::class, EloquentExamAdministrationRepository::class);
        $this->app->bind(ExamAttemptRepositoryInterface::class, EloquentExamAttemptRepository::class);
        $this->app->bind(ExamPackageRepositoryInterface::class, EloquentExamPackageRepository::class);
        $this->app->bind(ExamParticipantRepositoryInterface::class, EloquentExamParticipantRepository::class);
        $this->app->bind(ExamReportRepositoryInterface::class, EloquentExamReportRepository::class);
        $this->app->bind(ExamScheduleRepositoryInterface::class, EloquentExamScheduleRepository::class);
        $this->app->bind(LegerGradeRepositoryInterface::class, EloquentLegerGradeRepository::class);
        $this->app->bind(NominalListRepositoryInterface::class, EloquentNominalListRepository::class);
        $this->app->bind(PageRepositoryInterface::class, EloquentPageRepository::class);
        $this->app->bind(QuestionBankRepositoryInterface::class, EloquentQuestionBankRepository::class);
        $this->app->bind(QuestionRepositoryInterface::class, EloquentQuestionRepository::class);
        $this->app->bind(RoomRepositoryInterface::class, EloquentRoomRepository::class);
        $this->app->bind(SessionRepositoryInterface::class, EloquentSessionRepository::class);
        $this->app->bind(StudentRepositoryInterface::class, EloquentStudentRepository::class);
        $this->app->bind(StudentRegistrationRepositoryInterface::class, EloquentStudentRegistrationRepository::class);
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(School::class, SchoolPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
    }
}

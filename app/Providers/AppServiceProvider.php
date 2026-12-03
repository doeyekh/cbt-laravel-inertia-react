<?php

namespace App\Providers;

use App\Models\School;
use App\Models\Subject;
use App\Policies\SchoolPolicy;
use App\Policies\SubjectPolicy;
use App\Repositories\Contracts\AcademicYearRepositoryInterface;
use App\Repositories\Contracts\ClassMemberRepositoryInterface;
use App\Repositories\Contracts\ClassRepositoryInterface;
use App\Repositories\Contracts\SchoolRepositoryInterface;
use App\Repositories\Contracts\SubjectRepositoryInterface;
use App\Repositories\Contracts\SubjectTeacherRepositoryInterface;
use App\Repositories\EloquentAcademicYearRepository;
use App\Repositories\EloquentClassMemberRepository;
use App\Repositories\EloquentClassRepository;
use App\Repositories\EloquentSchoolRepository;
use App\Repositories\EloquentSubjectRepository;
use App\Repositories\EloquentSubjectTeacherRepository;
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
        $this->app->bind(ClassRepositoryInterface::class, EloquentClassRepository::class);
        $this->app->bind(ClassMemberRepositoryInterface::class, EloquentClassMemberRepository::class);
        $this->app->bind(SchoolRepositoryInterface::class, EloquentSchoolRepository::class);
        $this->app->bind(SubjectRepositoryInterface::class, EloquentSubjectRepository::class);
        $this->app->bind(SubjectTeacherRepositoryInterface::class, EloquentSubjectTeacherRepository::class);
        $this->app->bind(\App\Repositories\Contracts\ExamTypeRepositoryInterface::class, \App\Repositories\EloquentExamTypeRepository::class);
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

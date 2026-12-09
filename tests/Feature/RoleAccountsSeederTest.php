<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCourseEnrollmentSeeder;
use Database\Seeders\LearningContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RoleAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_login_accounts_for_supported_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $accounts = [
            'admin@uvlifelonglearning.test' => 'admin',
            'student@uvlifelonglearning.test' => 'student',
        ];

        foreach ($accounts as $email => $role) {
            $user = User::query()->where('email', $email)->firstOrFail();

            $this->assertSame($role, $user->role);
            $this->assertTrue(Hash::check('password', $user->password));
        }

        $this->assertDatabaseMissing('users', ['email' => 'teacher@uvlifelonglearning.test']);
    }

    public function test_database_seeder_uses_canonical_course_sections_and_enrollment_fields(): void
    {
        $this->seed(DatabaseSeeder::class);

        $student = User::query()->where('email', 'student@uvlifelonglearning.test')->firstOrFail();
        $course = Course::query()->where('slug', 'everyday-digital-essentials')->firstOrFail();
        $this->assertSame('', $course->instructor);
        $section = CourseSection::query()
            ->where('course_id', $course->id)
            ->where('slug', 'course-content')
            ->firstOrFail();
        $enrollment = CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->where('user_id', $student->id)
            ->firstOrFail();

        $this->assertSame($section->id, Lesson::query()
            ->where('course_id', $course->id)
            ->where('slug', 'getting-started-online')
            ->value('course_section_id'));
        $this->assertSame(0, $enrollment->progress);
        $this->assertSame('active', $enrollment->status);
        $this->assertNotNull($enrollment->date_enrolled);
        $this->assertSame(0, Lesson::query()->whereNull('course_section_id')->count());
        $this->assertSame(Course::query()->count(), CourseEnrollment::query()->count());

        $courseCount = Course::query()->count();
        $this->seed(LearningContentSeeder::class);
        $this->seed(DemoCourseEnrollmentSeeder::class);

        $this->assertSame($courseCount, CourseSection::query()->count());
        $this->assertSame($courseCount, CourseEnrollment::query()->count());
    }

    public function test_teacher_and_course_designer_roles_are_demoted_and_restored_by_migration(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $designer = User::factory()->create(['role' => 'course_designer']);
        $migration = require database_path('migrations/2026_11_27_000001_remove_teacher_roles.php');

        $migration->up();

        $this->assertDatabaseHas('users', ['id' => $teacher->id, 'role' => 'student']);
        $this->assertDatabaseHas('users', ['id' => $designer->id, 'role' => 'student']);

        $migration->down();

        $this->assertDatabaseHas('users', ['id' => $teacher->id, 'role' => 'teacher']);
        $this->assertDatabaseHas('users', ['id' => $designer->id, 'role' => 'course_designer']);
    }
}

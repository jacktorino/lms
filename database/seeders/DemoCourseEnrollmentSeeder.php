<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\LearningModule;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoCourseEnrollmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo course enrollments can only be seeded in local or testing environments.');
        }

        $student = User::query()->where('email', 'student@uvlifelonglearning.test')->first();

        if ($student === null) {
            throw new RuntimeException('Seed demo role accounts before demo course enrollments.');
        }

        $moduleIds = LearningModule::query()
            ->whereIn('slug', ['digital-confidence', 'creative-practice', 'work-and-life'])
            ->pluck('id');
        $courses = Course::query()->whereIn('learning_module_id', $moduleIds)->get();

        if ($courses->isEmpty()) {
            throw new RuntimeException('Seed learning content before demo course enrollments.');
        }

        foreach ($courses as $course) {
            CourseEnrollment::query()->firstOrCreate(
                [
                    'course_id' => $course->id,
                    'user_id' => $student->id,
                ],
                [
                    'enrolled_at' => now(),
                    'progress' => 0,
                    'status' => 'active',
                    'date_enrolled' => now(),
                ],
            );
        }
    }
}

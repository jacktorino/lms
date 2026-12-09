<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentCertificate;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseSection;
use App\Models\LearningModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssessmentExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_assessment_for_a_course_section(): void
    {
        [$course, $section] = $this->createCourse();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);

        $this->actingAs($admin)
            ->get(route('assessments.create', $course))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/assessment-builder')
                ->where('sections.0.id', $section->id));

        $this->actingAs($admin)
            ->post(route('assessments.store', $course), [
                'course_section_id' => $section->id,
                'title' => 'Online safety check',
                'description' => 'Check what you learned.',
                'pass_pct' => 50,
                'max_attempts' => 2,
                'show_answers' => true,
                'due_at' => null,
                'block_late' => false,
                'pool_size' => 0,
                'certificate_enabled' => true,
                'shuffle_questions' => true,
                'shuffle_answers' => true,
                'questions' => [
                    [
                        'question' => 'Which password is strongest?',
                        'options' => ['password', 'A long unique passphrase'],
                        'answer_index' => 1,
                        'points' => 2,
                    ],
                ],
            ])
            ->assertRedirect(route('assessments.index', $course));

        $assessment = Assessment::query()->with('questions')->firstOrFail();
        $this->assertSame('online-safety-check', $assessment->slug);
        $this->assertSame('B', $assessment->questions->first()->answer_key);
        $this->assertDatabaseHas('assessment_questions', [
            'assessment_id' => $assessment->id,
            'answer_key' => 'B',
        ]);
    }

    public function test_admin_can_preview_questions_without_receiving_answer_keys(): void
    {
        [, $assessment] = $this->createAssessment();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);

        $this->actingAs($admin)
            ->get(route('assessments.show', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('is_admin', true)
                ->where('can_attempt', false)
                ->where('assessment.questions.0.question', 'What is two plus two?')
                ->missing('assessment.questions.0.answer_key')
                ->where('attempt_token', null));
    }

    public function test_enrolled_student_can_submit_and_pass_without_receiving_answer_keys(): void
    {
        [$course, $assessment, $question] = $this->createAssessment([
            'max_attempts' => 1,
            'pass_pct' => 100,
            'show_answers' => true,
        ]);
        $student = User::factory()->create(['role' => 'student', 'email_verified_at' => now()]);
        CourseEnrollment::query()->create([
            'course_id' => $course->id,
            'user_id' => $student->id,
        ]);

        $response = $this->actingAs($student)
            ->get(route('assessments.show', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('learning/assessment')
                ->where('can_attempt', true)
                ->where('assessment.questions.0.question', 'What is two plus two?')
                ->missing('assessment.questions.0.answer_key'));

        $attemptToken = $response->viewData('page')['props']['attempt_token'];
        $this->assertIsString($attemptToken);

        $this->actingAs($student)
            ->post(route('assessments.attempts.store', $assessment), [
                'attempt_token' => $attemptToken,
                'answers' => [(string) $question->id => 'A'],
            ])
            ->assertRedirect();

        $attempt = AssessmentAttempt::query()->firstOrFail();
        $this->assertTrue($attempt->passed);
        $this->assertSame(100.0, (float) $attempt->pct);
        $this->assertSame([(string) $question->id => 'A'], $attempt->answers);
        $this->assertSame(1, AssessmentCertificate::query()->count());

        $this->actingAs($student)
            ->get(route('assessments.attempts.show', [$assessment, $attempt]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('learning/assessment-result')
                ->where('attempt.passed', true)
                ->where('attempt.questions.0.correct_answer', 'Four')
                ->where('attempt.certificate_url', route('assessments.certificate', $assessment)));

        $this->actingAs($student)
            ->get(route('assessments.show', $assessment))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_attempt', false)
                ->where('reason', 'You have used all available attempts.'));
    }

    public function test_answer_review_and_certificates_are_hidden_when_disabled(): void
    {
        [$course, $assessment, $question] = $this->createAssessment([
            'show_answers' => false,
            'certificate_enabled' => false,
        ]);
        $student = User::factory()->create(['role' => 'student', 'email_verified_at' => now()]);
        CourseEnrollment::query()->create([
            'course_id' => $course->id,
            'user_id' => $student->id,
        ]);
        $response = $this->actingAs($student)->get(route('assessments.show', $assessment));
        $attemptToken = $response->viewData('page')['props']['attempt_token'];

        $this->actingAs($student)
            ->post(route('assessments.attempts.store', $assessment), [
                'attempt_token' => $attemptToken,
                'answers' => [(string) $question->id => 'B'],
            ])
            ->assertRedirect();

        $attempt = AssessmentAttempt::query()->firstOrFail();
        $this->actingAs($student)
            ->get(route('assessments.attempts.show', [$assessment, $attempt]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assessment.show_answers', false)
                ->missing('attempt.questions.0.correct_answer')
                ->where('attempt.certificate_url', null));

        $this->actingAs($student)
            ->get(route('assessments.certificate', $assessment))
            ->assertNotFound();
    }

    public function test_students_must_be_enrolled_and_late_assessments_can_be_blocked(): void
    {
        [$course, $assessment] = $this->createAssessment([
            'due_at' => now()->subMinute(),
            'block_late' => true,
        ]);
        $student = User::factory()->create(['role' => 'student', 'email_verified_at' => now()]);

        $this->actingAs($student)
            ->get(route('assessments.show', $assessment))
            ->assertForbidden();

        CourseEnrollment::query()->create([
            'course_id' => $course->id,
            'user_id' => $student->id,
        ]);
        $this->actingAs($student)
            ->get(route('assessments.show', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_attempt', false)
                ->where('reason', 'The assessment deadline has passed.'));
    }

    /**
     * @return array{Course, CourseSection}
     */
    private function createCourse(): array
    {
        $module = LearningModule::query()->create([
            'title' => 'Digital confidence',
            'slug' => 'digital-confidence',
            'description' => 'Everyday digital skills.',
            'color' => 'green',
            'sequence' => 1,
        ]);
        $course = Course::query()->create([
            'learning_module_id' => $module->id,
            'title' => 'Online basics',
            'slug' => 'online-basics',
            'summary' => 'Learn practical online skills.',
            'instructor' => 'Learning team',
            'level' => 'Beginner',
            'sequence' => 1,
        ]);
        $section = CourseSection::query()->create([
            'course_id' => $course->id,
            'title' => 'Getting started',
            'slug' => 'getting-started',
            'sequence' => 1,
        ]);

        return [$course, $section];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{Course, Assessment, \App\Models\AssessmentQuestion}
     */
    private function createAssessment(array $overrides = []): array
    {
        [$course, $section] = $this->createCourse();
        $assessment = $section->assessments()->create([
            'course_id' => $course->id,
            'title' => 'Numbers check',
            'slug' => 'numbers-check',
            'description' => 'A basic arithmetic assessment.',
            'position' => 1,
            'pass_pct' => 50,
            'max_attempts' => 0,
            'show_answers' => true,
            'due_at' => null,
            'block_late' => false,
            'pool_size' => 0,
            'certificate_enabled' => true,
            'shuffle_questions' => false,
            'shuffle_answers' => false,
            ...$overrides,
        ]);
        $question = $assessment->questions()->create([
            'position' => 1,
            'type' => 'mcq',
            'question' => 'What is two plus two?',
            'options' => [
                ['key' => 'A', 'text' => 'Four'],
                ['key' => 'B', 'text' => 'Five'],
            ],
            'answer_key' => 'A',
            'points' => 1,
        ]);

        return [$course, $assessment, $question];
    }
}

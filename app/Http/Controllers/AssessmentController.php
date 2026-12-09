<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentCertificate;
use App\Models\AssessmentQuestion;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    public function index(Request $request, Course $course): Response
    {
        $user = $request->user();
        $this->authorizeCourseAccess($user, $course);

        $assessments = $course->assessments()
            ->with('section:id,title')
            ->withCount([
                'questions',
                'attempts as user_attempts_count' => fn (Builder $attempts) => $attempts
                    ->where('user_id', $user->id),
            ])
            ->orderBy('position')
            ->get()
            ->map(fn (Assessment $assessment): array => [
                'id' => $assessment->id,
                'title' => $assessment->title,
                'slug' => $assessment->slug,
                'description' => $assessment->description,
                'section' => $assessment->section->title,
                'questions_count' => $assessment->questions_count,
                'attempts_used' => $assessment->user_attempts_count,
                'max_attempts' => $assessment->max_attempts,
                'url' => route('assessments.show', $assessment),
            ])
            ->all();

        return Inertia::render('learning/assessments-index', [
            'course' => [
                'title' => $course->title,
                'slug' => $course->slug,
            ],
            'assessments' => $assessments,
            'is_admin' => $user->isAdmin(),
        ]);
    }

    public function create(Request $request, Course $course): Response
    {
        $sections = $course->sections()
            ->orderBy('sequence')
            ->get(['id', 'title'])
            ->map(fn (CourseSection $section): array => [
                'id' => $section->id,
                'title' => $section->title,
            ]);
        $selectedSection = $sections->firstWhere('id', $request->integer('course_section_id'))
            ?? $sections->first();

        return Inertia::render('admin/assessment-builder', [
            'course' => [
                'title' => $course->title,
                'slug' => $course->slug,
            ],
            'sections' => $sections->all(),
            'selected_section_id' => $selectedSection['id'] ?? null,
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'course_section_id' => [
                'required',
                'integer',
                Rule::exists('course_sections', 'id')->where('course_id', $course->id),
            ],
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'pass_pct' => ['required', 'integer', 'between:0,100'],
            'max_attempts' => ['required', 'integer', 'between:0,1000'],
            'show_answers' => ['required', 'boolean'],
            'due_at' => ['nullable', 'date'],
            'block_late' => ['required', 'boolean'],
            'pool_size' => ['required', 'integer', 'between:0,500'],
            'certificate_enabled' => ['required', 'boolean'],
            'shuffle_questions' => ['required', 'boolean'],
            'shuffle_answers' => ['required', 'boolean'],
            'questions' => ['required', 'array', 'min:1', 'max:100'],
            'questions.*.question' => ['required', 'string', 'max:2000'],
            'questions.*.options' => ['required', 'array', 'min:2', 'max:6'],
            'questions.*.options.*' => ['required', 'string', 'max:500', 'distinct'],
            'questions.*.answer_index' => ['required', 'integer', 'between:0,5'],
            'questions.*.points' => ['required', 'integer', 'between:1,1000'],
        ]);

        foreach ($validated['questions'] as $index => $question) {
            $validated['questions'][$index]['options'] = \array_values($question['options']);
            if (! \array_key_exists($question['answer_index'], $validated['questions'][$index]['options'])) {
                throw ValidationException::withMessages([
                    "questions.{$index}.answer_index" => 'Choose one of the listed answer options.',
                ]);
            }
        }

        $sectionId = (int) $validated['course_section_id'];
        $section = CourseSection::query()
            ->where('course_id', $course->id)
            ->whereKey($sectionId)
            ->firstOrFail();

        $assessment = DB::transaction(function () use ($validated, $course, $section): Assessment {
            $baseSlug = Str::slug($validated['title']) ?: Str::lower(Str::random(12));
            $slug = $baseSlug;
            $suffix = 2;
            while (Assessment::query()->where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $assessment = $section->assessments()->create([
                'course_id' => $course->id,
                'title' => $validated['title'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'position' => (int) $section->assessments()->max('position') + 1,
                'pass_pct' => $validated['pass_pct'],
                'max_attempts' => $validated['max_attempts'],
                'show_answers' => $validated['show_answers'],
                'due_at' => $validated['due_at'] ?? null,
                'block_late' => $validated['block_late'],
                'pool_size' => $validated['pool_size'],
                'certificate_enabled' => $validated['certificate_enabled'],
                'shuffle_questions' => $validated['shuffle_questions'],
                'shuffle_answers' => $validated['shuffle_answers'],
            ]);

            foreach ($validated['questions'] as $position => $question) {
                $options = [];
                foreach (\array_values($question['options']) as $optionIndex => $text) {
                    $options[] = [
                        'key' => match ($optionIndex) {
                            0 => 'A',
                            1 => 'B',
                            2 => 'C',
                            3 => 'D',
                            4 => 'E',
                            5 => 'F',
                            default => throw new \LogicException('Validated assessment option index is out of range.'),
                        },
                        'text' => $text,
                    ];
                }

                $assessment->questions()->create([
                    'position' => $position + 1,
                    'type' => 'mcq',
                    'question' => $question['question'],
                    'options' => $options,
                    'answer_key' => $options[$question['answer_index']]['key'],
                    'points' => $question['points'],
                ]);
            }

            return $assessment;
        });

        return to_route('assessments.index', $course)
            ->with('success', "{$assessment->title} was created.");
    }

    public function show(Request $request, Assessment $assessment): Response
    {
        $user = $request->user();
        $course = $assessment->course;
        $this->authorizeCourseAccess($user, $course);

        $attemptsUsed = $assessment->attempts()->where('user_id', $user->id)->count();
        $courseStatus = $course->effectiveStatus();
        $isLate = $assessment->due_at !== null && now()->gt($assessment->due_at);
        $canAttempt = ! $user->isAdmin()
            && $courseStatus === 'open'
            && (! $assessment->max_attempts || $attemptsUsed < $assessment->max_attempts)
            && ! ($assessment->block_late && $isLate);
        $reason = $user->isAdmin()
            ? 'Administrators can preview this assessment but cannot submit attempts.'
            : ($courseStatus !== 'open'
                ? 'Participation in this course is closed.'
                : ($assessment->max_attempts && $attemptsUsed >= $assessment->max_attempts
                    ? 'You have used all available attempts.'
                    : ($assessment->block_late && $isLate ? 'The assessment deadline has passed.' : null)));
        $attemptToken = null;
        $questions = [];

        if ($canAttempt || $user->isAdmin()) {
            $questionRows = $assessment->questions()->get();
            if ($assessment->pool_size > 0 && $questionRows->count() > $assessment->pool_size) {
                $questionRows = $questionRows->shuffle()->take($assessment->pool_size);
            }
            if ($assessment->shuffle_questions) {
                $questionRows = $questionRows->shuffle();
            }

            $questions = $questionRows->map(function (AssessmentQuestion $question) use ($assessment): array {
                $options = collect($question->options ?? []);
                if ($assessment->shuffle_answers) {
                    $options = $options->shuffle();
                }

                return [
                    'id' => $question->id,
                    'question' => $question->question,
                    'options' => $options->values()->all(),
                ];
            })->values()->all();

            if ($canAttempt) {
                $attemptToken = (string) Str::uuid();
                $request->session()->put($this->attemptSessionKey($attemptToken), [
                    'user_id' => $user->id,
                    'assessment_id' => $assessment->id,
                    'question_ids' => array_column($questions, 'id'),
                ]);
            }
        }

        return Inertia::render('learning/assessment', [
            'course' => [
                'title' => $course->title,
                'slug' => $course->slug,
            ],
            'assessment' => [
                'id' => $assessment->id,
                'title' => $assessment->title,
                'description' => $assessment->description,
                'pass_pct' => $assessment->pass_pct,
                'due_at' => $assessment->due_at?->toIso8601String(),
                'questions' => $questions,
            ],
            'attempts_used' => $attemptsUsed,
            'max_attempts' => $assessment->max_attempts,
            'can_attempt' => $canAttempt,
            'reason' => $reason,
            'attempt_token' => $attemptToken,
            'submit_url' => route('assessments.attempts.store', $assessment),
            'is_admin' => $user->isAdmin(),
        ]);
    }

    public function submit(Request $request, Assessment $assessment): RedirectResponse
    {
        $user = $request->user();
        abort_unless(! $user->isAdmin(), 403);
        $course = $assessment->course;
        $this->authorizeCourseAccess($user, $course);

        $validated = $request->validate([
            'attempt_token' => ['required', 'uuid'],
            'answers' => ['required', 'array', 'min:1', 'max:100'],
            'answers.*' => ['required', 'string', 'max:20'],
        ]);
        $selection = $request->session()->pull($this->attemptSessionKey($validated['attempt_token']));
        abort_unless(
            \is_array($selection)
                && $selection['user_id'] === $user->id
                && $selection['assessment_id'] === $assessment->id,
            422,
            'Reopen the assessment before submitting your answers.',
        );

        $questionIds = \array_map('intval', $selection['question_ids']);
        $submittedIds = \array_map('intval', \array_keys($validated['answers']));
        sort($questionIds);
        sort($submittedIds);
        abort_unless($submittedIds === $questionIds, 422, 'Submit one answer for every displayed question.');

        $questions = $assessment->questions()
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');
        abort_unless($questions->count() === \count($questionIds), 422, 'The assessment changed. Reopen it and try again.');

        $answers = [];
        $score = 0;
        $total = 0;
        foreach ($questionIds as $questionId) {
            $question = $questions->get($questionId);
            $answer = $validated['answers'][(string) $questionId] ?? null;
            $allowedKeys = collect($question->options ?? [])->pluck('key')->all();
            if (! \in_array($answer, $allowedKeys, true)) {
                throw ValidationException::withMessages([
                    "answers.{$questionId}" => 'Choose a valid answer option.',
                ]);
            }

            $answers[(string) $questionId] = $answer;
            $total += $question->points;
            if ($answer === $question->answer_key) {
                $score += $question->points;
            }
        }

        $attempt = DB::transaction(function () use ($assessment, $user, $course, $answers, $score, $total): AssessmentAttempt {
            $lockedAssessment = Assessment::query()->lockForUpdate()->findOrFail($assessment->id);
            $attemptsUsed = $lockedAssessment->attempts()->where('user_id', $user->id)->count();
            abort_if(
                $lockedAssessment->max_attempts > 0 && $attemptsUsed >= $lockedAssessment->max_attempts,
                422,
                'You have used all available attempts.',
            );
            abort_unless(
                $course->fresh()->effectiveStatus() === 'open',
                403,
                'Participation in this course is closed.',
            );

            $isLate = $lockedAssessment->due_at !== null && now()->gt($lockedAssessment->due_at);
            abort_if($lockedAssessment->block_late && $isLate, 403, 'The assessment deadline has passed.');

            $percentage = $total > 0 ? round($score / $total * 100, 2) : 0;
            $passed = $percentage >= $lockedAssessment->pass_pct;
            $attempt = $lockedAssessment->attempts()->create([
                'user_id' => $user->id,
                'score' => $score,
                'total' => $total,
                'pct' => $percentage,
                'passed' => $passed,
                'answers' => $answers,
                'submitted_at' => now(),
                'is_late' => $isLate,
            ]);

            if ($passed && $lockedAssessment->certificate_enabled) {
                $certificate = AssessmentCertificate::query()->firstOrNew([
                    'assessment_id' => $lockedAssessment->id,
                    'user_id' => $user->id,
                ]);
                $certificate->attempt_id = $attempt->id;
                $certificate->certificate_code ??= (string) Str::uuid();
                $certificate->status = 'issued';
                $certificate->issued_at = Carbon::now();
                $certificate->save();
            }

            return $attempt;
        });

        return to_route('assessments.attempts.show', [$assessment, $attempt]);
    }

    public function showAttempt(Request $request, Assessment $assessment, AssessmentAttempt $attempt): Response
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->role === 'student', 403);
        abort_unless($attempt->assessment_id === $assessment->id, 404);
        abort_unless($user->isAdmin() || $attempt->user_id === $user->id, 403);

        $assessmentQuestions = $assessment->questions()
            ->whereIn('id', \array_map('intval', \array_keys($attempt->answers ?? [])))
            ->get()
            ->keyBy('id');
        $questions = collect($attempt->answers ?? [])
            ->map(function (string $answer, int $questionId) use ($assessmentQuestions, $assessment): ?array {
                $question = $assessmentQuestions->get((int) $questionId);
                if (! $question) {
                    return null;
                }

                $options = collect($question->options ?? []);
                $selected = $options->firstWhere('key', $answer);
                $result = [
                    'question' => $question->question,
                    'selected_answer' => $selected['text'] ?? null,
                ];
                if ($assessment->show_answers) {
                    $correct = $options->firstWhere('key', $question->answer_key);
                    $result['correct_answer'] = $correct['text'] ?? null;
                    $result['is_correct'] = $answer === $question->answer_key;
                }

                return $result;
            })
            ->filter()
            ->values()
            ->all();

        $certificate = $attempt->passed && $assessment->certificate_enabled
            ? route('assessments.certificate', $assessment)
            : null;

        return Inertia::render('learning/assessment-result', [
            'course' => [
                'title' => $assessment->course->title,
                'slug' => $assessment->course->slug,
            ],
            'assessment' => [
                'title' => $assessment->title,
                'show_answers' => $assessment->show_answers,
            ],
            'attempt' => [
                'score' => $attempt->score,
                'total' => $attempt->total,
                'pct' => (float) $attempt->pct,
                'passed' => $attempt->passed,
                'is_late' => $attempt->is_late,
                'submitted_at' => $attempt->submitted_at->toIso8601String(),
                'questions' => $questions,
                'certificate_url' => $certificate,
            ],
        ]);
    }

    public function certificate(Request $request, Assessment $assessment): Response
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403);
        abort_unless($assessment->certificate_enabled, 404);

        $certificate = $assessment->certificates()
            ->where('user_id', $user->id)
            ->where('status', 'issued')
            ->firstOrFail();

        return Inertia::render('learning/certificate', [
            'course' => $assessment->course->title,
            'assessment' => $assessment->title,
            'recipient' => $user->name,
            'certificate_code' => $certificate->certificate_code,
            'issued_at' => $certificate->issued_at->toDateString(),
        ]);
    }

    private function authorizeCourseAccess(User $user, Course $course): void
    {
        abort_unless(
            $user->isAdmin() || ($user->role === 'student' && $course->studentHasAccess($user)),
            403,
        );
    }

    private function attemptSessionKey(string $token): string
    {
        return "assessment_attempt_selection.{$token}";
    }
}

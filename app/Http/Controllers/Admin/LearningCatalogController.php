<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Lesson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LearningCatalogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/catalog', [
            'courses' => Course::query()
                ->with('module:id,title')
                ->withCount('lessons')
                ->withCount('enrollments')
                ->orderBy('title')
                ->get()
                ->map(fn (Course $course): array => [
                    'id' => $course->id,
                    'title' => $course->title,
                    'slug' => $course->slug,
                    'summary' => $course->summary,
                    'module' => $course->module?->title,
                    'lesson_count' => $course->lessons_count,
                    'level' => $course->level,
                    'duration_minutes' => $course->duration_minutes,
                    'banner_url' => $course->banner_path ? Storage::disk('public')->url($course->banner_path) : null,
                    'enrollment_count' => $course->enrollments_count,
                    'status' => $course->effectiveStatus(),
                    'url' => route('courses.show', $course),
                ])
                ->all(),
        ]);
    }

    public function storeCourse(Request $request): RedirectResponse
    {
        $hasLesson = $request->hasAny([
            'lesson_title',
            'lesson_summary',
            'lesson_content',
            'lesson_duration_minutes',
        ]);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:2000'],
            'instructor' => ['nullable', 'string', 'max:150'],
            'level' => ['required', Rule::in(['Beginner', 'Intermediate', 'Advanced', 'All levels'])],
            'lesson_title' => [$hasLesson ? 'required' : 'sometimes', 'string', 'max:150'],
            'lesson_summary' => [$hasLesson ? 'required' : 'sometimes', 'string', 'max:1000'],
            'lesson_content' => [$hasLesson ? 'required' : 'sometimes', 'string', 'max:50000'],
            'lesson_duration_minutes' => [$hasLesson ? 'required' : 'sometimes', 'integer', 'between:1,600'],
            'banner' => ['nullable', 'image', 'max:5120'],
        ]);
        $bannerPath = $request->file('banner')?->store('course-banners', 'public');
        if ($request->hasFile('banner') && $bannerPath === false) {
            throw new \RuntimeException('The course banner could not be stored.');
        }

        try {
            $course = DB::transaction(function () use ($validated, $bannerPath): Course {
                $course = Course::query()->create([
                    'learning_module_id' => null,
                    'title' => $validated['title'],
                    'slug' => $this->uniqueSlug(Course::class, $validated['title']),
                    'summary' => $validated['summary'],
                    'instructor' => $validated['instructor'] ?? '',
                    'level' => $validated['level'],
                    'duration_minutes' => $validated['lesson_duration_minutes'] ?? 0,
                    'banner_path' => $bannerPath,
                    'sequence' => (int) Course::query()->max('sequence') + 1,
                ]);

                $section = $course->sections()->create([
                    'title' => 'Course content',
                    'slug' => 'course-content',
                    'sequence' => 1,
                ]);

                if (isset($validated['lesson_title'])) {
                    $lessonSlug = Str::slug($validated['lesson_title']) ?: Str::lower(Str::random(12));
                    $course->lessons()->create([
                        'course_section_id' => $section->id,
                        'title' => $validated['lesson_title'],
                        'slug' => $lessonSlug,
                        'summary' => $validated['lesson_summary'],
                        'content' => $validated['lesson_content'],
                        'duration_minutes' => $validated['lesson_duration_minutes'],
                        'sequence' => 0,
                    ]);
                }

                return $course;
            });
        } catch (\Throwable $exception) {
            if ($bannerPath) {
                Storage::disk('public')->delete($bannerPath);
            }

            throw $exception;
        }

        return to_route('courses.show', $course)->with('success', "{$course->title} course created. Start building its content.");
    }

    public function updateCourseDetails(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:2000'],
            'level' => ['required', Rule::in(['Beginner', 'Intermediate', 'Advanced', 'All levels'])],
        ]);
        $slug = Str::slug($validated['title']) ?: Str::lower(Str::random(12));

        $course->update([
            ...$validated,
            'slug' => $slug === $course->slug
                ? $course->slug
                : $this->uniqueSlug(Course::class, $validated['title']),
        ]);

        return to_route('courses.show', $course)->with('success', 'Course details updated.');
    }

    public function updateCourseBanner(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'banner' => ['required_without:remove_banner', 'image', 'max:5120'],
            'remove_banner' => ['sometimes', 'boolean'],
        ]);
        $previousBannerPath = $course->banner_path;
        $newBannerPath = $request->file('banner')?->store('course-banners', 'public');

        if ($request->hasFile('banner') && $newBannerPath === false) {
            throw new \RuntimeException('The course banner could not be stored.');
        }

        $course->update([
            'banner_path' => ($validated['remove_banner'] ?? false)
                ? null
                : $newBannerPath,
        ]);

        if (($newBannerPath || ($validated['remove_banner'] ?? false)) && $previousBannerPath) {
            Storage::disk('public')->delete($previousBannerPath);
        }

        return back()->with('success', 'Course banner updated.');
    }

    public function storeSection(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'banner' => ['nullable', 'image', 'max:5120'],
        ]);
        $bannerPath = $request->file('banner')?->store('course-sections', 'public');
        $baseSlug = Str::slug($validated['title']) ?: Str::lower(Str::random(12));
        $slug = $baseSlug;
        $suffix = 2;
        while ($course->sections()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        try {
            $course->sections()->create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'banner_path' => $bannerPath,
                'slug' => $slug,
                'sequence' => (int) $course->sections()->max('sequence') + 1,
            ]);
        } catch (\Throwable $exception) {
            if ($bannerPath) {
                Storage::disk('public')->delete($bannerPath);
            }

            throw $exception;
        }

        return back()->with('success', 'Course module created.');
    }

    public function updateSection(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        abort_unless($section->course_id === $course->id, 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'banner' => ['nullable', 'image', 'max:5120'],
            'remove_banner' => ['sometimes', 'boolean'],
        ]);
        $previousBannerPath = $section->banner_path;
        $newBannerPath = $request->file('banner')?->store('course-sections', 'public');
        $removeBanner = (bool) ($validated['remove_banner'] ?? false);

        try {
            $section->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'banner_path' => $removeBanner
                    ? null
                    : ($newBannerPath ?? $section->banner_path),
            ]);
        } catch (\Throwable $exception) {
            if ($newBannerPath) {
                Storage::disk('public')->delete($newBannerPath);
            }

            throw $exception;
        }

        if (($newBannerPath || $removeBanner) && $previousBannerPath) {
            Storage::disk('public')->delete($previousBannerPath);
        }

        return back()->with('success', 'Course module updated.');
    }

    public function reorderSections(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['required', 'integer', 'distinct', 'exists:course_sections,id'],
        ]);
        $sectionIds = array_map('intval', $validated['sections']);
        $courseSectionIds = $course->sections()->pluck('id')->map(fn ($id) => (int) $id)->all();

        abort_unless(
            count($sectionIds) === count($courseSectionIds)
                && array_diff($sectionIds, $courseSectionIds) === []
                && array_diff($courseSectionIds, $sectionIds) === [],
            422,
            'The course module order is invalid.',
        );

        DB::transaction(function () use ($course, $sectionIds): void {
            foreach ($sectionIds as $index => $sectionId) {
                $course->sections()->whereKey($sectionId)->update([
                    'sequence' => $index + 1,
                ]);
            }
        });

        return back()->with('success', 'Course modules reordered.');
    }

    public function storeLesson(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:1000'],
            'content' => ['required', 'string', 'max:50000'],
            'duration_minutes' => ['required', 'integer', 'between:1,600'],
            'course_section_id' => [
                'nullable',
                'integer',
                Rule::exists('course_sections', 'id')->where('course_id', $course->id),
            ],
        ]);

        $slug = Str::slug($validated['title']);
        if ($slug === '') {
            $slug = Str::lower(Str::random(12));
        }
        $slugBase = $slug;
        $suffix = 2;
        while ($course->lessons()->where('slug', $slug)->exists()) {
            $slug = "{$slugBase}-{$suffix}";
            $suffix++;
        }

        $course->lessons()->create([
            ...$validated,
            'course_section_id' => $validated['course_section_id'] ?? null,
            'slug' => $slug,
            'sequence' => (int) $course->lessons()->max('sequence') + 1,
        ]);
        $course->update([
            'duration_minutes' => $course->lessons()->sum('duration_minutes'),
        ]);

        return back()->with('success', 'Lesson added to the course.');
    }

    public function destroyLesson(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id, 404);

        DB::transaction(function () use ($course, $lesson): void {
            $lesson->delete();
            $course->update([
                'duration_minutes' => $course->lessons()->sum('duration_minutes'),
            ]);
        });

        return back()->with('success', 'Lesson deleted.');
    }

    public function updateSettings(Request $request, Course $course): RedirectResponse
    {
        $validated = $request->validate([
            'access_status' => ['required', Rule::in(['open', 'closed'])],
            'duration_mode' => ['required', Rule::in(['ongoing', 'fixed'])],
            'starts_at' => ['nullable', 'date', 'required_if:duration_mode,fixed'],
            'ends_at' => ['nullable', 'date', 'required_if:duration_mode,fixed', 'after:starts_at'],
            'completed' => ['required', 'boolean'],
            'track_progress' => ['required', 'boolean'],
            'participatory_auto_complete' => ['required', 'boolean'],
            'show_class_roster' => ['required', 'boolean'],
            'allow_messages' => ['required', 'boolean'],
            'students_can_message_course_members' => ['required', 'boolean'],
            'allow_virtual_classroom' => ['required', 'boolean'],
            'hide_inactive_students' => ['required', 'boolean'],
            'mastery_instructors_visible' => ['required', 'boolean'],
            'mastery_students_visible' => ['required', 'boolean'],
        ]);

        $course->update([
            ...Arr::except($validated, ['completed']),
            'starts_at' => $validated['duration_mode'] === 'fixed' ? $validated['starts_at'] : null,
            'ends_at' => $validated['duration_mode'] === 'fixed' ? $validated['ends_at'] : null,
            'completed_at' => $validated['completed'] ? ($course->completed_at ?? now()) : null,
        ]);

        return back()->with('success', 'Course settings saved.');
    }

    /**
     * @param  class-string<Course>  $model
     */
    private function uniqueSlug(string $model, string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $suffix = 2;

        while ($model::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}

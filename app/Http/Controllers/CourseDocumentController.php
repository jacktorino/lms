<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseDocument;
use App\Support\RichContentSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseDocumentController extends Controller
{
    public function store(Request $request, Course $course): RedirectResponse
    {
        $blocks = $request->input('blocks', []);
        $rules = [
            'course_section_id' => [
                'required',
                'integer',
                Rule::exists('course_sections', 'id')->where('course_id', $course->id),
            ],
            'title' => ['required', 'string', 'max:150'],
            'hidden_from_students' => ['required', 'boolean'],
            'blocks' => ['required', 'array', 'min:1', 'max:30'],
            'blocks.*.type' => ['required', Rule::in(['content', 'divider', 'image', 'file', 'link'])],
            'blocks.*.content' => ['nullable', 'string', 'max:50000'],
        ];

        foreach (is_array($blocks) ? $blocks : [] as $index => $block) {
            if (! is_array($block)) {
                continue;
            }

            if (($block['type'] ?? null) === 'content') {
                $rules["blocks.{$index}.content"] = ['required', 'string', 'max:50000'];
            } elseif (($block['type'] ?? null) === 'image') {
                $rules["blocks.{$index}.file"] = ['required', 'image', 'max:5120'];
            } elseif (($block['type'] ?? null) === 'file') {
                $rules["blocks.{$index}.file"] = [
                    'required',
                    File::types(['mp4', 'webm', 'mov', 'avi', 'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt'])
                        ->max('200mb'),
                ];
            } elseif (($block['type'] ?? null) === 'link') {
                $rules["blocks.{$index}.title"] = ['required', 'string', 'max:150'];
                $rules["blocks.{$index}.url"] = ['required', 'url:http,https', 'max:2048'];
            }
        }

        $validated = $request->validate($rules);
        ksort($validated['blocks']);
        $sectionId = (int) $validated['course_section_id'];
        $storedImages = [];
        $storedFiles = [];

        try {
            $document = DB::transaction(function () use ($validated, $course, $sectionId, &$storedImages, &$storedFiles): CourseDocument {
                $documentBlocks = [];

                foreach ($validated['blocks'] as $index => $block) {
                    if ($block['type'] === 'content') {
                        $documentBlocks[] = [
                            'type' => 'content',
                            'content' => RichContentSanitizer::sanitize($block['content']),
                        ];

                        continue;
                    }

                    if ($block['type'] === 'divider') {
                        $documentBlocks[] = ['type' => 'divider'];

                        continue;
                    }

                    if ($block['type'] === 'link') {
                        $documentBlocks[] = [
                            'type' => 'link',
                            'title' => $block['title'],
                            'url' => $block['url'],
                        ];

                        continue;
                    }

                    $file = $block['file'];
                    if ($block['type'] === 'image') {
                        $path = $file->store("course-documents/{$course->id}", 'public');
                        if ($path === false) {
                            throw new \RuntimeException('The document image could not be stored.');
                        }
                        $storedImages[] = $path;
                        $documentBlocks[] = ['type' => 'image', 'path' => $path];

                        continue;
                    }

                    $path = $file->store("course-documents/{$course->id}", 'local');
                    if ($path === false) {
                        throw new \RuntimeException('The document attachment could not be stored.');
                    }
                    $storedFiles[] = $path;
                    $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                    $title = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: 'Document attachment', 250, '');
                    $documentBlocks[] = [
                        'type' => 'file',
                        'path' => $path,
                        'title' => $title,
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    ];
                }

                return CourseDocument::query()->create([
                    'course_id' => $course->id,
                    'course_section_id' => $sectionId,
                    'title' => $validated['title'],
                    'hidden_from_students' => $validated['hidden_from_students'],
                    'blocks' => $documentBlocks,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($storedImages);
            Storage::disk('local')->delete($storedFiles);

            throw $exception;
        }

        return to_route('documents.show', [$course, $document])
            ->with('success', 'Course document created.');
    }

    public function show(Request $request, Course $course, CourseDocument $document): Response|RedirectResponse
    {
        abort_unless($document->course_id === $course->id, 404);
        $user = $request->user();
        if (! $user) {
            return to_route('login');
        }

        if ($user->role === 'student') {
            abort_unless($course->studentHasAccess($user), 403, 'Enroll in this course to access its documents.');
            abort_if($document->hidden_from_students, 404);
        }

        $blocks = collect($document->blocks)->map(function (array $block, int $index) use ($course, $document): array {
            if ($block['type'] === 'content') {
                return [
                    'type' => 'content',
                    'content' => RichContentSanitizer::sanitize($block['content']),
                ];
            }

            if ($block['type'] === 'image') {
                return [
                    'type' => 'image',
                    'url' => Storage::disk('public')->url($block['path']),
                ];
            }

            if ($block['type'] === 'file') {
                return [
                    'type' => 'file',
                    'title' => $block['title'],
                    'url' => route('documents.files.download', [$course, $document, $index]),
                    'is_video' => str_starts_with($block['mime_type'], 'video/'),
                ];
            }

            if ($block['type'] === 'link') {
                return [
                    'type' => 'link',
                    'title' => $block['title'],
                    'url' => $block['url'],
                ];
            }

            return $block;
        })->all();

        return Inertia::render('learning/document', [
            'course' => [
                'title' => $course->title,
                'slug' => $course->slug,
            ],
            'document' => [
                'title' => $document->title,
                'hidden_from_students' => $document->hidden_from_students,
                'blocks' => $blocks,
            ],
        ]);
    }

    public function download(Request $request, Course $course, CourseDocument $document, int $index): StreamedResponse
    {
        abort_unless($document->course_id === $course->id, 404);
        $user = $request->user();
        if ($user->role === 'student') {
            abort_unless($course->studentHasAccess($user), 403, 'Enroll in this course to access its documents.');
            abort_if($document->hidden_from_students, 404);
        }

        $block = $document->blocks[$index] ?? null;
        abort_unless(is_array($block) && ($block['type'] ?? null) === 'file', 404);
        abort_unless(Storage::disk('local')->exists($block['path']), 404);

        $inline = str_starts_with($block['mime_type'], 'video/');
        $response = Storage::disk('local')->response(
            $block['path'],
            basename(str_replace('\\', '/', $block['title'])),
            [
                'Content-Type' => $block['mime_type'],
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                $inline ? 'inline' : 'attachment',
                basename(str_replace('\\', '/', $block['title'])),
            ),
        );

        return $response;
    }
}

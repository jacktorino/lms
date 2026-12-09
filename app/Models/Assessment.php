<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $course_id
 * @property int $course_section_id
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property int $position
 * @property int $pass_pct
 * @property int $max_attempts
 * @property bool $show_answers
 * @property Carbon|null $due_at
 * @property bool $block_late
 * @property int $pool_size
 * @property bool $certificate_enabled
 * @property bool $shuffle_questions
 * @property bool $shuffle_answers
 * @property-read int|null $questions_count
 * @property-read int|null $user_attempts_count
 * @property-read Course $course
 * @property-read CourseSection $section
 */
#[Fillable([
    'course_id',
    'course_section_id',
    'title',
    'slug',
    'description',
    'position',
    'pass_pct',
    'max_attempts',
    'show_answers',
    'due_at',
    'block_late',
    'pool_size',
    'certificate_enabled',
    'shuffle_questions',
    'shuffle_answers',
    'question_flow',
    'allow_backtrack',
])]
class Assessment extends Model
{
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'show_answers' => 'boolean',
            'block_late' => 'boolean',
            'certificate_enabled' => 'boolean',
            'shuffle_questions' => 'boolean',
            'shuffle_answers' => 'boolean',
            'allow_backtrack' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<CourseSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'course_section_id');
    }

    /**
     * @return HasMany<AssessmentQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(AssessmentQuestion::class)->orderBy('position');
    }

    /**
     * @return HasMany<AssessmentAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    /**
     * @return HasMany<AssessmentCertificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(AssessmentCertificate::class);
    }
}

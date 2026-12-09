<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $assessment_id
 * @property int $user_id
 * @property int $score
 * @property int $total
 * @property float $pct
 * @property bool $passed
 * @property array<int, string> $answers
 * @property Carbon $submitted_at
 * @property bool $is_late
 */
#[Fillable(['assessment_id', 'user_id', 'score', 'total', 'pct', 'passed', 'answers', 'submitted_at', 'is_late'])]
class AssessmentAttempt extends Model
{
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'passed' => 'boolean',
            'is_late' => 'boolean',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Assessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

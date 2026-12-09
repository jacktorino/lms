<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $assessment_id
 * @property int $position
 * @property string $question
 * @property array<int, array{key: string, text: string}> $options
 * @property string $answer_key
 * @property int $points
 */
#[Fillable(['assessment_id', 'position', 'type', 'question', 'options', 'answer_key', 'points'])]
class AssessmentQuestion extends Model
{
    protected function casts(): array
    {
        return ['options' => 'array'];
    }

    /**
     * @return BelongsTo<Assessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }
}

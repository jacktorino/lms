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
 * @property int|null $attempt_id
 * @property string $certificate_code
 * @property string $status
 * @property Carbon $issued_at
 */
#[Fillable(['assessment_id', 'user_id', 'attempt_id', 'certificate_code', 'status', 'issued_at'])]
class AssessmentCertificate extends Model
{
    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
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

    /**
     * @return BelongsTo<AssessmentAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class);
    }
}

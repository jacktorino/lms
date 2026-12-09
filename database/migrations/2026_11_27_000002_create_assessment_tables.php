<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_section_id')->constrained()->cascadeOnDelete();
            $table->string('title', 190);
            $table->string('slug', 190)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedSmallInteger('pass_pct')->default(60);
            $table->unsignedSmallInteger('max_attempts')->default(0);
            $table->boolean('show_answers')->default(true);
            $table->dateTime('due_at')->nullable();
            $table->boolean('block_late')->default(false);
            $table->unsignedSmallInteger('pool_size')->default(0);
            $table->boolean('certificate_enabled')->default(true);
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_answers')->default(true);
            $table->string('question_flow', 12)->default('continuous');
            $table->boolean('allow_backtrack')->default(true);
            $table->timestamps();
            $table->index(['course_section_id', 'position']);
        });

        Schema::create('assessment_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('type', 20)->default('mcq');
            $table->text('question');
            $table->json('options');
            $table->string('answer_key', 20);
            $table->unsignedInteger('points')->default(1);
            $table->timestamps();
            $table->index(['assessment_id', 'position']);
        });

        Schema::create('assessment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->decimal('pct', 5, 2)->default(0);
            $table->boolean('passed')->default(false);
            $table->json('answers');
            $table->dateTime('submitted_at');
            $table->boolean('is_late')->default(false);
            $table->timestamps();
            $table->index(['assessment_id', 'user_id', 'submitted_at']);
        });

        Schema::create('assessment_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attempt_id')->nullable()->constrained('assessment_attempts')->nullOnDelete();
            $table->uuid('certificate_code')->unique();
            $table->string('status', 20)->default('issued');
            $table->dateTime('issued_at');
            $table->timestamps();
            $table->unique(['assessment_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_certificates');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('assessments');
    }
};

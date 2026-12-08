<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The supplied MariaDB dump is the source of truth for the legacy LMS
        // entities. Keep the newer learning experience tables intact and add
        // the dump's fields/tables so both generations can coexist.
        $this->addColumns('users', [
            'student_no' => fn (Blueprint $table) => $table->string('student_no', 50)->nullable(),
            'section' => fn (Blueprint $table) => $table->string('section', 100)->nullable(),
            'password_hash' => fn (Blueprint $table) => $table->string('password_hash', 255)->nullable(),
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('active'),
            'last_login_at' => fn (Blueprint $table) => $table->dateTime('last_login_at')->nullable(),
            'avatar' => fn (Blueprint $table) => $table->string('avatar', 64)->nullable(),
            'last_name' => fn (Blueprint $table) => $table->string('last_name', 100)->nullable(),
            'first_name' => fn (Blueprint $table) => $table->string('first_name', 100)->nullable(),
            'middle_name' => fn (Blueprint $table) => $table->string('middle_name', 100)->nullable(),
            'date_enrolled' => fn (Blueprint $table) => $table->dateTime('date_enrolled')->nullable(),
            'modality' => fn (Blueprint $table) => $table->string('modality', 100)->nullable(),
            'class_id' => fn (Blueprint $table) => $table->string('class_id', 100)->nullable(),
            'subject' => fn (Blueprint $table) => $table->string('subject', 200)->nullable(),
            'schedule' => fn (Blueprint $table) => $table->string('schedule', 200)->nullable(),
        ]);

        $this->addColumns('courses', [
            'category' => fn (Blueprint $table) => $table->string('category', 100)->default('General'),
            'description' => fn (Blueprint $table) => $table->text('description')->nullable(),
            'instructor_id' => fn (Blueprint $table) => $table->unsignedBigInteger('instructor_id')->nullable(),
            'duration' => fn (Blueprint $table) => $table->string('duration', 80)->default('Self-paced'),
            'price' => fn (Blueprint $table) => $table->decimal('price', 10, 2)->default(0),
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('published'),
            'cover_image' => fn (Blueprint $table) => $table->string('cover_image', 64)->nullable(),
            'max_students' => fn (Blueprint $table) => $table->unsignedInteger('max_students')->default(50),
        ]);

        $this->createLegacyTables();
    }

    private function addColumns(string $tableName, array $columns): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        $missing = array_filter($columns, fn (callable $definition, string $column): bool => ! Schema::hasColumn($tableName, $column), ARRAY_FILTER_USE_BOTH);
        if ($missing === []) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($missing): void {
            foreach ($missing as $definition) {
                $definition($table);
            }
        });
    }

    private function createLegacyTables(): void
    {
        $tables = [
            'announcements' => function (Blueprint $table): void {
                $table->id();
                $table->string('title', 200);
                $table->text('body');
                $table->unsignedBigInteger('author_id')->nullable();
                $table->timestamp('created_at')->nullable();
            },
            'course_modules' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('course_id');
                $table->unsignedInteger('position');
                $table->string('title', 190);
                $table->text('description')->nullable();
                $table->string('cover_image', 64)->nullable();
            },
            'course_teachers' => function (Blueprint $table): void {
                $table->unsignedBigInteger('course_id');
                $table->unsignedBigInteger('teacher_id');
                $table->primary(['course_id', 'teacher_id']);
            },
            'enrollments' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('course_id');
                $table->unsignedTinyInteger('progress')->default(0);
                $table->string('status', 20)->default('active');
                $table->timestamp('enrolled_at')->nullable();
                $table->dateTime('date_enrolled')->nullable();
                $table->string('modality', 100)->nullable();
                $table->string('class_id', 100)->nullable();
                $table->string('subject', 200)->nullable();
                $table->string('section', 100)->nullable();
                $table->string('schedule', 200)->nullable();
            },
            'graph_mailbox_connection' => function (Blueprint $table): void {
                $table->id();
                $table->text('access_token')->nullable();
                $table->text('refresh_token')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->string('user_email')->nullable();
                $table->string('display_name')->nullable();
                $table->timestamp('updated_at')->nullable();
            },
            'item_blocks' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('item_id');
                $table->unsignedInteger('position');
                $table->string('type', 40);
                $table->text('content')->nullable();
                $table->string('file_name')->nullable();
                $table->string('file_path')->nullable();
            },
            'item_completions' => function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('item_id');
                $table->timestamp('completed_at')->nullable();
                $table->primary(['user_id', 'item_id']);
            },
            'item_timers' => function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('item_id');
                $table->timestamp('started_at')->nullable();
                $table->unsignedInteger('elapsed_seconds')->default(0);
                $table->timestamp('last_ping')->nullable();
                $table->primary(['user_id', 'item_id']);
            },
            'messages' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('sender_id')->nullable();
                $table->unsignedBigInteger('recipient_id')->nullable();
                $table->text('body')->nullable();
                $table->timestamp('created_at')->nullable();
            },
            'module_items' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('module_id');
                $table->string('folder')->nullable();
                $table->string('title', 190);
                $table->longText('content')->nullable();
                $table->unsignedInteger('position')->default(0);
                $table->string('file_name')->nullable();
                $table->string('file_path')->nullable();
                $table->string('kind', 40)->default('lesson');
                $table->unsignedInteger('duration_minutes')->default(0);
            },
            'quiz_attempts' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('item_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedInteger('score')->default(0);
                $table->unsignedInteger('total')->default(0);
                $table->decimal('pct', 5, 2)->default(0);
                $table->boolean('passed')->default(false);
                $table->text('answers')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->boolean('is_late')->default(false);
            },
            'quiz_certificates' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('item_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('attempt_id')->nullable();
                $table->string('status', 20)->default('issued');
                $table->dateTime('issued_at')->nullable();
                $table->timestamp('created_at')->nullable();
            },
            'quiz_questions' => function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('item_id');
                $table->unsignedInteger('position');
                $table->string('type', 20)->default('mcq');
                $table->text('question');
                $table->text('options')->nullable();
                $table->text('answer')->nullable();
                $table->unsignedInteger('points')->default(1);
            },
            'quiz_settings' => function (Blueprint $table): void {
                $table->unsignedBigInteger('item_id')->primary();
                $table->string('label', 20)->default('Quiz');
                $table->text('description')->nullable();
                $table->unsignedInteger('pass_pct')->default(60);
                $table->unsignedInteger('max_attempts')->default(0);
                $table->boolean('show_answers')->default(true);
                $table->dateTime('due_at')->nullable();
                $table->boolean('block_late')->default(false);
                $table->unsignedInteger('pool_size')->default(0);
                $table->boolean('certificate_enabled')->default(true);
                $table->boolean('shuffle_questions')->default(true);
                $table->boolean('shuffle_answers')->default(true);
                $table->string('question_flow', 12)->default('continuous');
                $table->boolean('allow_backtrack')->default(true);
            },
        ];

        foreach ($tables as $name => $definition) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, $definition);
            }
        }
    }

    public function down(): void
    {
        foreach (['quiz_settings', 'quiz_questions', 'quiz_certificates', 'quiz_attempts', 'module_items', 'messages', 'item_timers', 'item_completions', 'item_blocks', 'graph_mailbox_connection', 'enrollments', 'course_teachers', 'course_modules', 'announcements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

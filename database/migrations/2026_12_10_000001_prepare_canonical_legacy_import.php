<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table): void {
            if (! Schema::hasColumn('course_enrollments', 'progress')) {
                $table->unsignedTinyInteger('progress')->default(0);
            }
            if (! Schema::hasColumn('course_enrollments', 'status')) {
                $table->string('status', 20)->default('active');
            }
            if (! Schema::hasColumn('course_enrollments', 'date_enrolled')) {
                $table->dateTime('date_enrolled')->nullable();
            }
            if (! Schema::hasColumn('course_enrollments', 'modality')) {
                $table->string('modality', 100)->nullable();
            }
            if (! Schema::hasColumn('course_enrollments', 'class_id')) {
                $table->string('class_id', 100)->nullable();
            }
            if (! Schema::hasColumn('course_enrollments', 'subject')) {
                $table->string('subject', 200)->nullable();
            }
            if (! Schema::hasColumn('course_enrollments', 'section')) {
                $table->string('section', 100)->nullable();
            }
            if (! Schema::hasColumn('course_enrollments', 'schedule')) {
                $table->string('schedule', 200)->nullable();
            }
        });

        if (Schema::hasTable('messages') && ! Schema::hasColumn('messages', 'read_at')) {
            Schema::table('messages', function (Blueprint $table): void {
                $table->timestamp('read_at')->nullable();
            });
        }

        if (Schema::hasTable('direct_messages') && ! Schema::hasColumn('direct_messages', 'read_at')) {
            Schema::table('direct_messages', function (Blueprint $table): void {
                $table->timestamp('read_at')->nullable();
            });
        }

        if (! Schema::hasTable('legacy_import_runs')) {
            Schema::create('legacy_import_runs', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->char('dump_sha256', 64)->unique();
                $table->json('report');
                $table->timestamp('imported_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('This migration is forward-only; restore a verified database backup to reverse it.');
    }
};

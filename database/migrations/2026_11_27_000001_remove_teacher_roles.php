<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        if (! Schema::hasTable('removed_user_roles')) {
            Schema::create('removed_user_roles', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->primary();
                $table->string('previous_role', 32);
            });
        }

        DB::table('users')
            ->whereIn('role', ['teacher', 'course_designer'])
            ->select(['id', 'role'])
            ->orderBy('id')
            ->chunkById(100, function ($users): void {
                DB::table('removed_user_roles')->insertOrIgnore(
                    $users->map(fn (object $user): array => [
                        'user_id' => $user->id,
                        'previous_role' => $user->role,
                    ])->all(),
                );

                DB::table('users')
                    ->whereIn('id', $users->pluck('id'))
                    ->update(['role' => 'student']);
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('removed_user_roles') || ! Schema::hasTable('users')) {
            return;
        }

        DB::table('removed_user_roles')
            ->orderBy('user_id')
            ->get()
            ->each(function (object $record): void {
                DB::table('users')
                    ->where('id', $record->user_id)
                    ->where('role', 'student')
                    ->update(['role' => $record->previous_role]);
            });

        Schema::dropIfExists('removed_user_roles');
    }
};

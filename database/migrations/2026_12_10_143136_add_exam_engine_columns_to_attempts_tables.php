<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('correct_count')->nullable();
            $table->boolean('passed')->nullable();
        });

        Schema::table('attempt_answers', function (Blueprint $table) {
            $table->unsignedSmallInteger('position');
            $table->unique(['attempt_id', 'position']);
        });

        // One open attempt per user and exam. Practice (exam_id null) is unaffected.
        DB::statement(
            'CREATE UNIQUE INDEX attempts_one_open_per_exam
             ON attempts (user_id, exam_id)
             WHERE submitted_at IS NULL AND exam_id IS NOT NULL'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS attempts_one_open_per_exam');

        Schema::table('attempt_answers', function (Blueprint $table) {
            $table->dropUnique([
                'attempt_id',
                'position',
            ]);
            $table->dropColumn('position');
        });

        Schema::table('attempts', function (Blueprint $table) {
            $table->dropColumn([
                'correct_count',
                'passed',
            ]);
        });
    }
};

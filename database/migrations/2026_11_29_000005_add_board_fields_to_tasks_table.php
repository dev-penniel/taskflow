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
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('board_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->foreignId('board_column_id')->nullable()->after('board_id')->constrained('board_columns')->nullOnDelete();
            $table->string('priority')->default('medium')->after('status')->index();
            $table->date('start_date')->nullable()->after('priority');

            $table->index(['business_id', 'status']);
            $table->index(['board_id', 'board_column_id']);
            $table->index(['priority', 'status']);
        });

        Schema::create('task_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'user_id']);
            $table->index('user_id');
        });

        $this->migrateExistingTasks();
    }

    /**
     * Attach existing tasks to their project's default board and column.
     */
    protected function migrateExistingTasks(): void
    {
        $now = now();

        $tasks = DB::table('tasks')->get();

        foreach ($tasks as $task) {
            $project = DB::table('projects')->where('id', $task->project_id)->first();
            $board = DB::table('boards')->where('project_id', $task->project_id)->orderBy('id')->first();

            $columnId = null;

            if ($board !== null) {
                $column = DB::table('board_columns')
                    ->where('board_id', $board->id)
                    ->where('maps_to', $task->status)
                    ->orderBy('position')
                    ->first();

                $columnId = $column?->id;
            }

            DB::table('tasks')->where('id', $task->id)->update([
                'business_id' => $project?->business_id,
                'board_id' => $board?->id,
                'board_column_id' => $columnId,
            ]);

            if ($task->assigned_user_id !== null) {
                DB::table('task_user')->insertOrIgnore([
                    'task_id' => $task->id,
                    'user_id' => $task->assigned_user_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_user');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'status']);
            $table->dropIndex(['board_id', 'board_column_id']);
            $table->dropIndex(['priority', 'status']);
            $table->dropConstrainedForeignId('business_id');
            $table->dropConstrainedForeignId('board_id');
            $table->dropConstrainedForeignId('board_column_id');
            $table->dropColumn(['priority', 'start_date']);
        });
    }
};

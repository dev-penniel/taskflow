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
        Schema::create('boards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status')->default('active')->index();
            $table->date('due_date')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('board_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('member')->index();
            $table->timestamps();

            $table->unique(['board_id', 'user_id']);
        });

        Schema::create('board_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('board_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->unsignedInteger('position')->default(0);
            $table->string('color')->default('zinc');
            $table->string('maps_to')->default('pending');
            $table->boolean('is_completed')->default(false);
            $table->timestamps();

            $table->unique(['board_id', 'slug']);
            $table->index(['board_id', 'position']);
        });

        $this->createDefaultBoards();
    }

    /**
     * Give every existing project a general board and default workflow columns.
     */
    protected function createDefaultBoards(): void
    {
        $now = now();

        $projects = DB::table('projects')->whereNotNull('business_id')->get();

        foreach ($projects as $project) {
            $boardId = DB::table('boards')->insertGetId([
                'business_id' => $project->business_id,
                'project_id' => $project->id,
                'name' => 'General',
                'description' => 'Default board created for existing work.',
                'status' => 'active',
                'due_date' => $project->due_date,
                'created_by' => $project->owner_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($project->owner_id !== null) {
                DB::table('board_user')->insertOrIgnore([
                    'board_id' => $boardId,
                    'user_id' => $project->owner_id,
                    'role' => 'manager',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $columns = [
                ['name' => 'To Do', 'slug' => 'to-do', 'color' => 'zinc', 'maps_to' => 'pending', 'is_completed' => false],
                ['name' => 'In Progress', 'slug' => 'in-progress', 'color' => 'blue', 'maps_to' => 'in_progress', 'is_completed' => false],
                ['name' => 'Review', 'slug' => 'review', 'color' => 'amber', 'maps_to' => 'in_progress', 'is_completed' => false],
                ['name' => 'Completed', 'slug' => 'completed', 'color' => 'green', 'maps_to' => 'completed', 'is_completed' => true],
            ];

            foreach ($columns as $position => $column) {
                DB::table('board_columns')->insert([
                    'board_id' => $boardId,
                    'name' => $column['name'],
                    'slug' => $column['slug'],
                    'position' => $position,
                    'color' => $column['color'],
                    'maps_to' => $column['maps_to'],
                    'is_completed' => $column['is_completed'],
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
        Schema::dropIfExists('board_columns');
        Schema::dropIfExists('board_user');
        Schema::dropIfExists('boards');
    }
};

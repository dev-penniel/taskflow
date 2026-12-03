<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->timestamp('archived_at')->nullable()->after('status');
            $table->timestamp('completed_at')->nullable()->after('archived_at');
            $table->index(['business_id', 'status']);
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('member')->index();
            $table->timestamps();

            $table->unique(['project_id', 'user_id']);
        });

        $this->migrateExistingProjects();
    }

    /**
     * Place existing projects inside a default business so no data is lost.
     */
    protected function migrateExistingProjects(): void
    {
        $projects = DB::table('projects')->get();

        if ($projects->isEmpty()) {
            return;
        }

        $now = now();

        $businessId = DB::table('businesses')->insertGetId([
            'name' => 'TaskFlow Workspace',
            'slug' => Str::slug('TaskFlow Workspace').'-'.Str::lower(Str::random(6)),
            'description' => 'Default business created when multi-business support was enabled.',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('projects')->whereNull('business_id')->update(['business_id' => $businessId]);

        $adminIds = DB::table('users')->where('role', 'admin')->pluck('id');

        foreach ($adminIds as $adminId) {
            DB::table('business_user')->insertOrIgnore([
                'business_id' => $businessId,
                'user_id' => $adminId,
                'role' => 'business_admin',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $ownerIds = $projects->pluck('owner_id')->unique()->filter();

        foreach ($ownerIds as $ownerId) {
            DB::table('business_user')->insertOrIgnore([
                'business_id' => $businessId,
                'user_id' => $ownerId,
                'role' => 'project_manager',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($projects as $project) {
            if ($project->owner_id === null) {
                continue;
            }

            DB::table('project_user')->insertOrIgnore([
                'project_id' => $project->id,
                'user_id' => $project->owner_id,
                'role' => 'manager',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_user');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'status']);
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['archived_at', 'completed_at']);
        });
    }
};

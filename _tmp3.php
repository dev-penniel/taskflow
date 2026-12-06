<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$owner = App\Models\User::factory()->create();
$other = App\Models\User::factory()->create();
$project = App\Models\Project::factory()->create(['owner_id' => $owner->id]);
$board = App\Models\Board::factory()->create(['project_id' => $project->id]);
$board->members()->attach($other->id, ['role' => 'member']);
$note = $board->notes()->create(['user_id'=>$owner->id,'title'=>'Original','body'=>'Original body','color'=>'amber']);

echo "can update: " . ($other->can('update', $note) ? 'yes':'no') . "\n";
echo "can delete: " . ($other->can('delete', $note) ? 'yes':'no') . "\n";
echo "policy: " . json_encode(Gate::getPolicyFor(App\Models\BoardNote::class)) . "\n";

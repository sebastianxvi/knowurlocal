<?php

use App\Models\CollaborationTask;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
        $table->string('email')->unique();
        $table->string('password');
        $table->string('role')->default('user');
        $table->unsignedBigInteger('agency_id')->nullable();
        $table->string('status')->default('active');
        $table->timestamps();
    });

    Schema::create('agencies', function (Blueprint $table) {
        $table->id();
        $table->string('agency_name')->nullable();
        $table->string('agency_abbreviation')->nullable();
        $table->timestamp('deleted_at')->nullable();
        $table->timestamps();
    });

    Schema::create('collaboration_tasks', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('created_by_id');
        $table->unsignedBigInteger('assigned_to_id');
        $table->string('task_type', 32);
        $table->string('status', 24)->default('open');
        $table->string('target_type', 80)->nullable();
        $table->unsignedBigInteger('target_id')->nullable();
        $table->string('target_label_snapshot', 255)->nullable();
        $table->string('title', 140);
        $table->text('description')->nullable();
        $table->timestamp('due_at')->nullable();
        $table->timestamp('completed_at')->nullable();
        $table->timestamps();
    });

    Schema::create('user_logs', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->string('target_type', 60)->nullable();
        $table->unsignedBigInteger('target_id')->nullable();
        $table->string('action');
        $table->string('page')->nullable();
        $table->string('role')->nullable();
        $table->string('ip_address', 45)->nullable();
        $table->text('device')->nullable();
        $table->json('new_values')->nullable();
        $table->text('description')->nullable();
        $table->timestamps();
    });
});

function createCollaborationUser(string $role, string $email): User
{
    return User::query()->create([
        'first_name' => ucfirst($role),
        'last_name' => 'User',
        'email' => $email,
        'password' => 'test-password',
        'role' => $role,
        'status' => 'active',
    ]);
}

it('allows general collaboration tasks without a linked record and retains instructions', function () {
    $creator = createCollaborationUser('superadmin', 'creator@example.test');
    $assignee = createCollaborationUser('admin', 'assignee@example.test');
    $instructions = 'Coordinate the content update with the agency team and report the outcome.';

    $response = $this->actingAs($creator)
        ->postJson(route('admin.dashboard.collaboration.store'), [
            'task_type' => 'task',
            'assigned_to_id' => $assignee->id,
            'title' => 'Coordinate the agency update',
            'description' => $instructions,
        ])
        ->assertCreated()
        ->assertJsonPath('created_count', 1)
        ->assertJsonPath('task.type', 'General task')
        ->assertJsonPath('task.description', $instructions)
        ->assertJsonPath('task.target_label', 'General task');

    $task = CollaborationTask::query()->firstOrFail();
    $html = view('partials.collaboration-task-details', ['task' => $task])->render();

    expect($task->target_type)->toBeNull()
        ->and($task->target_id)->toBeNull()
        ->and($task->description)->toBe($instructions)
        ->and($html)->toContain('View task details')
        ->and($html)->toContain($instructions)
        ->and($html)->toContain('No linked record');
});

it('allows an agency admin to request general work from a system admin', function () {
    $agencyId = DB::table('agencies')->insertGetId([
        'agency_name' => 'Test Agency',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $creator = createCollaborationUser('agency_admin', 'agency-admin@example.test');
    $creator->agency_id = $agencyId;
    $creator->save();
    $assignee = createCollaborationUser('superadmin', 'system-admin@example.test');
    $instructions = 'Please advise which office should receive this citizen inquiry.';

    $this->actingAs($creator)
        ->postJson(route('agency-admin.collaboration.store'), [
            'task_type' => 'assist',
            'assigned_to_id' => $assignee->id,
            'title' => 'Request routing advice',
            'description' => $instructions,
        ])
        ->assertCreated()
        ->assertJsonPath('task.description', $instructions)
        ->assertJsonPath('task.target_label', 'General task');

    $task = CollaborationTask::query()->firstOrFail();

    expect($task->created_by_id)->toBe($creator->id)
        ->and($task->assigned_to_id)->toBe($assignee->id)
        ->and($task->target_type)->toBeNull()
        ->and($task->description)->toBe($instructions);
});

<?php

use App\Models\Agency;
use App\Models\SupportRequest;
use App\Models\SupportRequestResponse;
use App\Models\SupportResponseComponent;
use App\Models\User;
use App\Models\UserLog;
use App\Services\AuditLogService;
use App\Services\SupportRequestNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
        $table->string('email')->nullable();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        $table->string('role')->default('user');
        $table->unsignedBigInteger('agency_id')->nullable();
        $table->string('status')->default('active');
        $table->string('remember_token')->nullable();
        $table->timestamps();
    });

    Schema::create('agencies', function (Blueprint $table) {
        $table->id();
        $table->string('agency_name')->nullable();
        $table->timestamp('deleted_at')->nullable();
        $table->timestamps();
    });

    Schema::create('support_requests', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->unsignedBigInteger('agency_id')->nullable();
        $table->text('question');
        $table->text('answer')->nullable();
        $table->string('answer_image')->nullable();
        $table->string('status')->default('pending');
        $table->timestamp('answered_at')->nullable();
        $table->timestamp('answer_seen_at')->nullable();
        $table->timestamp('citizen_activity_at')->nullable();
        $table->timestamp('deleted_at')->nullable();
        $table->timestamp('user_deleted_at')->nullable();
        $table->text('trash_reason')->nullable();
        $table->timestamp('trash_seen_at')->nullable();
        $table->timestamps();
    });

    Schema::create('support_request_responses', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('support_request_id');
        $table->unsignedBigInteger('admin_id')->nullable();
        $table->string('status')->default('draft');
        $table->timestamp('forwarded_at')->nullable();
        $table->timestamp('responded_at')->nullable();
        $table->text('follow_up_reason')->nullable();
        $table->timestamps();
    });

    Schema::create('support_response_components', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('support_request_response_id');
        $table->string('type', 30);
        $table->text('content');
        $table->string('label', 255)->nullable();
        $table->unsignedInteger('sort_order')->default(0);
        $table->timestamps();
    });
});

function createCitizen(): User
{
    return User::query()->create([
        'first_name' => 'Test',
        'last_name' => 'Citizen',
        'email' => uniqid('citizen-', true).'@example.test',
        'password' => 'test-password',
        'role' => 'user',
        'status' => 'active',
    ]);
}

function createForwardedTicket(User $citizen, string $message): array
{
    $ticket = SupportRequest::query()->create([
        'user_id' => $citizen->id,
        'question' => 'Please help with this request.',
        'status' => 'awaiting_confirmation',
    ]);

    $response = SupportRequestResponse::query()->create([
        'support_request_id' => $ticket->id,
        'status' => 'forwarded',
        'forwarded_at' => now(),
    ]);

    $components = [
        ['type' => 'text', 'content' => $message, 'label' => null, 'sort_order' => 0],
        ['type' => 'image', 'content' => 'responses/image-1.png', 'label' => 'Image 1', 'sort_order' => 1],
        ['type' => 'image', 'content' => 'responses/image-2.png', 'label' => 'Image 2', 'sort_order' => 2],
        ['type' => 'image', 'content' => 'responses/image-3.png', 'label' => 'Image 3', 'sort_order' => 3],
        ['type' => 'file', 'content' => 'responses/report.pdf', 'label' => 'Report', 'sort_order' => 4],
        ['type' => 'link', 'content' => 'https://example.test/details', 'label' => 'Details', 'sort_order' => 5],
        ['type' => 'qr_code', 'content' => 'https://example.test/qr-destination', 'label' => 'QR code', 'sort_order' => 6],
    ];

    foreach ($components as $component) {
        SupportResponseComponent::query()->create([
            'support_request_response_id' => $response->id,
            ...$component,
        ]);
    }

    return [$ticket->fresh(), $response->fresh()];
}

it('returns a compact response payload for live inquiry refreshes', function () {
    $citizen = createCitizen();
    $longMessage = str_repeat('The agency response contains the requested steps. ', 95);
    [$ticket] = createForwardedTicket($citizen, $longMessage);
    $inquiryUrl = route('user.inquiries.show', ['id' => $ticket->id]);

    $this->actingAs($citizen)
        ->getJson($inquiryUrl.'?realtime=1')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonMissingPath('card_html')
        ->assertJsonPath('inquiry.latest_response.components.0.content', $longMessage)
        ->assertJsonPath('inquiry.latest_response.components.1.type', 'image')
        ->assertJsonPath('inquiry.responses.0.follow_up_reason', null)
        ->assertJsonMissingPath('inquiry.responses.0.components');

    $this->actingAs($citizen)
        ->getJson($inquiryUrl)
        ->assertOk()
        ->assertJsonStructure(['card_html']);
});

it('forwards a long response with several attachments through the agency endpoint', function () {
    $citizen = createCitizen();
    $agency = Agency::query()->create(['agency_name' => 'Test Agency']);
    $agencyAdmin = User::query()->create([
        'first_name' => 'Agency',
        'last_name' => 'Admin',
        'email' => uniqid('agency-admin-', true).'@example.test',
        'password' => 'test-password',
        'role' => 'agency_admin',
        'agency_id' => $agency->id,
        'status' => 'active',
    ]);
    $ticket = SupportRequest::query()->create([
        'user_id' => $citizen->id,
        'agency_id' => $agency->id,
        'question' => 'Please help with this request.',
        'status' => 'pending',
    ]);

    Storage::fake('private');
    $notifications = Mockery::mock(SupportRequestNotificationService::class);
    $notifications->shouldReceive('responseCreated')->once()->andReturn(null);
    app()->instance(SupportRequestNotificationService::class, $notifications);

    $longMessage = str_repeat('The agency response contains the requested steps. ', 95);
    $components = [
        ['type' => 'text', 'content' => $longMessage],
        ['type' => 'image', 'file' => UploadedFile::fake()->create('image-1.png', 24, 'image/png')],
        ['type' => 'image', 'file' => UploadedFile::fake()->create('image-2.png', 24, 'image/png')],
        ['type' => 'image', 'file' => UploadedFile::fake()->create('image-3.png', 24, 'image/png')],
        ['type' => 'file', 'file' => UploadedFile::fake()->create('report.pdf', 48, 'application/pdf')],
        ['type' => 'link', 'content' => 'https://example.test/details', 'label' => 'Details'],
        ['type' => 'qr_code', 'content' => 'https://example.test/qr-destination', 'label' => 'QR code'],
    ];

    $form = [
        'request_id' => $ticket->id,
        'components' => $components,
    ];

    $this->actingAs($agencyAdmin)
        ->post(route('agency-admin.tickets.respond'), $form, ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('success', true);

    $ticket->refresh();
    $savedResponse = $ticket->latestResponse()->with('components')->firstOrFail();

    expect($ticket->status)->toBe('awaiting_confirmation')
        ->and($savedResponse->status)->toBe('forwarded')
        ->and($savedResponse->components)->toHaveCount(7)
        ->and($savedResponse->components->first()->content)->toBe(rtrim($longMessage));

    foreach ($savedResponse->components->whereIn('type', ['image', 'file']) as $component) {
        expect(Storage::disk('private')->exists($component->content))->toBeTrue();
    }
});

it('resolves a long multi-attachment response atomically and idempotently', function () {
    $citizen = createCitizen();
    $longMessage = str_repeat('This detailed answer confirms the requested service information. ', 78);
    [$ticket, $response] = createForwardedTicket($citizen, $longMessage);

    $auditor = Mockery::mock(AuditLogService::class);
    $auditor->shouldReceive('record')
        ->once()
        ->andReturn(new UserLog);
    app()->instance(AuditLogService::class, $auditor);

    $responseResult = $this->actingAs($citizen)
        ->postJson(route('user.inquiries.confirm', $ticket->id))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('status', 'answered');

    expect($responseResult->json('updated_at'))->toBeString()->not->toBeEmpty();

    expect($ticket->fresh()->status)->toBe('answered')
        ->and($response->fresh()->status)->toBe('accepted')
        ->and($response->fresh()->components()->count())->toBe(7);

    $this->actingAs($citizen)
        ->postJson(route('user.inquiries.confirm', $ticket->id))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('status', 'answered');
});

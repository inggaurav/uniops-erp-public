<?php

namespace Modules\UniOpsCommunicationNotification\Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\UniOpsCommunicationNotification\Contracts\CommunicationDispatcherInterface;
use Modules\UniOpsCommunicationNotification\Contracts\PushProviderInterface;
use Modules\UniOpsCommunicationNotification\Contracts\SmsProviderInterface;
use Modules\UniOpsCommunicationNotification\Enums\DeliveryStatus;
use Modules\UniOpsCommunicationNotification\Enums\DispatchStatus;
use Modules\UniOpsCommunicationNotification\Exceptions\CommunicationSecurityException;
use Modules\UniOpsCommunicationNotification\Exceptions\MergeFieldValidationException;
use Modules\UniOpsCommunicationNotification\Jobs\SendChannelDeliveryJob;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\Models\CommDispatch;
use Modules\UniOpsCommunicationNotification\Models\CommInAppNotification;
use Modules\UniOpsCommunicationNotification\Models\CommPreferenceAudit;
use Modules\UniOpsCommunicationNotification\Models\CommTemplate;
use Modules\UniOpsCommunicationNotification\Services\Channels\PushChannel;
use Modules\UniOpsCommunicationNotification\Services\CommunicationPermissionContributor;
use Modules\UniOpsCommunicationNotification\Services\CommunicationService;
use Modules\UniOpsCommunicationNotification\Services\PlaceholderResolver;
use Modules\UniOpsCommunicationNotification\Services\PreferenceManager;
use Modules\UniOpsCommunicationNotification\Services\Providers\FakePushProvider;
use Modules\UniOpsCommunicationNotification\Services\Providers\FakeSmsProvider;
use Modules\UniOpsCommunicationNotification\Services\Providers\NullPushProvider;
use Modules\UniOpsCommunicationNotification\Services\Providers\NullSmsProvider;
use Modules\UniOpsCommunicationNotification\Services\TemplateRegistry;
use Modules\UniOpsCommunicationNotification\Services\WebhookProcessor;
use Modules\UniOpsCommunicationNotification\ValueObjects\Recipient;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;
use Tests\TestCase;

class CommunicationNotificationEngineTest extends TestCase
{
    use RefreshDatabase;

    protected TemplateRegistry $templateRegistry;

    protected CommunicationService $commService;

    protected PreferenceManager $preferenceManager;

    protected FakeSmsProvider $fakeSms;

    protected FakePushProvider $fakePush;

    protected WebhookProcessor $webhookProcessor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->templateRegistry = app(TemplateRegistry::class);
        $this->commService = app(CommunicationDispatcherInterface::class);
        $this->preferenceManager = app(PreferenceManager::class);
        $this->webhookProcessor = app(WebhookProcessor::class);

        $this->fakeSms = new FakeSmsProvider;
        $this->fakePush = new FakePushProvider;

        $this->app->instance(SmsProviderInterface::class, $this->fakeSms);
        $this->app->instance(PushProviderInterface::class, $this->fakePush);
    }

    public function test_module_registers_template_successfully_and_is_idempotent(): void
    {
        $templateConfig = [
            'fees.payment_due' => [
                'name' => 'Fee Payment Due Notification',
                'description' => 'Dispatched when term fee is due',
                'is_critical' => false,
                'merge_field_schema' => [
                    'student_name' => 'string',
                    'amount_due' => 'decimal',
                    'due_date' => 'date',
                ],
                'channels' => [
                    'email' => [
                        'version' => 1,
                        'subject' => 'Fee Payment Due for {{student_name}}',
                        'body' => '<p>Dear {{student_name}}, your fee of ${{amount_due}} is due on {{due_date}}.</p>',
                    ],
                    'sms' => [
                        'version' => 1,
                        'body' => 'UniOps: Dear {{student_name}}, fee ${{amount_due}} is due on {{due_date}}.',
                    ],
                    'in_app' => [
                        'version' => 1,
                        'subject' => 'Fee Due Reminder',
                        'body' => 'Fee ${{amount_due}} due on {{due_date}}.',
                        'action_url' => '/student/fees/pay',
                    ],
                ],
            ],
        ];

        // First registration
        $this->templateRegistry->register('uniops-fees', $templateConfig);
        $template = CommTemplate::where('key', 'fees.payment_due')->first();

        $this->assertNotNull($template);
        $this->assertEquals('uniops-fees', $template->owning_module);
        $this->assertCount(3, $template->versions);

        // Same module registering again is idempotent
        $this->templateRegistry->register('uniops-fees', $templateConfig);
        $this->assertCount(1, CommTemplate::where('key', 'fees.payment_due')->get());
    }

    public function test_another_module_cannot_hijack_existing_template_key(): void
    {
        $this->templateRegistry->register('uniops-fees', [
            'fees.payment_due' => [
                'name' => 'Fees Original',
                'channels' => [
                    'email' => ['body' => 'Original body'],
                ],
            ],
        ]);

        $this->expectException(CommunicationSecurityException::class);
        $this->expectExceptionMessageMatches('/cannot hijack/');

        $this->templateRegistry->register('malicious-module', [
            'fees.payment_due' => [
                'name' => 'Fees Hijacked',
                'channels' => [
                    'email' => ['body' => 'Hijacked body'],
                ],
            ],
        ]);
    }

    public function test_template_versioning_preserves_historical_versions(): void
    {
        // Version 1
        $this->templateRegistry->register('uniops-admissions', [
            'admissions.offer' => [
                'name' => 'Offer of Admission',
                'channels' => [
                    'email' => [
                        'version' => 1,
                        'subject' => 'Offer v1 for {{applicant_name}}',
                        'body' => 'v1 body',
                    ],
                ],
            ],
        ]);

        $template = $this->templateRegistry->getTemplate('admissions.offer');
        $v1 = $template->getVersion(1, 'email');
        $this->assertEquals('Offer v1 for {{applicant_name}}', $v1->subject);

        // Register Version 2
        $this->templateRegistry->register('uniops-admissions', [
            'admissions.offer' => [
                'name' => 'Offer of Admission',
                'channels' => [
                    'email' => [
                        'version' => 2,
                        'subject' => 'Offer v2 for {{applicant_name}}',
                        'body' => 'v2 body',
                    ],
                ],
            ],
        ]);

        $template->refresh();
        $this->assertCount(2, $template->versions);
        $v2 = $template->getVersion(2, 'email');
        $this->assertEquals('Offer v2 for {{applicant_name}}', $v2->subject);

        // Historical v1 is still intact
        $v1Retrieved = $template->getVersion(1, 'email');
        $this->assertEquals('Offer v1 for {{applicant_name}}', $v1Retrieved->subject);
    }

    public function test_missing_required_merge_field_is_rejected(): void
    {
        $this->templateRegistry->register('uniops-exams', [
            'exam.schedule' => [
                'name' => 'Exam Schedule',
                'merge_field_schema' => [
                    'student_name' => 'string',
                    'exam_date' => 'date',
                ],
                'channels' => [
                    'email' => ['body' => 'Exam date {{exam_date}}'],
                ],
            ],
        ]);

        $recipient = new Recipient(email: 'student@example.com');

        $this->expectException(MergeFieldValidationException::class);
        $this->expectExceptionMessageMatches('/Missing required merge fields: exam_date/');

        $this->commService->send(
            templateKey: 'exam.schedule',
            recipient: $recipient,
            mergeData: ['student_name' => 'Alice'], // missing exam_date
            queue: false
        );
    }

    public function test_unsafe_merge_expressions_cannot_execute_code(): void
    {
        $resolver = new PlaceholderResolver;

        // Testing arbitrary code / function payloads
        $resolved = $resolver->resolve('Hello {{php_uname()}} and {{user_name}}', [
            'user_name' => 'John Doe',
        ]);

        $this->assertEquals('Hello {{php_uname()}} and John Doe', $resolved);
    }

    public function test_multi_channel_dispatch_and_queueing(): void
    {
        Queue::fake();

        $this->templateRegistry->register('uniops-hostel', [
            'hostel.leave_approved' => [
                'name' => 'Hostel Leave Approved',
                'merge_field_schema' => ['student_name' => 'string'],
                'channels' => [
                    'email' => ['subject' => 'Leave Approved', 'body' => 'Hi {{student_name}}, leave approved.'],
                    'sms' => ['body' => 'Leave approved for {{student_name}}.'],
                    'in_app' => ['subject' => 'Leave Approved', 'body' => 'Hostel leave approved.'],
                ],
            ],
        ]);

        $recipient = new Recipient(
            recipientId: '101',
            recipientType: 'student',
            email: 'hostelstudent@example.com',
            phone: '+15550199',
            userId: 1
        );

        $result = $this->commService->send(
            templateKey: 'hostel.leave_approved',
            recipient: $recipient,
            mergeData: ['student_name' => 'Bob'],
            channels: ['email', 'sms', 'in_app'],
            queue: true
        );

        $this->assertEquals(DispatchStatus::QUEUED, $result->status);
        $this->assertCount(3, $result->deliveries);

        Queue::assertPushed(SendChannelDeliveryJob::class, 3);
    }

    public function test_email_channel_delivery(): void
    {
        Mail::fake();

        $this->templateRegistry->register('uniops-fees', [
            'fees.receipt' => [
                'name' => 'Fee Receipt',
                'merge_field_schema' => ['amount' => 'decimal'],
                'channels' => [
                    'email' => ['subject' => 'Payment Receipt', 'body' => 'Received ${{amount}}.'],
                ],
            ],
        ]);

        $recipient = new Recipient(email: 'payer@example.com');

        $result = $this->commService->send(
            templateKey: 'fees.receipt',
            recipient: $recipient,
            mergeData: ['amount' => '500.00'],
            channels: ['email'],
            queue: false
        );

        $delivery = CommDelivery::where('dispatch_id', $result->dispatchId)->first();
        $this->assertEquals(DeliveryStatus::SENT->value, $delivery->status);
        $this->assertEquals('Payment Receipt', $delivery->rendered_subject);
        $this->assertStringContainsString('$500.00', $delivery->rendered_body);
    }

    public function test_sms_channel_with_fake_provider(): void
    {
        $this->templateRegistry->register('uniops-alerts', [
            'alert.campus' => [
                'name' => 'Campus Alert',
                'channels' => [
                    'sms' => ['body' => 'Campus closed today.'],
                ],
            ],
        ]);

        $recipient = new Recipient(phone: '+15551234');

        $result = $this->commService->send(
            templateKey: 'alert.campus',
            recipient: $recipient,
            channels: ['sms'],
            queue: false
        );

        $this->assertCount(1, $this->fakeSms->sentMessages);
        $this->assertEquals('+15551234', $this->fakeSms->sentMessages[0]['to']);
        $this->assertEquals('Campus closed today.', $this->fakeSms->sentMessages[0]['message']);
    }

    public function test_missing_or_unconfigured_sms_provider_reports_failure(): void
    {
        $this->app->instance(SmsProviderInterface::class, new NullSmsProvider);

        $this->templateRegistry->register('uniops-alerts', [
            'alert.test_null_sms' => [
                'name' => 'Test Null SMS',
                'channels' => [
                    'sms' => ['body' => 'SMS Body'],
                ],
            ],
        ]);

        $recipient = new Recipient(phone: '+15559999');

        $result = $this->commService->send(
            templateKey: 'alert.test_null_sms',
            recipient: $recipient,
            channels: ['sms'],
            queue: false
        );

        $delivery = CommDelivery::where('dispatch_id', $result->dispatchId)->first();
        $this->assertEquals(DeliveryStatus::FAILED->value, $delivery->status);
        $this->assertEquals('unconfigured_provider', $delivery->error_category);
    }

    public function test_push_notification_channel_delivery_and_unconfigured_fallback(): void
    {
        $this->templateRegistry->register('uniops-notices', [
            'notice.push' => [
                'name' => 'Push Notice',
                'channels' => [
                    'push' => ['subject' => 'New Grade', 'body' => 'Your CS101 grade is posted.'],
                ],
            ],
        ]);

        $recipient = new Recipient(pushToken: 'fcm_valid_device_token_xyz');

        $result = $this->commService->send(
            templateKey: 'notice.push',
            recipient: $recipient,
            channels: ['push'],
            queue: false
        );

        $this->assertCount(1, $this->fakePush->sentPushes);
        $this->assertEquals('fcm_valid_device_token_xyz', $this->fakePush->sentPushes[0]['token']);

        // Test Unconfigured Push Provider
        $nullPushChannel = new PushChannel(new NullPushProvider);
        $dummyDelivery = new CommDelivery(['destination' => 'token_123']);
        $dummyRendered = new RenderedMessage(subject: 'Test', body: 'Test Body');

        $res = $nullPushChannel->send($dummyDelivery, $dummyRendered);
        $this->assertEquals(DeliveryStatus::FAILED, $res->status);
        $this->assertEquals('unconfigured_provider', $res->errorCategory);
    }

    public function test_in_app_notification_persistence_and_idor_protection(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->templateRegistry->register('uniops-notices', [
            'notice.student' => [
                'name' => 'Student Notice',
                'channels' => [
                    'in_app' => ['subject' => 'Class Room Shift', 'body' => 'Room 101 -> Room 204'],
                ],
            ],
        ]);

        $recipient = new Recipient(userId: $userA->id);

        $this->commService->send(
            templateKey: 'notice.student',
            recipient: $recipient,
            channels: ['in_app'],
            queue: false
        );

        $notification = CommInAppNotification::where('user_id', $userA->id)->first();
        $this->assertNotNull($notification);
        $this->assertEquals('Class Room Shift', $notification->title);
        $this->assertNull($notification->read_at);

        // User A marks own notification as read
        $this->actingAs($userA, 'sanctum');
        $responseA = $this->postJson("/api/v1/communications/notifications/{$notification->uuid}/read");
        $responseA->assertStatus(200);
        $this->assertNotNull($notification->fresh()->read_at);

        // User B attempts IDOR attack on User A's notification
        $this->actingAs($userB, 'sanctum');
        $responseB = $this->postJson("/api/v1/communications/notifications/{$notification->uuid}/read");
        $responseB->assertStatus(403);
    }

    public function test_in_app_mark_all_as_read(): void
    {
        $user = User::factory()->create();

        CommInAppNotification::create([
            'user_id' => $user->id,
            'title' => 'Notice 1',
            'body' => 'Body 1',
        ]);
        CommInAppNotification::create([
            'user_id' => $user->id,
            'title' => 'Notice 2',
            'body' => 'Body 2',
        ]);

        $this->actingAs($user, 'sanctum');
        $response = $this->postJson('/api/v1/communications/notifications/read-all');
        $response->assertStatus(200);

        $this->assertEquals(0, CommInAppNotification::where('user_id', $user->id)->whereNull('read_at')->count());
    }

    public function test_recipient_preference_opt_out_suppresses_optional_channel(): void
    {
        $this->templateRegistry->register('uniops-events', [
            'event.webinar' => [
                'name' => 'Campus Webinar',
                'is_critical' => false,
                'metadata' => ['category' => 'marketing'],
                'channels' => [
                    'email' => ['body' => 'Join our webinar!'],
                    'sms' => ['body' => 'Webinar SMS alert'],
                ],
            ],
        ]);

        // Student opts out of SMS for marketing
        $this->preferenceManager->setPreference(
            recipientType: 'student',
            recipientId: 'stu_99',
            channel: 'sms',
            enabled: false,
            category: 'marketing'
        );

        $recipient = new Recipient(
            recipientId: 'stu_99',
            recipientType: 'student',
            email: 'optout@example.com',
            phone: '+15558888'
        );

        $result = $this->commService->send(
            templateKey: 'event.webinar',
            recipient: $recipient,
            channels: ['email', 'sms'],
            queue: false
        );

        $deliveries = CommDelivery::where('dispatch_id', $result->dispatchId)->get()->keyBy('channel');

        $this->assertEquals(DeliveryStatus::SENT->value, $deliveries['email']->status);
        $this->assertEquals(DeliveryStatus::SUPPRESSED->value, $deliveries['sms']->status);
        $this->assertEquals('opt_out', $deliveries['sms']->error_category);
    }

    public function test_critical_mandatory_notification_overrides_opt_out_and_logs_audit(): void
    {
        $this->templateRegistry->register('uniops-disciplinary', [
            'disciplinary.hearing_notice' => [
                'name' => 'Disciplinary Hearing Notice',
                'is_critical' => true,
                'metadata' => ['category' => 'disciplinary'],
                'channels' => [
                    'sms' => ['body' => 'Urgent: Disciplinary hearing scheduled.'],
                ],
            ],
        ]);

        // Recipient opted out of SMS
        $this->preferenceManager->setPreference(
            recipientType: 'student',
            recipientId: 'stu_disc',
            channel: 'sms',
            enabled: false,
            category: 'disciplinary'
        );

        $recipient = new Recipient(
            recipientId: 'stu_disc',
            recipientType: 'student',
            phone: '+15557777'
        );

        $result = $this->commService->send(
            templateKey: 'disciplinary.hearing_notice',
            recipient: $recipient,
            channels: ['sms'],
            queue: false
        );

        $delivery = CommDelivery::where('dispatch_id', $result->dispatchId)->first();
        $this->assertEquals(DeliveryStatus::SENT->value, $delivery->status);
        $this->assertTrue((bool) ($delivery->metadata['mandatory_override'] ?? false));
    }

    public function test_preference_mutations_create_audit_records(): void
    {
        $this->preferenceManager->setPreference(
            recipientType: 'user',
            recipientId: '42',
            channel: 'email',
            enabled: false,
            category: 'general',
            orgId: 10,
            userId: 42,
            ip: '192.168.1.5'
        );

        $audit = CommPreferenceAudit::where('recipient_id', '42')->first();
        $this->assertNotNull($audit);
        $this->assertEquals('email', $audit->channel);
        $this->assertTrue($audit->old_value);
        $this->assertFalse($audit->new_value);
        $this->assertEquals('192.168.1.5', $audit->ip_address);
    }

    public function test_idempotency_key_prevents_duplicate_deliveries(): void
    {
        $this->templateRegistry->register('uniops-fees', [
            'fees.due_reminder' => [
                'name' => 'Fee Reminder',
                'channels' => [
                    'email' => ['body' => 'Reminder body'],
                ],
            ],
        ]);

        $recipient = new Recipient(email: 'idempotent@example.com');
        $idempotencyKey = 'fee-remind-invoice-1001-20260903';

        $firstResult = $this->commService->send(
            templateKey: 'fees.due_reminder',
            recipient: $recipient,
            idempotencyKey: $idempotencyKey,
            organizationId: 1,
            queue: false
        );

        $this->assertFalse($firstResult->isDuplicate);

        // Repeated request with same idempotency key
        $secondResult = $this->commService->send(
            templateKey: 'fees.due_reminder',
            recipient: $recipient,
            idempotencyKey: $idempotencyKey,
            organizationId: 1,
            queue: false
        );

        $this->assertTrue($secondResult->isDuplicate);
        $this->assertEquals($firstResult->dispatchId, $secondResult->dispatchId);
        $this->assertCount(1, CommDispatch::where('idempotency_key', $idempotencyKey)->get());
    }

    public function test_tenant_isolation_prevents_cross_organization_idempotency_collision(): void
    {
        $this->templateRegistry->register('uniops-fees', [
            'fees.due_reminder' => [
                'name' => 'Fee Reminder',
                'channels' => [
                    'email' => ['body' => 'Reminder body'],
                ],
            ],
        ]);

        $idempotencyKey = 'shared-event-key-1';

        // Organization 1 dispatch
        $resOrg1 = $this->commService->send(
            templateKey: 'fees.due_reminder',
            recipient: new Recipient(email: 'org1@example.com'),
            idempotencyKey: $idempotencyKey,
            organizationId: 1,
            queue: false
        );

        // Organization 2 dispatch using same idempotency key
        $resOrg2 = $this->commService->send(
            templateKey: 'fees.due_reminder',
            recipient: new Recipient(email: 'org2@example.com'),
            idempotencyKey: $idempotencyKey,
            organizationId: 2,
            queue: false
        );

        $this->assertFalse($resOrg1->isDuplicate);
        $this->assertFalse($resOrg2->isDuplicate);
        $this->assertNotEquals($resOrg1->dispatchId, $resOrg2->dispatchId);
    }

    public function test_provider_credentials_and_secrets_are_redacted_from_audit_logs(): void
    {
        $this->templateRegistry->register('uniops-auth', [
            'auth.password_reset' => [
                'name' => 'Password Reset',
                'channels' => [
                    'email' => ['body' => 'Reset link: {{reset_url}}'],
                ],
            ],
        ]);

        $result = $this->commService->send(
            templateKey: 'auth.password_reset',
            recipient: new Recipient(email: 'user@example.com'),
            mergeData: [
                'reset_url' => 'https://example.com/reset',
                'api_token' => 'super-secret-token-123',
                'password' => 'secret-password-xyz',
            ],
            queue: false
        );

        $dispatch = CommDispatch::find($result->dispatchId);
        $this->assertEquals('[REDACTED]', $dispatch->merge_data['api_token']);
        $this->assertEquals('[REDACTED]', $dispatch->merge_data['password']);
        $this->assertEquals('https://example.com/reset', $dispatch->merge_data['reset_url']);
    }

    public function test_signed_provider_webhook_updates_status_idempotently(): void
    {
        $this->templateRegistry->register('uniops-sms', [
            'sms.verify' => [
                'name' => 'Verification Code',
                'channels' => [
                    'sms' => ['body' => 'Your OTP is 123456'],
                ],
            ],
        ]);

        $result = $this->commService->send(
            templateKey: 'sms.verify',
            recipient: new Recipient(phone: '+15554321'),
            channels: ['sms'],
            queue: false
        );

        $delivery = CommDelivery::where('dispatch_id', $result->dispatchId)->first();
        $messageId = $this->fakeSms->sentMessages[0]['message_id'];

        $signingSecret = 'test_webhook_secret_key_123';
        $payload = [
            'provider_message_id' => $messageId,
            'status' => 'delivered',
            'code' => 200,
        ];
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "{$timestamp}.".json_encode($payload), $signingSecret);

        // First webhook delivery receipt
        $res1 = $this->webhookProcessor->processCallback(
            provider: 'fake_sms',
            payload: $payload,
            signature: $signature,
            timestamp: $timestamp,
            signingSecret: $signingSecret
        );

        $this->assertEquals('updated', $res1['status']);
        $this->assertEquals(DeliveryStatus::DELIVERED->value, $delivery->fresh()->status);

        // Replayed webhook is idempotent
        $res2 = $this->webhookProcessor->processCallback(
            provider: 'fake_sms',
            payload: $payload,
            signature: $signature,
            timestamp: $timestamp,
            signingSecret: $signingSecret
        );

        $this->assertEquals('idempotent', $res2['status']);
    }

    public function test_invalid_webhook_signature_is_rejected(): void
    {
        $this->expectException(CommunicationSecurityException::class);
        $this->expectExceptionMessageMatches('/Invalid webhook signature/');

        $this->webhookProcessor->processCallback(
            provider: 'twilio',
            payload: ['message_id' => 'xyz'],
            signature: 'tampered-signature',
            timestamp: (string) time(),
            signingSecret: 'correct-secret'
        );
    }

    public function test_webhook_replay_attack_with_expired_timestamp_is_rejected(): void
    {
        $signingSecret = 'test_webhook_secret_key_123';
        $payload = ['message_id' => 'msg_123', 'status' => 'delivered'];
        $oldTimestamp = (string) (time() - 900); // 15 minutes ago
        $signature = hash_hmac('sha256', "{$oldTimestamp}.".json_encode($payload), $signingSecret);

        $this->expectException(CommunicationSecurityException::class);
        $this->expectExceptionMessageMatches('/replay attack/');

        $this->webhookProcessor->processCallback(
            provider: 'fake_sms',
            payload: $payload,
            signature: $signature,
            timestamp: $oldTimestamp,
            signingSecret: $signingSecret
        );
    }

    public function test_scheduled_delayed_communication_records_scheduled_at(): void
    {
        Carbon::setTestNow('2026-09-03 10:00:00');

        $this->templateRegistry->register('uniops-reminders', [
            'reminder.exam_window' => [
                'name' => 'Exam Window Opening',
                'channels' => [
                    'email' => ['body' => 'Exam form window opens tomorrow.'],
                ],
            ],
        ]);

        $futureDate = Carbon::parse('2026-09-04 09:00:00');

        $result = $this->commService->send(
            templateKey: 'reminder.exam_window',
            recipient: new Recipient(email: 'student@example.com'),
            scheduledAt: $futureDate,
            queue: true
        );

        $dispatch = CommDispatch::find($result->dispatchId);
        $this->assertEquals('2026-09-04 09:00:00', $dispatch->scheduled_at->format('Y-m-d H:i:s'));

        Carbon::setTestNow();
    }

    public function test_bulk_send_many_recipients_chunks_and_tracks_results(): void
    {
        $this->templateRegistry->register('uniops-broadcast', [
            'broadcast.emergency' => [
                'name' => 'Emergency Alert',
                'channels' => [
                    'email' => ['body' => 'Emergency broadcast.'],
                ],
            ],
        ]);

        $recipients = [
            new Recipient(email: 'stu1@example.com'),
            new Recipient(email: 'stu2@example.com'),
            new Recipient(email: 'stu3@example.com'),
        ];

        $batchResult = $this->commService->sendMany(
            templateKey: 'broadcast.emergency',
            recipients: $recipients,
            batchKey: 'emergency-drill-20260903'
        );

        $this->assertEquals(3, $batchResult->totalCount);
        $this->assertEquals(3, $batchResult->successCount);
        $this->assertEquals(0, $batchResult->failedCount);
        $this->assertCount(3, $batchResult->results);
    }

    public function test_communication_rbac_permissions_are_registered_and_structured(): void
    {
        $contributor = new CommunicationPermissionContributor;
        $permissions = $contributor->uniOpsPermissions();

        $this->assertArrayHasKey('communications.view', $permissions);
        $this->assertArrayHasKey('communications.send', $permissions);
        $this->assertArrayHasKey('communications.templates.view', $permissions);
        $this->assertArrayHasKey('communications.deliveries.retry', $permissions);
        $this->assertArrayHasKey('communications.preferences.manage', $permissions);
    }
}

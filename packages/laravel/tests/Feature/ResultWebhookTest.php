<?php

namespace AlignEx\Laravel\Tests\Feature;

use AlignEx\Laravel\Events\AlignExResultReceived;
use AlignEx\Laravel\Jobs\ProcessResultEvent;
use AlignEx\Laravel\Models\ResultEvent;
use AlignEx\Laravel\Services\ResultEventInbox;
use AlignEx\Laravel\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use JsonException;
use RuntimeException;

class ResultWebhookTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('alignex.webhook_secret', 'webhook-test-secret');

        $assessmentMigration = require __DIR__.'/../../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php';
        $assessmentMigration->up();

        $eventsMigration = require __DIR__.'/../../database/migrations/2026_12_24_000002_create_alignex_result_events_table.php';
        $eventsMigration->up();
    }

    protected function tearDown(): void
    {
        $eventsMigration = require __DIR__.'/../../database/migrations/2026_12_24_000002_create_alignex_result_events_table.php';
        $eventsMigration->down();

        $assessmentMigration = require __DIR__.'/../../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php';
        $assessmentMigration->down();

        parent::tearDown();
    }

    public function test_valid_callback_is_persisted_queued_and_acknowledged(): void
    {
        Queue::fake();
        Http::fake([
            'alignex.example.test/api/integrations/v1/result-deliveries/*/acknowledge' => Http::response([
                'event_id' => 'alignex-result-attempt-1',
                'acknowledged' => true,
                'already_acknowledged' => false,
            ]),
        ]);

        $body = $this->eventBody();
        $response = $this->sendWebhook($body);

        $response->assertOk()
            ->assertJsonPath('event_id', 'alignex-result-attempt-1')
            ->assertJsonPath('acknowledged', true);
        $event = ResultEvent::query()->where('event_id', 'alignex-result-attempt-1')->firstOrFail();
        $this->assertSame($body, $event->raw_payload);
        $this->assertNotNull($event->acknowledged_at);
        Queue::assertPushed(ProcessResultEvent::class, 1);
        Http::assertSent(fn (Request $request): bool =>
            $request->method() === 'POST'
            && $request->url() === 'https://alignex.example.test/api/integrations/v1/result-deliveries/alignex-result-attempt-1/acknowledge'
            && $request->hasHeader('Authorization', 'Bearer client-id.client-secret')
        );
    }

    public function test_duplicate_callback_is_stored_and_processed_once_but_acknowledged_again(): void
    {
        Queue::fake();
        Http::fake([
            'alignex.example.test/api/integrations/v1/result-deliveries/*/acknowledge' => Http::response([
                'event_id' => 'alignex-result-attempt-1',
                'acknowledged' => true,
                'already_acknowledged' => true,
            ]),
        ]);
        $body = $this->eventBody();

        $this->sendWebhook($body)->assertOk();
        $this->sendWebhook($body)->assertOk();

        $this->assertSame(1, ResultEvent::query()->where('event_id', 'alignex-result-attempt-1')->count());
        Queue::assertPushed(ProcessResultEvent::class, 1);
        Http::assertSentCount(2);
    }

    public function test_invalid_signature_is_rejected_without_persisting_or_acknowledging(): void
    {
        Http::fake();
        $body = $this->eventBody();
        $response = $this->sendWebhook($body, 't='.now()->timestamp.',v1='.str_repeat('0', 64));

        $response->assertUnauthorized();
        $this->assertDatabaseCount('alignex_result_events', 0);
        Http::assertNothingSent();
    }

    public function test_expired_signature_is_rejected(): void
    {
        Http::fake();
        $body = $this->eventBody();
        $response = $this->sendWebhook($body, $this->signature($body, now()->subSeconds(301)->timestamp));

        $response->assertUnauthorized();
        $this->assertDatabaseCount('alignex_result_events', 0);
    }

    public function test_event_id_header_must_match_signed_body(): void
    {
        Http::fake();
        $body = $this->eventBody();
        $response = $this->sendWebhook($body, null, 'another-event-id');

        $response->assertBadRequest();
        $this->assertDatabaseCount('alignex_result_events', 0);
    }

    public function test_same_event_id_cannot_be_replayed_with_different_content(): void
    {
        Queue::fake();
        Http::fake([
            'alignex.example.test/api/integrations/v1/result-deliveries/*/acknowledge' => Http::response([
                'event_id' => 'alignex-result-attempt-1',
                'acknowledged' => true,
                'already_acknowledged' => false,
            ]),
        ]);
        $body = $this->eventBody();
        $this->sendWebhook($body)->assertOk();

        $changedBody = str_replace('"score":"8.00"', '"score":"9.00"', $body);
        $this->sendWebhook($changedBody)->assertStatus(409);
        $this->assertDatabaseCount('alignex_result_events', 1);
        Http::assertSentCount(1);
    }

    public function test_oversized_callback_is_rejected_before_persistence(): void
    {
        $this->app['config']->set('alignex.webhook_max_bytes', 100);
        Http::fake();
        $body = $this->eventBody();

        $this->sendWebhook($body)->assertStatus(413);
        $this->assertDatabaseCount('alignex_result_events', 0);
        Http::assertNothingSent();
    }

    public function test_acknowledgment_failure_leaves_durable_inbox_for_alignex_retry(): void
    {
        Queue::fake();
        Http::fake([
            'alignex.example.test/api/integrations/v1/result-deliveries/*/acknowledge' => Http::response([
                'message' => 'Temporary AlignEx outage.',
            ], 503),
        ]);

        $this->sendWebhook($this->eventBody())->assertStatus(500);

        $this->assertDatabaseHas('alignex_result_events', [
            'event_id' => 'alignex-result-attempt-1',
            'acknowledged_at' => null,
        ]);
    }

    public function test_result_event_is_dispatched_idempotently_from_inbox(): void
    {
        Event::fake([AlignExResultReceived::class]);
        $body = $this->eventBody();
        $receipt = app(ResultEventInbox::class)->receive(
            $body,
            $this->signature($body, now()->timestamp),
            'alignex-result-attempt-1',
        );
        $job = new ProcessResultEvent($receipt['record_id']);

        $job->handle();
        $job->handle();

        Event::assertDispatched(AlignExResultReceived::class, 1);
        $event = ResultEvent::query()->where('event_id', 'alignex-result-attempt-1')->firstOrFail();
        $this->assertNotNull($event->dispatched_at);
    }

    public function test_failed_result_handler_keeps_event_pending_and_records_retry_error(): void
    {
        Event::listen(AlignExResultReceived::class, function (): void {
            throw new RuntimeException('Client result handler unavailable.');
        });
        $body = $this->eventBody();
        $receipt = app(ResultEventInbox::class)->receive(
            $body,
            $this->signature($body, now()->timestamp),
            'alignex-result-attempt-1',
        );

        try {
            (new ProcessResultEvent($receipt['record_id']))->handle();
            $this->fail('Expected the host result handler failure to be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Client result handler unavailable.', $exception->getMessage());
        }

        $event = ResultEvent::query()->where('event_id', 'alignex-result-attempt-1')->firstOrFail();
        $this->assertNull($event->dispatched_at);
        $this->assertNull($event->processing_at);
        $this->assertSame('Client result handler unavailable.', $event->last_processing_error);
        $this->assertTrue($event->available_at->isFuture());
    }

    public function test_retry_command_queues_pending_events_and_force_bypasses_backoff(): void
    {
        Queue::fake();
        $body = $this->eventBody();
        $receipt = app(ResultEventInbox::class)->receive(
            $body,
            $this->signature($body, now()->timestamp),
            'alignex-result-attempt-1',
        );
        app(ResultEventInbox::class)->queueProcessing($receipt['record_id']);

        $this->artisan('alignex:results:retry-pending')
            ->expectsOutput('Queued 0 pending AlignEx result event(s).')
            ->assertExitCode(0);

        $event = ResultEvent::query()->findOrFail($receipt['record_id']);
        $event->forceFill([
            'dispatch_queued_at' => null,
            'available_at' => now()->addHour(),
        ])->save();

        $this->artisan('alignex:results:retry-pending', ['--force' => true])
            ->expectsOutput('Queued 1 pending AlignEx result event(s).')
            ->assertExitCode(0);
        Queue::assertPushed(ProcessResultEvent::class, 2);
    }

    /**
     * @throws JsonException
     */
    private function eventBody(): string
    {
        return json_encode([
            'event_id' => 'alignex-result-attempt-1',
            'event_type' => 'exam.attempt.completed',
            'contract_version' => 'alignex.result.v1',
            'integration_id' => 'client-123',
            'package' => [
                'package_id' => 'package-1',
                'revision' => 1,
                'package_hash' => str_repeat('a', 64),
                'external_exam_id' => 'exam-1',
            ],
            'candidate' => ['external_id' => 'candidate-1'],
            'delivery' => [
                'attempt_id' => 'attempt-1',
                'exam_id' => 'exam-1',
                'status' => 'submitted',
                'submitted_at' => '2030-01-01T10:00:00+00:00',
            ],
            'result' => [
                'status' => 'pass',
                'score' => '8.00',
                'total_marks' => '10.00',
                'percentage' => '80.00',
                'grade' => 'A',
                'result_hash' => str_repeat('b', 64),
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function sendWebhook(
        string $body,
        ?string $signature = null,
        ?string $headerEventId = null,
    ): \Illuminate\Testing\TestResponse {
        $timestamp = now()->timestamp;

        return $this->call(
            'POST',
            '/api/alignex/webhooks/results',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_ALIGNEX_EVENT_ID' => $headerEventId ?? 'alignex-result-attempt-1',
                'HTTP_X_ALIGNEX_SIGNATURE' => $signature ?? $this->signature($body, $timestamp),
            ],
            $body,
        );
    }

    private function signature(string $body, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'webhook-test-secret',
        );
    }
}

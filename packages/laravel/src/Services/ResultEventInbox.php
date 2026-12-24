<?php

namespace AlignEx\Laravel\Services;

use AlignEx\Laravel\Jobs\ProcessResultEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;

class ResultEventInbox
{
    public function __construct(
        private readonly string $webhookSecret,
        private readonly string $tenantKey,
        private readonly int $timestampToleranceSeconds,
        private readonly int $processingLeaseSeconds,
        private readonly int $maxWebhookBytes,
    ) {
        if (trim($webhookSecret) === '') {
            throw new RuntimeException('ALIGNEX_WEBHOOK_SECRET is required to receive result callbacks.');
        }
        if (trim($tenantKey) === '') {
            throw new RuntimeException('The AlignEx tenant key must not be empty.');
        }
        if ($timestampToleranceSeconds < 1 || $processingLeaseSeconds < 1 || $maxWebhookBytes < 1) {
            throw new RuntimeException('AlignEx webhook size, tolerance, and processing limits must be positive.');
        }
    }

    /**
     * @return array{record_id: int, event_id: string}
     *
     * @throws ValidationException
     */
    public function receive(string $rawBody, ?string $signatureHeader, ?string $eventIdHeader): array
    {
        if (strlen($rawBody) > $this->maxWebhookBytes) {
            abort(413, 'The AlignEx callback body exceeds the configured size limit.');
        }

        $timestamp = $this->verifySignature($rawBody, $signatureHeader);
        $payload = $this->decodeAndValidate($rawBody, $eventIdHeader);
        $eventId = $payload['event_id'];
        $payloadHash = hash('sha256', $rawBody);

        return DB::transaction(function () use ($eventId, $payload, $payloadHash, $rawBody, $timestamp): array {
            DB::table('alignex_result_events')->insertOrIgnore([
                'tenant_key' => $this->tenantKey,
                'event_id' => $eventId,
                'event_type' => $payload['event_type'],
                'payload_hash' => $payloadHash,
                'raw_payload' => $rawBody,
                'signature_timestamp' => $timestamp,
                'signature_verified' => true,
                'available_at' => now(),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $record = DB::table('alignex_result_events')
                ->where('tenant_key', $this->tenantKey)
                ->where('event_id', $eventId)
                ->first();

            if (! $record) {
                throw new RuntimeException('The AlignEx result event could not be stored in the durable inbox.');
            }
            if (! hash_equals($record->payload_hash, $payloadHash)) {
                abort(409, 'An AlignEx event ID was replayed with different result content.');
            }

            return [
                'record_id' => (int) $record->id,
                'event_id' => (string) $record->event_id,
            ];
        });
    }

    public function queueProcessing(int $recordId, bool $force = false): bool
    {
        $claimed = DB::transaction(function () use ($recordId, $force): bool {
            $record = DB::table('alignex_result_events')
                ->where('id', $recordId)
                ->where('tenant_key', $this->tenantKey)
                ->lockForUpdate()
                ->first();

            if (! $record || $record->dispatched_at !== null) {
                return false;
            }

            $leaseExpiry = now()->subSeconds($this->processingLeaseSeconds);
            if ($record->processing_at !== null
                && CarbonImmutable::parse($record->processing_at)->greaterThan($leaseExpiry)) {
                return false;
            }
            if ($record->dispatch_queued_at !== null
                && CarbonImmutable::parse($record->dispatch_queued_at)->greaterThan($leaseExpiry)) {
                return false;
            }
            if (! $force && CarbonImmutable::parse($record->available_at)->isFuture()) {
                return false;
            }

            DB::table('alignex_result_events')
                ->where('id', $record->id)
                ->update([
                    'available_at' => $force ? now() : $record->available_at,
                    'dispatch_queued_at' => now(),
                    'updated_at' => now(),
                ]);

            return true;
        });

        if (! $claimed) {
            return false;
        }

        try {
            $job = ProcessResultEvent::dispatch($recordId);
            $queue = config('alignex.result_queue');
            if (is_string($queue) && $queue !== '') {
                $job->onQueue($queue);
            }
        } catch (\Throwable $exception) {
            DB::table('alignex_result_events')
                ->where('id', $recordId)
                ->whereNull('dispatched_at')
                ->update([
                    'dispatch_queued_at' => null,
                    'updated_at' => now(),
                ]);

            throw $exception;
        }

        return true;
    }

    public function queuePending(int $limit, bool $force = false): int
    {
        $leaseExpiry = now()->subSeconds($this->processingLeaseSeconds);
        $records = DB::table('alignex_result_events')
            ->where('tenant_key', $this->tenantKey)
            ->whereNull('dispatched_at')
            ->where(function ($query) use ($leaseExpiry): void {
                $query->whereNull('processing_at')->orWhere('processing_at', '<=', $leaseExpiry);
            })
            ->where(function ($query) use ($leaseExpiry): void {
                $query->whereNull('dispatch_queued_at')->orWhere('dispatch_queued_at', '<=', $leaseExpiry);
            })
            ->when(! $force, fn ($query) => $query->where('available_at', '<=', now()))
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get(['id']);

        $queued = 0;
        foreach ($records as $record) {
            if ($this->queueProcessing((int) $record->id, $force)) {
                $queued++;
            }
        }

        return $queued;
    }

    public function markAcknowledged(int $recordId): void
    {
        DB::table('alignex_result_events')
            ->where('id', $recordId)
            ->where('tenant_key', $this->tenantKey)
            ->whereNull('acknowledged_at')
            ->update([
                'acknowledged_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function verifySignature(string $rawBody, ?string $signatureHeader): int
    {
        if (! $signatureHeader || preg_match('/\At=(\d+),v1=([a-f0-9]{64})\z/D', trim($signatureHeader), $matches) !== 1) {
            abort(401, 'Invalid AlignEx webhook signature.');
        }

        $timestamp = (int) $matches[1];
        if (abs(now()->timestamp - $timestamp) > $this->timestampToleranceSeconds) {
            abort(401, 'The AlignEx webhook signature timestamp has expired.');
        }

        $expected = hash_hmac('sha256', $matches[1].'.'.$rawBody, $this->webhookSecret);
        if (! hash_equals($expected, $matches[2])) {
            abort(401, 'Invalid AlignEx webhook signature.');
        }

        return $timestamp;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function decodeAndValidate(string $rawBody, ?string $eventIdHeader): array
    {
        try {
            $payload = json_decode($rawBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400, 'The AlignEx callback body is not valid JSON.');
        }

        if (! is_array($payload)) {
            abort(400, 'The AlignEx callback body must be a JSON object.');
        }

        $validated = Validator::make($payload, [
            'event_id' => ['required', 'string', 'max:100'],
            'event_type' => ['required', 'in:exam.attempt.completed,exam.attempt.disqualified'],
            'contract_version' => ['required', 'in:alignex.result.v1'],
            'integration_id' => ['required', 'string', 'max:100'],
            'package.package_id' => ['required', 'string', 'max:100'],
            'package.revision' => ['required', 'integer', 'min:1'],
            'package.package_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'package.external_exam_id' => ['required', 'string', 'max:100'],
            'candidate.external_id' => ['required', 'string', 'max:100'],
            'delivery.attempt_id' => ['required', 'string', 'max:100'],
            'delivery.exam_id' => ['required', 'string', 'max:100'],
            'delivery.status' => ['required', 'in:submitted,auto_submitted,disqualified'],
            'delivery.submitted_at' => ['nullable', 'date'],
            'result.status' => ['required', 'string', 'max:50'],
            'result.score' => ['nullable', 'numeric'],
            'result.total_marks' => ['nullable', 'numeric'],
            'result.percentage' => ['nullable', 'numeric'],
            'result.grade' => ['nullable', 'string', 'max:50'],
            'result.result_hash' => ['nullable', 'string', 'max:128'],
        ])->validate();

        if ($eventIdHeader === null || ! hash_equals($validated['event_id'], $eventIdHeader)) {
            abort(400, 'The AlignEx event ID header does not match the callback body.');
        }

        $isDisqualified = $validated['event_type'] === 'exam.attempt.disqualified';
        if ($isDisqualified !== ($validated['delivery']['status'] === 'disqualified')
            || $isDisqualified !== ($validated['result']['status'] === 'disqualified')) {
            abort(422, 'The AlignEx result event type and attempt status do not match.');
        }

        return $payload;
    }
}

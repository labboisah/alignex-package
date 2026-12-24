<?php

namespace AlignEx\Laravel\Jobs;

use AlignEx\Laravel\Events\AlignExResultReceived;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessResultEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(public readonly int $eventRecordId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 300, 900];
    }

    public function handle(): void
    {
        $event = DB::transaction(function (): ?object {
            $record = DB::table('alignex_result_events')
                ->where('id', $this->eventRecordId)
                ->lockForUpdate()
                ->first();

            if (! $record || $record->dispatched_at !== null) {
                return null;
            }

            $leaseExpiry = now()->subSeconds((int) config('alignex.result_processing_lease_seconds', 300));
            if ($record->processing_at !== null && CarbonImmutable::parse($record->processing_at)->greaterThan($leaseExpiry)) {
                return null;
            }
            if (CarbonImmutable::parse($record->available_at)->isFuture()) {
                return null;
            }

            DB::table('alignex_result_events')
                ->where('id', $record->id)
                ->update([
                    'processing_at' => now(),
                    'dispatch_queued_at' => null,
                    'processing_attempts' => (int) $record->processing_attempts + 1,
                    'updated_at' => now(),
                ]);

            return $record;
        });

        if (! $event) {
            return;
        }

        try {
            $payload = json_decode($event->raw_payload, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($payload)) {
                throw new \UnexpectedValueException('The stored result event is not a JSON object.');
            }

            event(new AlignExResultReceived($event->event_id, $payload));

            DB::table('alignex_result_events')
                ->where('id', $event->id)
                ->update([
                    'dispatched_at' => now(),
                    'processing_at' => null,
                    'last_processing_error' => null,
                    'updated_at' => now(),
                ]);
        } catch (Throwable $exception) {
            $attempt = (int) $event->processing_attempts + 1;
            $delay = [10, 30, 60, 300, 900][min($attempt - 1, 4)];

            DB::table('alignex_result_events')
                ->where('id', $event->id)
                ->update([
                    'processing_at' => null,
                    'dispatch_queued_at' => null,
                    'available_at' => now()->addSeconds($delay),
                    'last_processing_error' => mb_substr($exception->getMessage(), 0, 2000),
                    'updated_at' => now(),
                ]);

            Log::warning('AlignEx result event processing failed; the inbox record is retained for retry.', [
                'event_id' => $event->event_id,
                'attempt' => $attempt,
                'exception' => $exception::class,
            ]);

            throw $exception;
        }
    }
}

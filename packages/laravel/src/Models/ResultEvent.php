<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use JsonException;

class ResultEvent extends Model
{
    use HasTenantKey;

    protected $table = 'alignex_result_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'signature_verified' => 'boolean',
            'available_at' => 'immutable_datetime',
            'dispatch_queued_at' => 'immutable_datetime',
            'processing_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function decodedPayload(): array
    {
        $payload = json_decode($this->raw_payload, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($payload)) {
            throw new JsonException('The stored result event is not a JSON object.');
        }

        return $payload;
    }
}

<?php

namespace AlignEx\Laravel\Events;

class AlignExResultReceived
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $eventId,
        public readonly array $payload,
    ) {}
}

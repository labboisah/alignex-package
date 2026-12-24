<?php

namespace AlignEx\Laravel\Http\Controllers;

use AlignEx\Laravel\Services\AlignExClient;
use AlignEx\Laravel\Services\ResultEventInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UnexpectedValueException;

class ResultWebhookController
{
    public function __invoke(
        Request $request,
        ResultEventInbox $inbox,
        AlignExClient $client,
    ): JsonResponse {
        $receipt = $inbox->receive(
            $request->getContent(),
            $request->header('X-AlignEx-Signature'),
            $request->header('X-AlignEx-Event-Id'),
        );

        $inbox->queueProcessing($receipt['record_id']);
        $acknowledgement = $client->acknowledgeResultDelivery($receipt['event_id']);
        if (($acknowledgement['acknowledged'] ?? null) !== true
            || ! is_bool($acknowledgement['already_acknowledged'] ?? null)) {
            throw new UnexpectedValueException('AlignEx returned an invalid result acknowledgment response.');
        }
        $inbox->markAcknowledged($receipt['record_id']);

        return response()->json([
            'event_id' => $receipt['event_id'],
            'received' => true,
            'acknowledged' => $acknowledgement['acknowledged'],
            'already_acknowledged' => $acknowledgement['already_acknowledged'],
        ]);
    }
}

<?php

namespace Luinuxscl\LnxWebhooks\Http;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Luinuxscl\LnxWebhooks\Enums\ReceiptStatus;
use Luinuxscl\LnxWebhooks\Jobs\ProcessWebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookReceipt;
use Luinuxscl\LnxWebhooks\Models\WebhookSource;
use Luinuxscl\LnxWebhooks\Signing\InvalidWebhookSignature;
use Luinuxscl\LnxWebhooks\Signing\StandardWebhookSigner;

/**
 * Receive, verify, deduplicate, and queue one inbound Standard Webhooks request.
 */
class ReceiveWebhookController
{
    public function __invoke(Request $request, WebhookSource $source): Response
    {
        if (! $source->is_active) {
            return response('', 404);
        }

        $rawBody = $request->getContent();
        $messageId = $this->headerString($request, 'webhook-id');
        $timestamp = $this->headerString($request, 'webhook-timestamp');
        $signature = $this->headerString($request, 'webhook-signature');

        try {
            app(StandardWebhookSigner::class)->verify(
                $source->secret,
                $rawBody,
                $messageId,
                $timestamp,
                $signature,
            );
        } catch (InvalidWebhookSignature) {
            return response('', 401);
        }

        if ($messageId === null || $messageId === '') {
            return response('', 401);
        }

        $payload = json_decode($rawBody, true);

        if (
            json_last_error() !== JSON_ERROR_NONE
            || ! is_array($payload)
            || ! isset($payload['type'])
            || ! is_string($payload['type'])
            || $payload['type'] === ''
        ) {
            return response('', 400);
        }

        $type = $payload['type'];

        if (! in_array($type, $source->events ?? [], true)) {
            return response('', 422);
        }

        try {
            // The unique index on [source_id, message_id] is the only dedupe
            // check, so concurrent repeats cannot both pass. The savepoint
            // keeps a violation from aborting an enclosing PostgreSQL
            // transaction.
            $receipt = DB::transaction(fn (): WebhookReceipt => WebhookReceipt::query()->create([
                'source_id' => $source->id,
                'message_id' => $messageId,
                'type' => $type,
                'payload' => $payload,
                'status' => ReceiptStatus::Received,
                'attempts' => 0,
            ]));
        } catch (UniqueConstraintViolationException) {
            return response('', 200);
        }

        $source->forceFill(['last_received_at' => now()])->save();

        ProcessWebhookReceipt::dispatch($receipt->id);

        return response('', 200);
    }

    private function headerString(Request $request, string $name): ?string
    {
        $value = $request->header($name);

        return is_string($value) ? $value : null;
    }
}

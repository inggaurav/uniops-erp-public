<?php

namespace Modules\UniOpsCommunicationNotification\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsCommunicationNotification\Exceptions\CommunicationSecurityException;
use Modules\UniOpsCommunicationNotification\Services\WebhookProcessor;

class ProviderWebhookController extends Controller
{
    public function __construct(
        protected WebhookProcessor $processor
    ) {}

    public function handle(Request $request, string $provider): JsonResponse
    {
        $signature = $request->header('X-Webhook-Signature') ?? $request->header('X-Signature');
        $timestamp = $request->header('X-Webhook-Timestamp') ?? $request->header('X-Timestamp');
        $signingSecret = config("services.communication.{$provider}.signing_secret");

        try {
            $result = $this->processor->processCallback(
                provider: $provider,
                payload: $request->all(),
                signature: $signature,
                timestamp: $timestamp,
                signingSecret: $signingSecret
            );

            return response()->json($result);
        } catch (CommunicationSecurityException $e) {
            return response()->json(['error' => $e->getMessage()], 401);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Internal webhook error.'], 500);
        }
    }
}

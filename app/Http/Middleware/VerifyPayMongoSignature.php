<?php

namespace App\Http\Middleware;

use App\Actions\RecordSecurityAuditAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPayMongoSignature
{
    private const MAX_REPLAY_WINDOW_SECONDS = 300;

    public function __construct(
        private readonly RecordSecurityAuditAction $audit,
    ) {}

    /**
     * Verify Paymongo-Signature header using constant-time HMAC-SHA256 comparison
     * and a strict 5-minute replay window.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $webhookSecret = (string) config('services.paymongo.webhook_secret', '');
        $signatureHeader = (string) $request->header('Paymongo-Signature', '');

        if ($webhookSecret === '' || $signatureHeader === '') {
            $this->recordFailure($request, 'missing_signature');
            abort(401, 'Missing PayMongo webhook signature.');
        }

        $segments = [];

        foreach (explode(',', $signatureHeader) as $segment) {
            $pair = explode('=', trim($segment), 2);

            if (count($pair) === 2) {
                $segments[trim($pair[0])] = trim($pair[1]);
            }
        }

        $timestamp = $segments['t'] ?? '';
        $mode = (string) config('services.paymongo.mode', 'test');
        $requireLiveSignature = app()->isProduction() || $mode === 'live';
        $signatureKey = $requireLiveSignature ? 'li' : 'te';
        $providedSignature = $segments[$signatureKey] ?? '';

        if ($timestamp === '' || ! ctype_digit($timestamp) || $providedSignature === '') {
            $this->recordFailure($request, 'malformed_signature', [
                'expected_key' => $signatureKey,
            ]);
            abort(401, 'Malformed PayMongo webhook signature.');
        }

        $timestampInt = (int) $timestamp;

        if (abs(time() - $timestampInt) > self::MAX_REPLAY_WINDOW_SECONDS) {
            $this->recordFailure($request, 'stale_timestamp', [
                'timestamp' => $timestampInt,
            ]);
            abort(401, 'Expired PayMongo webhook timestamp.');
        }

        $signedPayload = "{$timestamp}.{$request->getContent()}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $webhookSecret);

        if (! hash_equals($expectedSignature, $providedSignature)) {
            $this->recordFailure($request, 'hmac_mismatch', [
                'expected_key' => $signatureKey,
            ]);
            abort(401, 'Invalid PayMongo webhook signature.');
        }

        return $next($request);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function recordFailure(Request $request, string $reason, array $context = []): void
    {
        $this->audit->handle(
            eventType: 'paymongo.signature_failed',
            context: [
                'reason' => $reason,
                'event_id' => $request->json('data.id'),
                ...$context,
            ],
            request: $request,
        );
    }
}

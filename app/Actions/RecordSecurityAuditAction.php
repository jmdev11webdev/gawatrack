<?php

namespace App\Actions;

use App\Models\SecurityAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class RecordSecurityAuditAction
{
    /**
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'secret',
        'password',
        'token',
        'signature',
        'card',
        'account_number',
        'mandate_secret',
        'webhook_secret',
        'authorization',
    ];

    /**
     * Record an append-only security audit event without storing secrets or credentials.
     *
     * @param  array<string, mixed>  $context
     */
    public function handle(
        string $eventType,
        ?int $organizationId = null,
        ?int $actorUserId = null,
        array $context = [],
        ?Request $request = null,
    ): SecurityAuditLog {
        $resolvedRequest = $request ?? (app()->runningInConsole() ? null : request());
        $resolvedActorId = $actorUserId ?? (Auth::hasUser() ? Auth::id() : null);

        return SecurityAuditLog::create([
            'organization_id' => $organizationId,
            'actor_user_id' => $resolvedActorId,
            'event_type' => $eventType,
            'ip_address' => $resolvedRequest?->ip(),
            'user_agent' => $resolvedRequest?->userAgent() !== null
                ? Str::limit((string) $resolvedRequest->userAgent(), 512, '')
                : null,
            'context_json' => $this->sanitizeContext($context),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            $lowerKey = Str::lower((string) $key);

            $shouldRedact = false;

            foreach (self::REDACTED_KEYS as $needle) {
                if (str_contains($lowerKey, $needle)) {
                    $shouldRedact = true;

                    break;
                }
            }

            if ($shouldRedact) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = is_array($value)
                ? $this->sanitizeContext($value)
                : $value;
        }

        return $sanitized;
    }
}

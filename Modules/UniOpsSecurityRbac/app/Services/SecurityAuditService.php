<?php

namespace Modules\UniOpsSecurityRbac\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Modules\UniOpsSecurityRbac\Models\RbacAuditEvent;

class SecurityAuditService
{
    /**
     * Sensitive keys that must be redacted from audit payloads.
     */
    protected array $redactedKeys = [
        'password',
        'password_confirmation',
        'token',
        'secret',
        'api_key',
        'private_key',
        'access_token',
        'refresh_token',
        'remember_token',
    ];

    /**
     * Log a security or authorization event.
     */
    public function log(
        string $action,
        ?User $actor = null,
        ?string $targetType = null,
        ?string $targetId = null,
        ?string $scopeType = null,
        ?int $scopeId = null,
        ?int $organizationId = null,
        ?int $workspaceId = null,
        ?array $before = null,
        ?array $after = null,
        array $metadata = []
    ): RbacAuditEvent {
        $actorId = $actor?->id ?? auth()->id();
        $ip = Request::ip() ?? '127.0.0.1';
        $userAgent = Request::userAgent() ?? 'CLI / Test';

        $cleanBefore = $before !== null ? $this->sanitize($before) : null;
        $cleanAfter = $after !== null ? $this->sanitize($after) : null;
        $cleanMetadata = $this->sanitize($metadata);

        $eventId = (string) Str::uuid();

        // 1. Persist to rbac_audit_events
        $event = RbacAuditEvent::create([
            'id' => $eventId,
            'actor_id' => $actorId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => (string) $targetId,
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'organization_id' => $organizationId,
            'workspace_id' => $workspaceId,
            'before' => $cleanBefore,
            'after' => $cleanAfter,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'metadata' => $cleanMetadata,
            'created_at' => now(),
        ]);

        // 2. Sync to base audit_logs if model is available
        try {
            if (class_exists(AuditLog::class)) {
                AuditLog::create([
                    'id' => $eventId,
                    'actor_id' => $actorId,
                    'organization_id' => $organizationId,
                    'workspace_id' => $workspaceId,
                    'action' => $action,
                    'entity_type' => $targetType ?? 'RBAC',
                    'entity_id' => (string) $targetId,
                    'request_id' => (string) Str::uuid(),
                    'ip' => $ip,
                    'user_agent' => $userAgent,
                    'metadata' => array_merge($cleanMetadata, [
                        'scope_type' => $scopeType,
                        'scope_id' => $scopeId,
                    ]),
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // Ignore during isolated unit environments
        }

        return $event;
    }

    /**
     * Recursively sanitize sensitive keys from arrays.
     */
    public function sanitize(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (in_array($lowerKey, $this->redactedKeys, true)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}

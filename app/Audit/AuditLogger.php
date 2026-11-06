<?php

declare(strict_types=1);

namespace App\Audit;

use Illuminate\Support\Facades\DB;

final class AuditLogger
{
    public function log(
        ?int $userId,
        string $action,
        string $entity,
        string|int|null $entityId = null,
        ?array $old = null,
        ?array $new = null,
    ): void {
        DB::table('audit_logs')->insert([
            'user_id' => $userId,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId === null ? null : (string) $entityId,
            'old_value' => $old === null ? null : json_encode($old),
            'new_value' => $new === null ? null : json_encode($new),
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
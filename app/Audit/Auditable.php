<?php

declare(strict_types=1);

namespace App\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Mencatat created/updated/deleted/restored ke audit_logs.
 * Kolom pada $auditMasked dicatat sebagai '***' (hanya diketahui bahwa kolom berubah).
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => $m->recordAudit('created', null, $m->getAttributes()));

        static::updated(function (Model $m) {
            $changes = $m->getChanges();
            $m->recordAudit('updated', array_intersect_key($m->getRawOriginal(), $changes), $changes);
        });

        static::deleted(fn (Model $m) => $m->recordAudit('deleted', $m->getAttributes(), null));

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restored(fn (Model $m) => $m->recordAudit('restored', null, $m->getAttributes()));
        }
    }

    public function auditEntity(): string
    {
        return Str::snake(class_basename($this));
    }

    public function recordAudit(string $event, ?array $old, ?array $new): void
    {
        $ignored = array_flip(['created_at', 'updated_at', 'deleted_at']);
        $old = $old === null ? null : $this->maskAudit(array_diff_key($old, $ignored));
        $new = $new === null ? null : $this->maskAudit(array_diff_key($new, $ignored));

        if ($event === 'updated' && $new === []) {
            return; // hanya timestamp yang berubah
        }

        app(AuditLogger::class)->log(
            Auth::id(),
            $this->auditEntity() . '.' . $event,
            $this->auditEntity(),
            $this->getKey(),
            $old,
            $new,
        );
    }

    private function maskAudit(array $data): array
    {
        $masked = property_exists($this, 'auditMasked') ? $this->auditMasked : [];

        foreach ($masked as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '***';
            }
        }

        return $data;
    }
}

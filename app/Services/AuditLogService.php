<?php

namespace App\Services;

use App\Models\TmsAuditLog;
use Illuminate\Support\Facades\Request;

class AuditLogService
{
    /**
     * Write an immutable audit record.
     *
     * @param  string      $entityType   'trip','booking','cluster','fare','driver'
     * @param  int         $entityId     PK of the entity being audited
     * @param  string      $action       e.g. 'booking_confirm', 'cluster_assign', 'fare_recalc'
     * @param  mixed       $old          Previous state (array|null)
     * @param  mixed       $new          New state (array|null)
     * @param  string|null $performedBy  User email, or 'system'
     */
    public function log(
        string  $entityType,
        int     $entityId,
        string  $action,
        mixed   $old          = null,
        mixed   $new          = null,
        ?string $performedBy  = null,
    ): TmsAuditLog {
        if (!config('tms.audit.enabled', true)) {
            return new TmsAuditLog();
        }

        return TmsAuditLog::create([
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'action'       => $action,
            'old_value'    => is_array($old) ? $old : null,
            'new_value'    => is_array($new) ? $new : null,
            'performed_by' => $performedBy ?? (auth()->user()?->email ?? 'system'),
            'ip_address'   => Request::ip(),
        ]);
    }
}

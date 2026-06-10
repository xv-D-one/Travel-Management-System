<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TmsAuditLog extends Model
{
    protected $table      = 'tms_audit_logs';
    public $timestamps    = false;
    public $updatedAt     = null;

    protected $fillable = [
        'entity_type', 'entity_id', 'action',
        'old_value', 'new_value', 'performed_by', 'ip_address',
    ];

    protected $casts = [
        'old_value'  => 'array',
        'new_value'  => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (TmsAuditLog $log) {
            $log->created_at = now();
        });
    }
}

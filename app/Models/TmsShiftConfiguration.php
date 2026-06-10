<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TmsShiftConfiguration extends Model
{
    protected $table = 'tms_shift_configurations';

    protected $fillable = [
        'shift_name', 'start_time', 'end_time', 'unit_break', 'staff_break',
        'units_hours', 'staffs_hours',
    ];

    protected $casts = [
        'units_hours'  => 'integer',
        'staffs_hours' => 'integer',
    ];
}

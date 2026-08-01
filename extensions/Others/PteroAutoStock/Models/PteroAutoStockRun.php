<?php

namespace Paymenter\Extensions\Others\PteroAutoStock\Models;

use Illuminate\Database\Eloquent\Model;

class PteroAutoStockRun extends Model
{
    protected $table = 'ptero_auto_stock_runs';

    protected $fillable = [
        'started_at',
        'finished_at',
        'status',
        'summary',
        'called_manually',
        'app_env',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'called_manually' => 'integer',
    ];
}

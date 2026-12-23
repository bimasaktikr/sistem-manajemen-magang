<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogbookActivity extends Model
{
    use HasFactory;

    protected $table = 'logbook_activities';

    protected $fillable = [
        'logbook_id',
        'activity',
        'result',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function logbook(): BelongsTo
    {
        return $this->belongsTo(Logbook::class);
    }
}

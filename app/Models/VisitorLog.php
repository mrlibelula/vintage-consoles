<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitorLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'is_admin',
        'session_id',
        'ip_address',
        'location',
        'path',
        'route_name',
        'console_short_name',
        'game_slug',
        'referer',
        'user_agent',
        'browser',
        'device_type',
        'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'is_admin' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

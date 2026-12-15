<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Alert extends Model
{
    protected $fillable = [
        'user_id',
        'symbol',
        'target_price',
        'direction',
        'status',
        'triggered_at',
    ];

    protected $casts = [
        'target_price' => 'decimal:6',
        'triggered_at' => 'datetime',
    ];
}

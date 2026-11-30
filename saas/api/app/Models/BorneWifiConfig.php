<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BorneWifiConfig extends Model
{
    protected $fillable = ['reseaux'];

    protected $casts = [
        'reseaux' => 'encrypted:array',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteClone extends Model
{
    protected $fillable = ['master_domain', 'child_domain', 'last_synced_at'];

    protected $casts = [
        'last_synced_at' => 'datetime',
    ];
}

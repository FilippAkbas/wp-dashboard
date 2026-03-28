<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteOverride extends Model
{
    protected $fillable = ['child_domain', 'option_name', 'option_value'];
}

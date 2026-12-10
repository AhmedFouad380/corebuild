<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectTemplate extends Model
{
    protected $fillable = [
        'name',
        'description',
        'service_scope',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'service_scope' => \App\Enums\ServiceScope::class,
    ];

    public function phases()
    {
        return $this->hasMany(PhaseTemplate::class)->orderBy('order_index');
    }
}

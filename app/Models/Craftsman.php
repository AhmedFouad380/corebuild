<?php

namespace App\Models;

use App\Enums\CraftsmanRateType;
use App\Enums\CraftsmanTrade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A craftsman or subcontractor (plumber, painter...). Most never log in, so this is a
 * separate record; user_id links the ones that do have an account.
 */
class Craftsman extends Model
{
    use SoftDeletes;

    protected $table = 'craftsmen';

    protected $fillable = [
        'name',
        'phone',
        'national_id',
        'trade',
        'user_id',
        'rate_type',
        'default_rate',
        'rating',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'trade' => CraftsmanTrade::class,
        'rate_type' => CraftsmanRateType::class,
        'default_rate' => 'decimal:2',
        'rating' => 'integer',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CraftsmanPayment::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CraftsmanAssignment::class)->orderByDesc('start_date');
    }
}

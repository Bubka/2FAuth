<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $code_hash
 * @property Carbon|null $used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class WebauthnRecoveryCode extends Model
{
    /**
     * @use HasFactory<\Database\Factories\WebauthnRecoveryCodeFactory>
     */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'code_hash', 'used_at'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string,string>
     */
    protected $casts = [
        'used_at' => 'datetime',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['code_hash'];

    /**
     * Scope a query to the codes that can still be used.
     *
     * @param  Builder<WebauthnRecoveryCode>  $query
     * @return Builder<WebauthnRecoveryCode>
     */
    public function scopeUnused($query)
    {
        return $query->whereNull('used_at');
    }

    /**
     * Get the owner of the code.
     *
     * @return BelongsTo<User, $this>
     */
    public function user() : BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

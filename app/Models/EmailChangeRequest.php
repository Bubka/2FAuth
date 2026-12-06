<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * App\Models\EmailChangeRequest
 *
* @property string $email
* @property string $token
* @property Carbon $created_at
* @property int $user_id
 *
 */
#[Fillable(['email', 'token'])]
#[Hidden(['token'])]
class EmailChangeRequest extends Model
{
    public const UPDATED_AT = null;

    public const EXPIRE_MINUTES = 60;
    
    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'user_id';
    
    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'created_at' => 'datetime'
    ];

    /**
     * Tell whether the token matches this request and is still usable
     */
    public function accepts(string $token) : bool
    {
        return $this->created_at->addMinutes(self::EXPIRE_MINUTES)->isFuture()
            && hash_equals($this->token, hash('sha256', $token));
    }
}

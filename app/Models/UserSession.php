<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only projection of the Laravel session store used for presence.
 */
class UserSession extends Model
{
    protected $table = 'sessions';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_activity' => 'integer'];
    }
}

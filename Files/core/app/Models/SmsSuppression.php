<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsSuppression extends Model
{
    protected $fillable = ['user_id', 'recipient_hash', 'reason', 'suppressed_at'];

    protected function casts(): array
    {
        return ['suppressed_at' => 'datetime'];
    }
}

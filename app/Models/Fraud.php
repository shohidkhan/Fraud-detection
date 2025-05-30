<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fraud extends Model
{
    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
    ];


    public function user()
    {
        return $this->belongsTo(User::class);
    }

}

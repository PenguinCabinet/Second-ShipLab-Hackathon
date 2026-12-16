<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Card extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['job' => 'array', 'answers' => 'array', 'fields' => 'array', 'approved_at' => 'datetime'];
}

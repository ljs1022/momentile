<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['path', 'position'])]
class PostPhoto extends Model
{
    public $timestamps = false;
}

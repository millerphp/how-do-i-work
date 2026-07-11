<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    /** @var list<string> */
    protected $fillable = ['name', 'email'];
}

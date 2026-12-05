<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    public const STATUSES = ['todo', 'doing', 'done'];

    protected $fillable = ['title', 'description', 'status'];
}

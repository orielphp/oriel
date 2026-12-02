<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The `User` the docs' `->query(User::query())` snippets name, over an empty `users` table so they run for real. */
class User extends Model
{
    protected $guarded = [];
}

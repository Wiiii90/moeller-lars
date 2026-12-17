<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'can_manage_users'])]
class AdminPermissionGroup extends Model
{
    protected function casts(): array
    {
        return ['can_manage_users' => 'boolean'];
    }
}

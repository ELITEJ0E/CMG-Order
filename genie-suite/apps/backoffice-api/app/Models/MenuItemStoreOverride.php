<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItemStoreOverride extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['available' => 'boolean'];
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItemTierPrice extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['tier' => 'integer', 'price' => 'decimal:2'];
    }
}

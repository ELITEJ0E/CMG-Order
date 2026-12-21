<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Modifier extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'status' => 'boolean', 'sort_order' => 'integer'];
    }
}

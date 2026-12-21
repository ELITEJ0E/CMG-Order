<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A line of an Order: the menu item, its name and chosen options' names when it
 * was ordered, and its unit price and net in sen.
 */
#[Fillable(['order_id', 'menu_item_id', 'title', 'options', 'qty', 'unit_price', 'net'])]
class OrderLine extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['options' => 'array', 'qty' => 'integer', 'unit_price' => 'integer', 'net' => 'integer'];
    }
}

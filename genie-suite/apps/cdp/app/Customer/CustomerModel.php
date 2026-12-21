<?php

namespace App\Customer;

use Illuminate\Database\Eloquent\Model;

/**
 * The base of every Customer API model: its rows live in the Customer API's own database (ADR-025), never in the
 * CDP's.
 */
abstract class CustomerModel extends Model
{
    protected $connection = CustomerDatabase::CONNECTION;
}

<?php

namespace App\Models;

/**
 * Keeps a model on the CDP's own database, the default connection. A model without a connection of its own is
 * loaded on the connection of the model that relates to it, so a Customer API model's `tenant` or `user` would
 * otherwise look in the Customer API's database (ADR-025).
 */
trait InCdpDatabase
{
    public function getConnectionName(): ?string
    {
        return $this->connection ?? config('database.default');
    }
}

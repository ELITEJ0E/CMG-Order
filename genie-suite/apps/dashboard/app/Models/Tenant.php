<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    use HasFactory;

    // @dbml-sync:table-property

    // @enddbml-sync:table-property

    // @dbml-sync:fillable
    protected $fillable = [
        'tenant_name',
        'tenant_status',
    ];
    // @enddbml-sync:fillable

    // @dbml-sync:casts
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    // @enddbml-sync:casts

    // @dbml-sync:relations
    public function dataSources()
    {
        return $this->hasMany(DataSource::class, 'tenant_id', 'id');
    }

    // @enddbml-sync:relations
}

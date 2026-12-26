<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConnectorLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];
    protected $casts = ['context' => 'array', 'created_at' => 'datetime'];

    public function connector() { return $this->belongsTo(Connector::class); }
}

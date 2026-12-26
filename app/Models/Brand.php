<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use Concerns\Audited;

    protected $guarded = [];

    public function products(): HasMany { return $this->hasMany(Product::class); }
    public function stores(): HasMany { return $this->hasMany(Store::class); }
}

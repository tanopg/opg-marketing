<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** API key riêng của 1 công ty (mã hoá). Nhật ký: cột secret ẩn → chỉ ghi "(đã đổi)" */
class CompanyApiKey extends Model
{
    use Concerns\Audited;

    protected $guarded = ['id'];
    protected $hidden = ['secret'];
    protected $casts = ['secret' => 'encrypted'];

    public function company() { return $this->belongsTo(Company::class); }
}

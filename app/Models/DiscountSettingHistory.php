<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscountSettingHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'discount_setting_id',
        'user_id',
        'jenis_perubahan',
        'data_sebelum',
        'data_sesudah',
    ];

    protected function casts(): array
    {
        return [
            'data_sebelum' => 'array',
            'data_sesudah' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function setting()
    {
        return $this->belongsTo(DiscountSetting::class, 'discount_setting_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

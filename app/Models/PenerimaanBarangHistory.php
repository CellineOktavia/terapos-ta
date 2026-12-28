<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenerimaanBarangHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'penerimaan_barang_id',
        'user_id',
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

    public function penerimaanBarang()
    {
        return $this->belongsTo(PenerimaanBarang::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

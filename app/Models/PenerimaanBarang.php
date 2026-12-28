<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenerimaanBarang extends Model
{
    protected $fillable = [
        'nomor_penerimaan',
        'user_id',
        'tanggal',
        'keterangan',
        'edit_version',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'edit_version' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function detailPenerimaanBarangs()
    {
        return $this->hasMany(DetailPenerimaanBarang::class);
    }

    public function histories()
    {
        return $this->hasMany(PenerimaanBarangHistory::class)->latest('created_at');
    }
}

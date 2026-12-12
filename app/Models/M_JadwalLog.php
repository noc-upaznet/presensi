<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M_JadwalLog extends Model
{
    protected $table = 'jadwal_logs';

    protected $fillable = [
        'karyawan_id',
        'bulan_tahun',
        'action',
        'changes',
        'updated_by',
        'user_id',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    public function getKaryawan()
    {
        return $this->belongsTo(M_DataKaryawan::class, 'karyawan_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

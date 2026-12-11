<?php

namespace App\Models;

use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class M_Lembur extends Model
{
    use SoftDeletes;
    protected $table = 'lembur';
    protected $fillable = [
        'karyawan_id',
        'tanggal',
        'jenis',
        'waktu_mulai',
        'waktu_akhir',
        'total_jam',
        'keterangan',
        'file_bukti',
        'status',
    ];

    public function getUSer()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // public function getJadwal()
    // {
    //     return $this->hasOne(M_Jadwal::class, 'id_karyawan', 'karyawan_id');
    // }
    public function getKaryawan()
    {
        return $this->belongsTo(M_DataKaryawan::class, 'karyawan_id');
    }

    public function pengajuRole(string $role): bool
    {
        return optional(optional($this->getKaryawan)->user)->hasRole($role) ?? false;
    }

    public function canShowApproveButton($user = null): bool
    {
        $user = $user ?? auth()->user();

        // Jika tidak login atau pengajuan sudah final (disetujui/ditolak)
        if (! $user || $this->status != 0) {
            return false;
        }

        // Urutan prioritas sama persis dengan updateStatus()
        if ($user->can('approve-admin')) {
            return empty($this->approve_admin); // true jika masih null atau 0
        }

        if ($user->can('approve-hr')) {
            return $this->approve_hr == 0;
        }

        if ($user->can('approve-manager')) {
            return $this->approve_manager == 0;
        }

        if ($user->can('approve-spv')) {
            return $this->approve_spv == 0;
        }

        return false;
    }
}

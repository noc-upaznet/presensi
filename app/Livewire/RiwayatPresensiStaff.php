<?php

namespace App\Livewire;

use Carbon\Carbon;
use Livewire\Component;
use App\Models\M_Presensi;
use Livewire\WithPagination;
use App\Models\M_DataKaryawan;
use App\Models\User;
use App\Traits\CutoffPayrollTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\WithoutUrlPagination;

class RiwayatPresensiStaff extends Component
{
    use WithPagination, WithoutUrlPagination;
    use CutoffPayrollTrait;
    protected $paginationTheme = 'bootstrap';
    public $karyawanList;
    public $filterTanggal;
    public $filterBulan;
    public $filterkaryawan;
    public $filterStatus;
    public $editId;
    public $status;
    public $perPage = 25;

    public $statusList = [
        0 => 'Tepat Waktu',
        1 => 'Terlambat',
        2 => 'Dispensasi',
    ];

    public function mount()
    {
        $today = Carbon::today();

        $year  = $today->year;
        $month = $today->month;

        if ($today->day >= 26) {
            $month++;
            if ($month > 12) {
                $month = 1;
                $year++;
            }
        }

        $this->filterBulan = sprintf('%04d-%02d', $year, $month);
        $user     = Auth::user();
        $userId   = $user->id;
        $karyawan = M_DataKaryawan::where('user_id', $userId)->first();

        $karyawanId = $karyawan->id ?? null;
        $divisi     = $karyawan->divisi ?? null;
        $entitas    = $karyawan->entitas ?? null;

        // 1. Tentukan daftar entitas yang boleh diakses
        $selectedEntitas = session('selected_entitas');
        $allowedBranches = $user->branches()->pluck('nama')->toArray();

        if (empty($allowedBranches) && $user->branch_id != 0 && $user->branch) {
            $allowedBranches = [$user->branch->nama];
        }

        if ($user->branch_id == 0) {
            $entitasFilter = (! empty($selectedEntitas) && $selectedEntitas !== 'All Branch')
                ? [$selectedEntitas]
                : null;
        } else {
            $entitasFilter = (! empty($selectedEntitas) && in_array($selectedEntitas, $allowedBranches))
                ? [$selectedEntitas]
                : $allowedBranches;
        }

        // 2. Ambil daftar divisi dari tabel user_divisi
        $assignedDivisi = DB::table('user_divisi')
            ->where('user_id', $userId)
            ->pluck('divisi')
            ->toArray();

        $karyawanQuery = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->when($karyawanId, function ($q) use ($karyawanId) {
                $q->where('id', '!=', $karyawanId);
            });

        // 3. PRIORITAS UTAMA: Jika user punya pengaturan multi-divisi
        if (! empty($assignedDivisi)) {
            $karyawanQuery->whereIn('divisi', $assignedDivisi);

            if (! empty($entitasFilter)) {
                $karyawanQuery->whereIn('entitas', $entitasFilter);
            }
        }
        // FALLBACK: Jika belum diatur di user_divisi
        elseif ($user->hasRole(['hr', 'admin'])) {
            if (! empty($entitasFilter)) {
                $karyawanQuery->whereIn('entitas', $entitasFilter);
            }
        } elseif ($user->hasRole('branch-manager')) {
            if (! empty($entitasFilter)) {
                $karyawanQuery->whereIn('entitas', $entitasFilter);
            } elseif ($entitas) {
                $karyawanQuery->where('entitas', $entitas);
            }
        } elseif ($user->hasRole(['spv', 'manager'])) {
            if ($divisi === 'NOC') {
                $karyawanQuery->where('divisi', $divisi);
            } elseif ($divisi === 'Sales Marketing' && strtoupper((string) $entitas) === 'UNB') {
                $karyawanQuery->whereIn(DB::raw('UPPER(entitas)'), ['UNB', 'UHO'])
                    ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO']);
            } elseif ($divisi === 'Sales Marketing') {
                $karyawanQuery->whereRaw('UPPER(entitas) = ?', [strtoupper((string) $entitas)])
                    ->whereIn(DB::raw('UPPER(level)'), ['STAFF'])
                    ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO']);
            } elseif (strtoupper((string) $divisi) === 'TEKNISI' && strtoupper((string) $entitas) === 'UNR') {
                $karyawanQuery->whereRaw('UPPER(jabatan) = ?', ['TEKNISI'])
                    ->where('divisi', $divisi)
                    ->where('entitas', $entitas);
            } elseif ($divisi === 'Helpdesk') {
                $karyawanQuery->whereIn('divisi', ['Helpdesk', 'Teknisi'])
                    ->where('entitas', $entitas);
            } else {
                $karyawanQuery->where('divisi', $divisi)
                    ->where('entitas', $entitas);
            }
        } else {
            if (! empty($entitasFilter)) {
                $karyawanQuery->whereIn('entitas', $entitasFilter);
            } elseif ($entitas) {
                $karyawanQuery->where('entitas', $entitas);
            }

            if ($divisi) {
                $karyawanQuery->where('divisi', $divisi);
            }
        }

        // 4. Filter berdasarkan role staff yang boleh dilihat
        if (! $user->hasRole(['admin', 'hr'])) {
            if ($user->hasRole('manager')) {
                $karyawanQuery->whereHas('user.roles', function ($q) {
                    $q->whereIn('name', ['spv', 'user']);
                });
            } elseif ($user->hasRole('spv')) {
                $karyawanQuery->whereHas('user.roles', function ($q) {
                    $q->where('name', 'user');
                });
            }
        }

        $this->karyawanList = $karyawanQuery
            ->select('id', 'nama_karyawan')
            ->orderBy('nama_karyawan')
            ->get();
    }
    public function approve($id)
    {
        $presensi = M_Presensi::findOrFail($id);
        $presensi->approve = '1';
        $presensi->save();

        $this->dispatch('swal', params: [
            'title' => 'Presensi Approved',
            'icon' => 'success',
            'text' => 'Presensi has been approved successfully'
        ]);
    }

    public function reject($id)
    {
        $presensi = M_Presensi::findOrFail($id);
        $presensi->approve = '2';
        $presensi->save();

        $this->dispatch('swal', params: [
            'title' => 'Presensi Rejected',
            'icon' => 'error',
            'text' => 'Presensi has been rejected successfully'
        ]);
    }

    public function approvePresensi($id)
    {
        $presensi = M_Presensi::find($id);

        if (!$presensi) {
            session()->flash('error', 'Data presensi tidak ditemukan!');
            return;
        }

        $user = Auth::user();

        // cari level karyawan yang presensi
        $karyawan = M_DataKaryawan::where('id', $presensi->user_id)->first();

        // === simpan status lama sebelum diubah ===
        $presensi->previous_status = $presensi->status;

        // === proses approval ===
        if ($user->hasRole('spv')) {
            $presensi->approve_late_spv = 1;
        } elseif ($user->hasRole('hr')) {
            $presensi->approve_late_hr = 1;
        }

        // === logika perubahan status ===
        if ($presensi->status == 1) {
            if ($karyawan && $karyawan->level === 'SPV') {
                // kalau karyawan adalah SPV -> hanya butuh approve HR
                if ($presensi->approve_late_hr == 1) {
                    $presensi->status = 2;
                }
            } else {
                // kalau bukan SPV -> butuh approve SPV + HR
                if ($presensi->approve_late_spv == 1 && $presensi->approve_late_hr == 1) {
                    $presensi->status = 2;
                }
            }
        }

        $presensi->save();

        $this->dispatch('swal', params: [
            'title' => 'Presensi Approved',
            'icon'  => 'success',
            'text'  => "Status berubah dari {$presensi->previous_status} ke {$presensi->status}"
        ]);
    }

    public function showModal($id)
    {
        $decryptedId = Crypt::decrypt($id);
        $this->editId = $decryptedId;

        $data = M_Presensi::find($decryptedId);
        // dd($data);
        if (!$data) {
            session()->flash('error', 'Data tiket tidak ditemukan!');
            return;
        }

        $this->status = $data->status;
        $this->dispatch('editModal', action: 'show');
    }

    public function updateStatus()
    {
        // Cari data berdasarkan ID
        $data = M_Presensi::find($this->editId);

        if (!$data) {
            session()->flash('error', 'Data presensi tidak ditemukan!');
            return;
        }

        // Simpan status lama sebelum diganti
        $data->previous_status = $data->status;

        // Update field status dengan nilai baru dari form
        $data->status = $this->status;
        $data->save();

        // Opsional: tampilkan notifikasi
        $this->dispatch('swal', params: [
            'title' => 'Berhasil',
            'text'  => "Status berubah dari {$data->previous_status} ke {$data->status}",
            'icon'  => 'success'
        ]);

        // Reset form
        $this->reset(['editId', 'status']);

        // Tutup modal
        $this->dispatch('editModal', action: 'hide');
    }


    // public function render()
    // {
    //     $user   = Auth::user();
    //     $userId = $user->id;

    //     $karyawan = M_DataKaryawan::where('user_id', $userId)->first();

    //     $karyawanId = $karyawan->id;
    //     $divisi     = $karyawan->divisi;
    //     $entitas    = $karyawan->entitas;
    //     $jabatan    = $karyawan->jabatan;

    //     // =========================================
    //     // Resolve Tahun & Bulan (untuk cutoff)
    //     // =========================================
    //     if (!empty($this->filterBulan)) {
    //         [$year, $month] = explode('-', $this->filterBulan);
    //     } else {
    //         $year  = now()->year;
    //         $month = now()->month;
    //     }

    //     $cutoff      = $this->resolveCutoff($year, $month, 'cutoff_25');
    //     $cutoffStart = $cutoff['start'];
    //     $cutoffEnd   = $cutoff['end'];

    //     $query = M_Presensi::with('getUser')
    //         ->where('user_id', '!=', $karyawanId)
    //         ->whereBetween('tanggal', [
    //             $cutoffStart,
    //             $cutoffEnd
    //         ])

    //         ->when($this->filterTanggal, function ($q) {
    //             $q->whereDate('created_at', $this->filterTanggal);
    //         })

    //         ->when($this->filterkaryawan, function ($q) {
    //             $q->where('user_id', $this->filterkaryawan);
    //         })

    //         ->when($this->filterStatus !== null, function ($q) {
    //             $q->where('status', $this->filterStatus);
    //         });

    //     // =========================================
    //     // ROLE FILTER
    //     // =========================================
    //     if ($user->hasRole(['spv', 'manager'])) {

    //         if ($divisi === 'NOC') {
    //             $query->whereHas('getUser', function ($q) use ($divisi) {
    //                 $q->where('divisi', $divisi);
    //             });
    //         } elseif ($divisi === 'Sales Marketing' && strtoupper($entitas) === 'UNB') {

    //             $query->whereHas('getUser', function ($q) {
    //                 $q->whereIn(DB::raw('UPPER(entitas)'), ['UNB', 'UHO'])
    //                     ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO']);
    //             });
    //         } elseif ($divisi === 'Sales Marketing') {
    //             // dd($jabatan);
    //             $query->whereHas('getUser', function ($q) use ($entitas) {
    //                 $q->whereRaw('UPPER(entitas) = ?', [strtoupper($entitas)])
    //                     ->whereIn(DB::raw('UPPER(level)'), ['STAFF'])
    //                     ->whereIn(DB::raw('UPPER(jabatan)'), ['Sales Marketing', 'GO']);
    //             });
    //         } elseif (strtoupper($divisi) === 'TEKNISI' && strtoupper($entitas) === 'UNR') {

    //             $query->whereHas('getUser', function ($q) use ($divisi, $entitas) {
    //                 $q->whereRaw('UPPER(jabatan) = ?', ['TEKNISI'])
    //                     ->where('divisi', $divisi)
    //                     ->where('entitas', $entitas);
    //             });
    //         } elseif ($divisi === 'Helpdesk') {
    //             $query->whereHas('getUser', function ($q) use ($divisi, $entitas) {
    //                 $q->whereIn('divisi', ['Helpdesk', 'Teknisi'])
    //                     ->where('entitas', $entitas);
    //             });
    //         } else {
    //             $query->whereHas('getUser', function ($q) use ($divisi, $entitas) {
    //                 $q->where('divisi', $divisi)
    //                     ->where('entitas', $entitas);
    //             });
    //         }
    //     } elseif ($user->hasRole('hr')) {

    //         $entitasSession = session('selected_entitas', 'UHO');

    //         $query->whereHas('getUser', function ($q) use ($entitasSession) {
    //             $q->where('entitas', $entitasSession);
    //         });
    //     } elseif ($user->hasRole('branch-manager')) {

    //         $query->whereHas('getUser', function ($q) {
    //             $q->where('entitas', 'UNB');
    //         });
    //     }

    //     $datas = $query->orderBy('created_at', 'desc')->paginate($this->perPage);

    //     return view('livewire.riwayat-presensi-staff', [
    //         'datas' => $datas
    //     ]);
    // }
    public function render()
    {
        $user     = Auth::user();
        $userId   = $user->id;
        $karyawan = M_DataKaryawan::where('user_id', $userId)->first();

        $karyawanId = $karyawan->id ?? null;
        $divisi     = $karyawan->divisi ?? null;
        $entitas    = $karyawan->entitas ?? null;

        // =========================================
        // 1. Tentukan Daftar Entitas yang Boleh Diakses
        // =========================================
        $selectedEntitas = session('selected_entitas');
        $allowedBranches = $user->branches()->pluck('nama')->toArray();

        if (empty($allowedBranches) && $user->branch_id != 0 && $user->branch) {
            $allowedBranches = [$user->branch->nama];
        }

        if ($user->branch_id == 0) {
            $entitasFilter = (! empty($selectedEntitas) && $selectedEntitas !== 'All Branch')
                ? [$selectedEntitas]
                : null;
        } else {
            $entitasFilter = (! empty($selectedEntitas) && in_array($selectedEntitas, $allowedBranches))
                ? [$selectedEntitas]
                : $allowedBranches;
        }

        // =========================================
        // 2. Resolve Tahun & Bulan (untuk cutoff)
        // =========================================
        if (! empty($this->filterBulan)) {
            [$year, $month] = explode('-', $this->filterBulan);
        } else {
            $year  = now()->year;
            $month = now()->month;
        }

        $cutoff      = $this->resolveCutoff($year, $month, 'cutoff_25');
        $cutoffStart = $cutoff['start'];
        $cutoffEnd   = $cutoff['end'];

        $query = M_Presensi::with('getUser')
            ->when($karyawanId, function ($q) use ($karyawanId) {
                $q->where('user_id', '!=', $karyawanId);
            })
            ->whereBetween('tanggal', [
                $cutoffStart,
                $cutoffEnd,
            ])
            ->when($this->filterTanggal, function ($q) {
                $q->whereDate('created_at', $this->filterTanggal);
            })
            ->when($this->filterkaryawan, function ($q) {
                $q->where('user_id', $this->filterkaryawan);
            })
            ->when($this->filterStatus !== null && $this->filterStatus !== '', function ($q) {
                $q->where('status', $this->filterStatus);
            });

        // =========================================
        // 3. FILTER MULTI-DIVISI & ROLE
        // =========================================
        $assignedDivisi = DB::table('user_divisi')
            ->where('user_id', $userId)
            ->pluck('divisi')
            ->toArray();

        // PRIORITAS UTAMA: Jika user punya pengaturan multi-divisi
        if (! empty($assignedDivisi)) {
            $query->whereHas('getUser', function ($q) use ($assignedDivisi, $entitasFilter) {
                $q->whereIn('divisi', $assignedDivisi);

                if (! empty($entitasFilter)) {
                    $q->whereIn('entitas', $entitasFilter);
                }
            });
        }
        // =========================================
        // 4. FILTER BERDASARKAN ROLE STAFF YANG DILIHAT
        // =========================================
        if (! $user->hasRole(['admin', 'hr'])) {
            if ($user->hasRole('manager')) {
                $query->whereHas('getUser.user.roles', function ($q) {
                    $q->whereIn('name', ['spv', 'user']);
                });
            } elseif ($user->hasRole('spv')) {
                $query->whereHas('getUser.user.roles', function ($q) {
                    $q->where('name', 'user');
                });
            }
        }

        // FALLBACK: Aturan role lama jika belum diatur di user_divisi
        elseif ($user->hasRole(['spv', 'manager'])) {
            if ($divisi === 'NOC') {
                $query->whereHas('getUser', function ($q) use ($divisi) {
                    $q->where('divisi', $divisi);
                });
            } elseif ($divisi === 'Sales Marketing' && strtoupper($entitas) === 'UNB') {
                $query->whereHas('getUser', function ($q) {
                    $q->whereIn(DB::raw('UPPER(entitas)'), ['UNB', 'UHO'])
                        ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO']);
                });
            } elseif ($divisi === 'Sales Marketing') {
                $query->whereHas('getUser', function ($q) use ($entitas) {
                    $q->whereRaw('UPPER(entitas) = ?', [strtoupper($entitas)])
                        ->whereIn(DB::raw('UPPER(level)'), ['STAFF'])
                        ->whereIn(DB::raw('UPPER(jabatan)'), ['Sales Marketing', 'GO']);
                });
            } elseif (strtoupper($divisi) === 'TEKNISI' && strtoupper($entitas) === 'UNR') {
                $query->whereHas('getUser', function ($q) use ($divisi, $entitas) {
                    $q->whereRaw('UPPER(jabatan) = ?', ['TEKNISI'])
                        ->where('divisi', $divisi)
                        ->where('entitas', $entitas);
                });
            } elseif ($divisi === 'Helpdesk') {
                $query->whereHas('getUser', function ($q) use ($entitas) {
                    $q->whereIn('divisi', ['Helpdesk', 'Teknisi'])
                        ->where('entitas', $entitas);
                });
            } else {
                $query->whereHas('getUser', function ($q) use ($divisi, $entitas) {
                    $q->where('divisi', $divisi)
                        ->where('entitas', $entitas);
                });
            }
        } elseif ($user->hasRole(['hr', 'admin'])) {
            $query->whereHas('getUser', function ($q) use ($entitasFilter) {
                if (! empty($entitasFilter)) {
                    $q->whereIn('entitas', $entitasFilter);
                }
            });
        } elseif ($user->hasRole('branch-manager')) {
            $query->whereHas('getUser', function ($q) use ($entitasFilter, $entitas) {
                if (! empty($entitasFilter)) {
                    $q->whereIn('entitas', $entitasFilter);
                } elseif ($entitas) {
                    $q->where('entitas', $entitas);
                }
            });
        }

        $datas = $query->orderBy('created_at', 'desc')->paginate($this->perPage);

        return view('livewire.riwayat-presensi-staff', [
            'datas' => $datas,
        ]);
    }
}

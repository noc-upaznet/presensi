<?php

namespace App\Livewire\Karyawan\Pengajuan;

use App\Livewire\Forms\PengajuanForm;
use Carbon\Carbon;
use App\Models\User;
use Livewire\Component;
use App\Models\M_Jadwal;
use App\Models\M_Pengajuan;
use Livewire\WithPagination;
use App\Models\M_DataKaryawan;
use App\Traits\CutoffPayrollTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\WithoutUrlPagination;

class Pengajuan extends Component
{
    use CutoffPayrollTrait;
    public PengajuanForm $form;
    use WithPagination, WithoutUrlPagination;
    protected $paginationTheme = 'bootstrap';

    protected $listeners = ['refreshTable' => 'refresh'];

    public $filterPengajuan = '';
    public $filterBulan = '';
    public $filterKaryawan = '';
    public $karyawanList;
    public $selectedKaryawan = '';
    public $status = [];
    public $search;
    public $tanggal;
    public $keterangan;
    public int $perPage = 25;
    public $logData = [];

    public function mount()
    {
        if (!Auth::check()) {
            session(['redirect_after_login' => url()->current()]);
            return redirect()->to(route('login'));
        }
        // Ambil semua status unik dari database
        $this->status = M_Pengajuan::select('status')->distinct()->get();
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

        $user         = Auth::user();
        $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
        $karyawanIds  = $this->getAccessibleKaryawanIds($user, $dataKaryawan);

        $this->karyawanList = M_DataKaryawan::query()
            ->when($karyawanIds !== null, function ($q) use ($karyawanIds) {
                $q->whereIn('id', $karyawanIds);
            })
            ->orderBy('nama_karyawan')
            ->get();
    }

    private function resolveEntitasFilter($user): ?array
    {
        // 1. Tentukan daftar entitas yang boleh diakses user
        $selectedEntitas = session('selected_entitas');
        $allowedBranches = $user->branches()->pluck('nama')->toArray();

        // Fallback jika relasi branches() kosong tapi user punya branch_id
        if (empty($allowedBranches) && $user->branch_id != 0 && $user->branch) {
            $allowedBranches = [$user->branch->nama];
        }

        // Tentukan array $entitasFilter (null = semua entitas tanpa filter)
        if ($user->branch_id == 0) {
            return (! empty($selectedEntitas) && $selectedEntitas !== 'All Branch')
                ? [$selectedEntitas]
                : null;
        }

        return (! empty($selectedEntitas) && in_array($selectedEntitas, $allowedBranches))
            ? [$selectedEntitas]
            : $allowedBranches;
    }

    private function resolveVisibleRoles($user): ?array
    {
        if (
            $user->hasAnyRole(['admin', 'manager-hc', 'branch-manager'])
            || $user->can('approve-admin')
            || $user->can('approve-hr')
        ) {
            return null;
        }

        if (
            $user->hasAnyRole(['manager-marketing', 'manager-teknis', 'manager-services', 'manager-finance'])
            || $user->can('approve-manager')
        ) {
            return ['spv', 'user'];
        }

        if ($user->hasRole('spv') || $user->can('approve-spv')) {
            return ['user'];
        }

        return null;
    }

    private function getAccessibleKaryawanIds($user, $dataKaryawan)
    {
        $entitasFilter = $this->resolveEntitasFilter($user);
        $visibleRoles  = $this->resolveVisibleRoles($user);

        // 2. Ambil daftar divisi yang dipegang user dari tabel user_divisi
        $assignedDivisi = DB::table('user_divisi')
            ->where('user_id', $user->id)
            ->pluck('divisi')
            ->toArray();

        // 3. PRIORITAS UTAMA: Jika user punya pengaturan multi-divisi
        if (! empty($assignedDivisi)) {
            return M_DataKaryawan::query()
                ->when(! empty($entitasFilter), function ($q) use ($entitasFilter) {
                    $q->whereIn('entitas', $entitasFilter);
                })
                ->where(function ($query) use ($assignedDivisi, $visibleRoles, $dataKaryawan) {
                    $query->where(function ($q) use ($assignedDivisi, $visibleRoles) {
                        $q->whereIn('divisi', $assignedDivisi);

                        if ($visibleRoles !== null) {
                            $q->whereHas('user.roles', function ($roleQuery) use ($visibleRoles) {
                                $roleQuery->whereIn('name', $visibleRoles);
                            });
                        }
                    })
                        // Tetap tampilkan pengajuan milik user itu sendiri jika sesuai branch aktif
                        ->when($dataKaryawan, function ($q) use ($dataKaryawan) {
                            $q->orWhere('id', $dataKaryawan->id);
                        });
                })
                ->pluck('id');
        }

        // 4. FALLBACK: Aturan role lama jika belum diatur di user_divisi
        elseif ($user->hasRole('user')) {
            return $dataKaryawan ? collect([$dataKaryawan->id]) : collect();
        }

        // if ($user->hasRole(['admin', 'hr'])) {
        //     return M_DataKaryawan::when(! empty($entitasFilter), function ($q) use ($entitasFilter) {
        //         $q->whereIn('entitas', $entitasFilter);
        //     })->pluck('id');
        // }

        // if ($user->hasRole('branch-manager')) {
        //     if (! empty($entitasFilter)) {
        //         return M_DataKaryawan::whereIn('entitas', $entitasFilter)->pluck('id');
        //     }

        //     if ($dataKaryawan) {
        //         return M_DataKaryawan::where('entitas', $dataKaryawan->entitas)->pluck('id');
        //     }

        //     return null;
        // }

        // if ($user->hasRole(['spv'])) {
        //     if (! $dataKaryawan) {
        //         return null;
        //     }

        //     $divisi      = strtolower($dataKaryawan->divisi);
        //     $entitasUser = strtoupper($dataKaryawan->entitas);

        //     if ($divisi === 'noc') {
        //         return M_DataKaryawan::where('divisi', $dataKaryawan->divisi)->pluck('id');
        //     }

        //     if ($divisi === 'finance' && $entitasUser === 'UNR') {
        //         return M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
        //             $q->whereRaw('UPPER(entitas) = ?', ['MC'])
        //                 ->orWhere(function ($sub) use ($dataKaryawan) {
        //                     $sub->where('divisi', $dataKaryawan->divisi)
        //                         ->where('entitas', $dataKaryawan->entitas);
        //                 });
        //         })->pluck('id');
        //     }

        //     if ($divisi === 'teknisi' && $entitasUser === 'UNR') {
        //         return M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
        //             $q->whereRaw('UPPER(entitas) = ?', ['UNR'])
        //                 ->whereIn(DB::raw('UPPER(jabatan)'), ['TEKNISI'])
        //                 ->orWhere(function ($sub) use ($dataKaryawan) {
        //                     $sub->where('divisi', $dataKaryawan->divisi)
        //                         ->where('entitas', $dataKaryawan->entitas);
        //                 });
        //         })->pluck('id');
        //     }

        //     if ($divisi === 'sales marketing' && $entitasUser === 'UNB') {
        //         return M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
        //             $q->whereRaw('UPPER(entitas) = ?', ['UHO'])
        //                 ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING'])
        //                 ->orWhere(function ($sub) use ($dataKaryawan) {
        //                     $sub->where('divisi', $dataKaryawan->divisi)
        //                         ->where('entitas', $dataKaryawan->entitas);
        //                 });
        //         })->pluck('id');
        //     }

        //     if ($divisi === 'sales marketing') {
        //         return M_DataKaryawan::whereRaw('UPPER(entitas) = ?', [$entitasUser])
        //             ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO'])
        //             ->pluck('id');
        //     }

        //     if ($divisi === 'helpdesk') {
        //         return M_DataKaryawan::whereRaw('UPPER(entitas) = ?', [$entitasUser])
        //             ->whereIn(DB::raw('UPPER(jabatan)'), ['HELPDESK', 'TEKNISI'])
        //             ->pluck('id');
        //     }

        //     return M_DataKaryawan::where('divisi', $dataKaryawan->divisi)
        //         ->where('entitas', $dataKaryawan->entitas)
        //         ->pluck('id');
        // }

        if (! empty($entitasFilter) || $visibleRoles !== null) {
            return M_DataKaryawan::query()
                ->when(! empty($entitasFilter), function ($q) use ($entitasFilter) {
                    $q->whereIn('entitas', $entitasFilter);
                })
                ->when($visibleRoles !== null, function ($query) use ($visibleRoles, $dataKaryawan) {
                    $query->where(function ($q) use ($visibleRoles, $dataKaryawan) {
                        $q->whereHas('user.roles', function ($roleQuery) use ($visibleRoles) {
                            $roleQuery->whereIn('name', $visibleRoles);
                        })
                            ->when($dataKaryawan, function ($sub) use ($dataKaryawan) {
                                $sub->orWhere('id', $dataKaryawan->id);
                            });
                    });
                })
                ->pluck('id');
        }

        return null;
    }

    public function showAdd()
    {
        // Dispatch event ke modal
        $this->dispatch('modalTambahPengajuan', action: 'show');
    }

    public function showEdit($id)
    {
        $this->form->resetValidation();
        $dataPengajuan = M_Pengajuan::find(Crypt::decrypt($id));
        // dd($dataPengajuan);
        if (!$dataPengajuan) {
            session()->flash('error', 'Data tiket tidak ditemukan!');
            return;
        }

        // Kirim data ke komponen ModalKunjungan
        $this->dispatch('edit-pengajuan', data: $dataPengajuan->toArray());
        $this->dispatch('modalEditPengajuan', action: 'show');
    }

    public function showLog($id)
    {
        if (! Auth::user()->hasAnyRole(['admin', 'manager-hc'])) {
            return;
        }

        $pengajuan = M_Pengajuan::with(['getKaryawan', 'getShift'])->find(Crypt::decrypt($id));
        if (! $pengajuan) {
            return;
        }

        $this->logData = [
            'nama_karyawan' => $pengajuan->getKaryawan?->nama_karyawan ?? '-',
            'tanggal'       => $pengajuan->tanggal ?? '-',
            'jenis'         => $pengajuan->getShift?->nama_shift ?? '-',
            'keterangan'    => $pengajuan->keterangan ?? '-',
            'status'        => (int) $pengajuan->status,
            'created_at'    => $pengajuan->created_at?->format('d/m/Y H:i:s') ?? '-',
            'updated_at'    => $pengajuan->updated_at?->format('d/m/Y H:i:s') ?? '-',
            'approvals'     => [
                [
                    'role'   => 'SPV',
                    'status' => (int) ($pengajuan->approve_spv ?? 0),
                    'by'     => $pengajuan->approve_spv_by ?? '-',
                ],
                [
                    'role'   => 'Manager',
                    'status' => (int) ($pengajuan->approve_manager ?? 0),
                    'by'     => $pengajuan->approve_manager_by ?? '-',
                ],
                [
                    'role'   => 'Branch Manager',
                    'status' => (int) ($pengajuan->approve_bm ?? 0),
                    'by'     => $pengajuan->approve_bm_by ?? '-',
                ],
                [
                    'role'   => 'HRD',
                    'status' => (int) ($pengajuan->approve_hr ?? 0),
                    'by'     => $pengajuan->approve_hr_by ?? '-',
                ],
                [
                    'role'   => 'Admin',
                    'status' => (int) ($pengajuan->approve_admin ?? 0),
                    'by'     => '-',
                ],
            ],
        ];

        $this->dispatch('modalLogPengajuan', action: 'show');
    }

    public function updateStatus($id, $status = null)
    {
        $pengajuan = M_Pengajuan::with('getKaryawan.user')->find($id);

        if (! $pengajuan) {
            return;
        }

        $user = Auth::user();
        $pengajuRoles = optional(optional($pengajuan->getKaryawan)->user)
            ?->getRoleNames()
            ->toArray() ?? [];

        $entitasUser = optional($pengajuan->getKaryawan)->entitas;
        $divisi      = optional($pengajuan->getKaryawan)->divisi;

        $karyawanUser    = M_DataKaryawan::where('user_id', $user->id)->first();
        $entitasApprover = $karyawanUser->entitas ?? null;
        $divisiApprover  = $karyawanUser->divisi ?? null;

        // 1. APPROVAL ADMIN (Prioritas tertinggi)
        if ($user->can('approve-admin')) {
            if (! array_intersect(['manager-hc', 'admin', 'user'], $pengajuRoles)) {
                $this->notifySwal('Tidak Diizinkan', 'error', 'Admin hanya bisa menyetujui pengajuan dari HC.');
                return;
            }

            $pengajuan->approve_admin = $status;
            $pengajuan->status        = $status;

            $this->notifySwal('Status Diperbarui', 'success', 'Status berhasil diperbarui.');
        }

        // 2. APPROVAL HR (Taruh di atas SPV agar tidak double-execute)
        elseif ($user->can('approve-hr')) {
            // Cek apakah pengaju adalah timnya sendiri (satu divisi dengan HR)
            $isOwnTeam = ($divisi === 'HC' || $divisi === $divisiApprover);
            $isManager = ! empty(array_filter($pengajuRoles, fn ($role) => str_starts_with($role, 'manager-')));

            // Kondisi yang boleh langsung di-approve HR tanpa tunggu SPV
            $bypassSpv = $isOwnTeam
                || $isManager
                || in_array('spv', $pengajuRoles)
                || in_array('branch-manager', $pengajuRoles)
                || ($entitasUser === 'FIZNA')
                || ($entitasUser === 'UNB');

            if (! $bypassSpv) {
                if ($pengajuan->approve_spv == 2) {
                    $pengajuan->status = 2;
                    $pengajuan->save();
                    $this->notifySwal('Gagal Menyimpan', 'error', 'SPV sudah menolak pengajuan ini.');
                    return;
                }

                if ($pengajuan->approve_spv != 1) {
                    $this->notifySwal('Gagal Menyimpan', 'error', 'Pengajuan belum disetujui oleh SPV.');
                    return;
                }
            }

            // Jika pengaju memiliki role 'user' atau 'spv' (bukan tim HR sendiri / manager / FIZNA / UNB), wajib sudah di-approve Manager
            if ((in_array('user', $pengajuRoles) || in_array('spv', $pengajuRoles)) && ! $isOwnTeam && ! $isManager && $entitasUser !== 'FIZNA' && $entitasUser !== 'UNB') {
                if ($pengajuan->approve_manager == 2) {
                    $pengajuan->status = 2;
                    $pengajuan->save();
                    $this->notifySwal('Gagal Menyimpan', 'error', 'Manager sudah menolak pengajuan ini.');
                    return;
                }

                // if ($pengajuan->approve_manager != 1) {
                //     $this->notifySwal('Gagal Menyimpan', 'error', 'Pengajuan belum disetujui oleh Manager.');
                //     return;
                // }
            }

            $pengajuan->approve_hr    = $status;
            $pengajuan->approve_hr_by = $user->name;
            $pengajuan->status        = $status;

            // Hanya isi approve_manager sekaligus JIKA pengaju adalah timnya sendiri
            if ($isOwnTeam) {
                $pengajuan->approve_manager    = $status;
                $pengajuan->approve_manager_by = $user->name;
            }

            if ($status == 1) {
                $this->notifySwal('Status Diperbarui', 'success', 'Status dan jadwal berhasil diperbarui.');
            } else {
                $this->notifySwal('Pengajuan Rejected', 'error', 'Berhasil menolak pengajuan ini.');
            }
        }

        // 3. APPROVAL MANAGER
        elseif ($user->can('approve-manager')) {
            // Jika pengaju BUKAN role spv, wajib sudah di-approve SPV (approve_spv == 1)
            if (! in_array('spv', $pengajuRoles)) {
                if ($pengajuan->approve_spv == 2) {
                    $pengajuan->status = 2;
                    $pengajuan->save();
                    $this->notifySwal('Gagal Menyimpan', 'error', 'SPV sudah menolak pengajuan ini.');
                    return;
                }

                if ($pengajuan->approve_spv != 1) {
                    $this->notifySwal('Gagal Menyimpan', 'error', 'Pengajuan belum disetujui oleh SPV.');
                    return;
                }
            }

            $pengajuan->approve_manager    = $status;
            $pengajuan->approve_manager_by = $user->name;
            if ($status == 2) {
                $pengajuan->status = 2;
            }

            $this->notifySwal('Status Diperbarui', 'success', 'Status berhasil diperbarui.');
        }

        // 4. APPROVAL SPV (Hanya jalan untuk user yang TIDAK punya approve-hr / admin / manager)
        elseif ($user->can('approve-spv')) {
            if ($entitasUser === 'MC' && ! ($entitasApprover === 'UNR' && $divisiApprover === 'Finance')) {
                $this->notifySwal('Tidak Diizinkan', 'error', 'Kamu tidak memiliki izin untuk menyetujui pengajuan ini.');
                return;
            }

            $pengajuan->approve_spv    = $status;
            $pengajuan->approve_spv_by = $user->name;
            if ($status == 2) {
                $pengajuan->status = 2;
            }
            $this->notifySwal('Status Diperbarui', 'success', 'Status berhasil diperbarui.');
        } elseif ($user->can('approve-bm')) {
            $pengajuan->approve_bm    = $status;
            $pengajuan->approve_bm_by = $user->name;
            if ($status == 2) {
                $pengajuan->status = 2;
            }
            $this->notifySwal('Status Diperbarui', 'success', 'Status berhasil diperbarui.');
        } else {
            $this->notifySwal('Tidak Diizinkan', 'error', 'Kamu tidak memiliki izin untuk menyetujui pengajuan ini.');
            return;
        }

        // Final status kalau SPV & HR sudah approve
        if ($pengajuan->approve_spv == 1 && $pengajuan->approve_hr == 1) {
            $pengajuan->status = 1;
        }

        $pengajuan->save();

        // Update jadwal jika status final = 1 (Disetujui)
        if ($pengajuan->status == 1) {
            $this->updateJadwalKaryawan($pengajuan);
        }

        $this->dispatch('refresh');
    }

    // Helper agar kode dispatch swal tidak berulang
    private function notifySwal($title, $icon, $text)
    {
        $this->dispatch('swal', params: [
            'title' => $title,
            'icon'  => $icon,
            'text'  => $text,
        ]);
    }

    // Helper update jadwal
    private function updateJadwalKaryawan($pengajuan)
    {
        $tanggal    = Carbon::parse($pengajuan->tanggal);
        $hari       = 'd' . $tanggal->day;
        $bulanTahun = $tanggal->format('Y-m');

        $jadwal = M_Jadwal::where('karyawan_id', $pengajuan->karyawan_id)
            ->where('bulan_tahun', $bulanTahun)
            ->first();

        if ($jadwal) {
            $pengajuan->jadwal_sebelumnya = $jadwal->$hari;
            $pengajuan->save();

            $jadwal->$hari = $pengajuan->shift_id;
            $jadwal->save();
        } else {
            $pengajuan->jadwal_sebelumnya = null;
            $pengajuan->save();

            M_Jadwal::create([
                'karyawan_id' => $pengajuan->karyawan_id,
                'bulan_tahun' => $bulanTahun,
                $hari         => $pengajuan->shift_id,
            ]);
        }
    }

    public function render()
    {
        $query          = M_Pengajuan::with(['getKaryawan', 'getShift']);
        $user           = Auth::user();
        $dataKaryawan   = M_DataKaryawan::where('user_id', $user->id)->first();
        $karyawanIdList = $this->getAccessibleKaryawanIds($user, $dataKaryawan);

        if ($karyawanIdList !== null) {
            $query->whereIn('karyawan_id', $karyawanIdList);
        }

        // Filter Karyawan
        $query->when($this->selectedKaryawan, function ($query) {
            $query->where('karyawan_id', $this->selectedKaryawan);
        });

        // Filter Status
        if (in_array($this->filterPengajuan, ['0', '1', '2'], true)) {
            $query->where('status', (int) $this->filterPengajuan);
        }

        // Filter Bulan (Cutoff 26-25)
        if (! empty($this->filterBulan)) {
            $year  = Carbon::parse($this->filterBulan)->year;
            $month = Carbon::parse($this->filterBulan)->month;
        } else {
            $year  = now()->year;
            $month = now()->month;
        }

        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        $query->whereBetween('tanggal', [
            $cutoff['start']->toDateTimeString(),
            $cutoff['end']->toDateTimeString(),
        ]);

        // Search
        if ($this->search) {
            $query->where(function ($q) {
                $q->where('id', 'like', '%' . $this->search . '%')
                    ->orWhere('tanggal', 'like', '%' . $this->search . '%');
            });
        }

        $pengajuan = $query->orderBy('tanggal', 'desc')->paginate($this->perPage);

        return view('livewire.karyawan.pengajuan.pengajuan', [
            'pengajuans' => $pengajuan,
        ]);
    }
}

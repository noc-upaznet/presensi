<?php

namespace App\Livewire\Karyawan\Pengajuan;

use App\Livewire\Forms\LemburForm;
use Carbon\Carbon;
use Livewire\Component;
use App\Models\M_Jadwal;
use App\Models\M_Lembur;
use App\Models\M_DataKaryawan;
use App\Traits\CutoffPayrollTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class PengajuanLembur extends Component
{
    use CutoffPayrollTrait;
    use WithPagination, WithoutUrlPagination;
    protected $paginationTheme = 'bootstrap';

    public LemburForm $form;
    protected $listeners = ['refreshTable' => 'refresh'];
    public $filterPengajuan = '';
    public $filterBulan = '';
    public $filterKaryawan = '';
    public $karyawanList;
    public $selectedKaryawan = '';
    public $status = [];
    public $search;
    public int $perPage = 25;
    public $logData = [];

    public function mount()
    {
        if (!Auth::check()) {
            session(['redirect_after_login' => url()->current()]);
            return redirect()->to(route('login'));
        }
        // Ambil semua status unik dari database
        $this->status = M_Lembur::select('status')->distinct()->get();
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

        if (empty($allowedBranches) && $user->branch_id != 0 && $user->branch) {
            $allowedBranches = [$user->branch->nama];
        }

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

    private function getAssignedDivisiKaryawanIds(array $assignedDivisi, ?array $entitasFilter, ?array $visibleRoles, $dataKaryawan)
    {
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
                ->when($dataKaryawan, function ($q) use ($dataKaryawan) {
                    $q->orWhere('id', $dataKaryawan->id);
                });
            })
            ->pluck('id');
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
            return $this->getAssignedDivisiKaryawanIds($assignedDivisi, $entitasFilter, $visibleRoles, $dataKaryawan);
        }

        // 4. FALLBACK: Jika belum diatur di user_divisi
        if ($user->hasRole('user')) {
            return $dataKaryawan ? collect([$dataKaryawan->id]) : collect();
        }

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
        $this->dispatch('modalTambahPengajuanLembur', action: 'show');
    }

    public function showEdit($id)
    {
        $this->form->resetValidation();
        $dataPengajuan = M_Lembur::find(Crypt::decrypt($id));
        // dd($dataPengajuan);
        if (!$dataPengajuan) {
            session()->flash('error', 'Data tiket tidak ditemukan!');
            return;
        }

        // Kirim data ke komponen ModalKunjungan
        $this->dispatch('edit-pengajuan', data: $dataPengajuan->toArray());
        $this->dispatch('modalEditPengajuanLembur', action: 'show');
    }

    public function showLog($id)
    {
        if (! Auth::user()->hasAnyRole(['admin', 'manager-hc'])) {
            return;
        }

        $pengajuan = M_Lembur::with('getKaryawan')->find(Crypt::decrypt($id));
        if (! $pengajuan) {
            return;
        }

        $jenisLabel = match ((int) $pengajuan->jenis) {
            1 => 'Hari Biasa',
            2 => 'Hari Libur',
            default => '-',
        };

        $this->logData = [
            'nama_karyawan' => $pengajuan->getKaryawan?->nama_karyawan ?? '-',
            'tanggal'       => $pengajuan->tanggal ?? '-',
            'jenis'         => $jenisLabel . ' (' . ($pengajuan->waktu_mulai ?? '-') . ' - ' . ($pengajuan->waktu_akhir ?? '-') . ')',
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

        $this->dispatch('modalLogPengajuanLembur', action: 'show');
    }

    public function updateStatus($id, $status = null)
    {
        $pengajuan = M_Lembur::with('getKaryawan.user')->find($id);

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
            if (! array_intersect(['manager-hc', 'user'], $pengajuRoles)) {
                $this->notifySwal('Tidak Diizinkan', 'error', 'Admin hanya bisa menyetujui pengajuan dari HC.');
                return;
            }

            $pengajuan->approve_admin = $status;
            $pengajuan->status        = $status;

            $this->notifySwal('Status Diperbarui', 'success', 'Status berhasil diperbarui.');
        }

        // 2. APPROVAL HR
        elseif ($user->can('approve-hr')) {
            $isOwnTeam = ($divisi === 'HC' || $divisi === $divisiApprover);
            $isManager = ! empty(array_filter($pengajuRoles, fn ($role) => str_starts_with($role, 'manager-')));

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

            // Jika pengaju role 'user' (bukan tim HR sendiri / manager / FIZNA / UNB), wajib sudah di-approve Manager
            if (in_array('user', $pengajuRoles) && ! $isOwnTeam && ! $isManager && $entitasUser !== 'FIZNA' && $entitasUser !== 'UNB') {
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

            if ($isOwnTeam) {
                $pengajuan->approve_spv    = $status;
                $pengajuan->approve_spv_by = $user->name;
            }

            if ($status == 1) {
                $this->notifySwal('Status Diperbarui', 'success', 'Status pengajuan lembur berhasil diperbarui.');
            } else {
                $this->notifySwal('Pengajuan Rejected', 'error', 'Berhasil menolak pengajuan ini.');
            }
        }

        // 3. APPROVAL MANAGER
        elseif ($user->can('approve-manager')) {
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

        // 4. APPROVAL SPV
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

        $this->dispatch('refresh');
    }

    private function notifySwal($title, $icon, $text)
    {
        $this->dispatch('swal', params: [
            'title' => $title,
            'icon'  => $icon,
            'text'  => $text,
        ]);
    }

    public function render()
    {
        $query        = M_Lembur::with('getKaryawan');
        $user         = Auth::user();
        $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();

        // 1. Tentukan daftar entitas yang boleh diakses user
        $entitasFilter = $this->resolveEntitasFilter($user);

        // 2. Ambil daftar divisi yang dipegang user dari tabel user_divisi
        $assignedDivisi = DB::table('user_divisi')
            ->where('user_id', $user->id)
            ->pluck('divisi')
            ->toArray();

        // 3. PRIORITAS UTAMA: Jika user punya pengaturan multi-divisi
        if (! empty($assignedDivisi)) {
            $visibleRoles   = $this->resolveVisibleRoles($user);
            $karyawanIdList = $this->getAssignedDivisiKaryawanIds($assignedDivisi, $entitasFilter, $visibleRoles, $dataKaryawan);

            $query->whereIn('karyawan_id', $karyawanIdList);
        }
        // 4. FALLBACK: Aturan role lama jika belum diatur di user_divisi
        elseif ($user->hasRole('user')) {
            if ($dataKaryawan) {
                $query->where('karyawan_id', $dataKaryawan->id);
            }
        }
        // elseif ($user->hasRole(['admin', 'hr'])) {
        //     $karyawanIdList = M_DataKaryawan::when(! empty($entitasFilter), function ($q) use ($entitasFilter) {
        //         $q->whereIn('entitas', $entitasFilter);
        //     })->pluck('id');

        //     $query->whereIn('karyawan_id', $karyawanIdList);
        // } elseif ($user->hasRole('branch-manager')) {
        //     if (! empty($entitasFilter)) {
        //         $karyawanIdList = M_DataKaryawan::whereIn('entitas', $entitasFilter)->pluck('id');
        //         $query->whereIn('karyawan_id', $karyawanIdList);
        //     } elseif ($dataKaryawan) {
        //         $karyawanIdList = M_DataKaryawan::where('entitas', $dataKaryawan->entitas)->pluck('id');
        //         $query->whereIn('karyawan_id', $karyawanIdList);
        //     }
        // } elseif ($user->hasRole(['spv', 'manager'])) {
        //     if ($dataKaryawan) {
        //         $divisi      = strtolower($dataKaryawan->divisi);
        //         $entitasUser = strtoupper($dataKaryawan->entitas);

        //         if ($divisi === 'noc') {
        //             $karyawanIdList = M_DataKaryawan::where('divisi', $dataKaryawan->divisi)->pluck('id');
        //         } elseif ($divisi === 'finance' && $entitasUser === 'UNR') {
        //             $karyawanIdList = M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
        //                 $q->whereRaw('UPPER(entitas) = ?', ['MC'])
        //                     ->orWhere(function ($sub) use ($dataKaryawan) {
        //                         $sub->where('divisi', $dataKaryawan->divisi)
        //                             ->where('entitas', $dataKaryawan->entitas);
        //                     });
        //             })->pluck('id');
        //         } elseif ($divisi === 'teknisi' && $entitasUser === 'UNR') {
        //             $karyawanIdList = M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
        //                 $q->whereRaw('UPPER(entitas) = ?', ['UNR'])
        //                     ->whereIn(DB::raw('UPPER(jabatan)'), ['TEKNISI'])
        //                     ->orWhere(function ($sub) use ($dataKaryawan) {
        //                         $sub->where('divisi', $dataKaryawan->divisi)
        //                             ->where('entitas', $dataKaryawan->entitas);
        //                     });
        //             })->pluck('id');
        //         } elseif ($divisi === 'sales marketing' && $entitasUser === 'UNB') {
        //             $karyawanIdList = M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
        //                 $q->whereRaw('UPPER(entitas) = ?', ['UHO'])
        //                     ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING'])
        //                     ->orWhere(function ($sub) use ($dataKaryawan) {
        //                         $sub->where('divisi', $dataKaryawan->divisi)
        //                             ->where('entitas', $dataKaryawan->entitas);
        //                     });
        //             })->pluck('id');
        //         } elseif ($divisi === 'sales marketing') {
        //             $karyawanIdList = M_DataKaryawan::whereRaw('UPPER(entitas) = ?', [$entitasUser])
        //                 ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO'])
        //                 ->pluck('id');
        //         } elseif ($divisi === 'helpdesk') {
        //             $karyawanIdList = M_DataKaryawan::whereRaw('UPPER(entitas) = ?', [$entitasUser])
        //                 ->whereIn(DB::raw('UPPER(jabatan)'), ['HELPDESK', 'TEKNISI'])
        //                 ->pluck('id');
        //         } else {
        //             $karyawanIdList = M_DataKaryawan::where('divisi', $dataKaryawan->divisi)
        //                 ->where('entitas', $dataKaryawan->entitas)
        //                 ->pluck('id');
        //         }

        //         $query->whereIn('karyawan_id', $karyawanIdList);
        //     }
        // }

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
                $q->where('tanggal', 'like', '%' . $this->search . '%')
                    ->orWhere('id', 'like', '%' . $this->search . '%');
            });
        }

        $pengajuanLembur = $query->orderBy('tanggal', 'desc')->paginate($this->perPage);

        return view('livewire.karyawan.pengajuan.pengajuan-lembur', [
            'pengajuanLembur' => $pengajuanLembur,
        ]);
    }
}

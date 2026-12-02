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

        $entitas = session('selected_entitas', 'UHO');
        $this->karyawanList = M_DataKaryawan::where('entitas', $entitas)
            ->orderBy('nama_karyawan')
            ->get();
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

    public function updateStatus($id, $status = null)
    {
        $pengajuan = M_Pengajuan::find($id);

        if (!$pengajuan) {
            return;
        }

        $user = Auth::user();
        $userRoles = $user->getRoleNames()->toArray();
        $pengajuRoles = optional(optional($pengajuan->getKaryawan)->user)
            ?->getRoleNames()
            ->toArray() ?? [];
        $entitasUser = optional($pengajuan->getKaryawan)->entitas;
        $divisi = optional($pengajuan->getKaryawan)->divisi;
        // data karyawan dari user yang lagi login (approver)
        $karyawanUser   = M_DataKaryawan::where('user_id', $user->id)->first();
        $entitasApprover = $karyawanUser->entitas ?? null;
        $divisiApprover  = $karyawanUser->divisi ?? null;

        // === SPV approval ===
        if (in_array('spv', $userRoles)) {

            // kalau pengaju entitas MC

            if ($entitasUser === 'MC') {
                if (!($entitasApprover === 'UNR' && $divisiApprover === 'Finance')) {
                    $this->dispatch('swal', params: [
                        'title' => 'Tidak Diizinkan',
                        'icon'  => 'error',
                        'text'  => 'Harus Mbak Pitra.'
                    ]);
                    return;
                }
            }

            if ($status == 1) {
                $pengajuan->approve_spv = 1;
            } elseif ($status == 2) {
                $pengajuan->approve_spv = 2;
                $pengajuan->status      = 2;
            }
            $this->dispatch('swal', params: [
                'title' => 'Status Diperbarui',
                'icon'  => 'success',
                'text'  => 'Status berhasil diperbarui.'
            ]);
        }

        if (in_array('branch-manager', $userRoles)) {
            if ($status == 1) {
                $pengajuan->approve_spv = 1;
            } elseif ($status == 2) {
                $pengajuan->approve_spv = 2;
                $pengajuan->status = 2;
            }
            $this->dispatch('swal', params: [
                'title' => 'Status Diperbarui',
                'icon'  => 'success',
                'text'  => 'Status berhasil diperbarui.'
            ]);
        }

        // === HR approval ===
        if ($user->hasRole('hr')) {

            // Jika pengaju dari divisi HR → langsung approve HR & SPV
            if ($divisi === 'HR') {
                if ($status == 1) {
                    $pengajuan->approve_hr  = 1;
                    $pengajuan->approve_spv = 1;
                    $pengajuan->status      = 1;
                    $this->dispatch('swal', params: [
                        'title' => 'Status Diperbarui',
                        'icon'  => 'success',
                        'text'  => 'Status dan jadwal berhasil diperbarui.'
                    ]);
                } elseif ($status == 2) {
                    $pengajuan->approve_hr  = 2;
                    $pengajuan->approve_spv = 2;
                    $pengajuan->status      = 2;
                    $this->dispatch('swal', params: [
                        'title' => 'Pengajuan Rejected',
                        'icon'  => 'error',
                        'text'  => 'Berhasil menolak pengajuan ini.'
                    ]);
                }
            }
            // Jika pengaju adalah SPV → HR boleh langsung approve
            elseif (in_array('spv', $pengajuRoles)) {
                if ($status == 1) {
                    $pengajuan->approve_hr = 1;
                    $pengajuan->status     = 1;
                    $this->dispatch('swal', params: [
                        'title' => 'Status Diperbarui',
                        'icon'  => 'success',
                        'text'  => 'Status dan jadwal berhasil diperbarui.'
                    ]);
                } elseif ($status == 2) {
                    $pengajuan->approve_hr = 2;
                    $pengajuan->status     = 2;
                    $this->dispatch('swal', params: [
                        'title' => 'Pengajuan Rejected',
                        'icon'  => 'error',
                        'text'  => 'Berhasil Menolak Pengajuan ini.'
                    ]);
                }
            } elseif (in_array('branch-manager', $pengajuRoles)) {
                // hanya HR yang boleh approve
                if ($status == 1) {
                    $pengajuan->approve_hr = 1;
                    $pengajuan->status     = 1;
                    $this->dispatch('swal', params: [
                        'title' => 'Status Diperbarui',
                        'icon'  => 'success',
                        'text'  => 'Status dan jadwal berhasil diperbarui.'
                    ]);
                } elseif ($status == 2) {
                    $pengajuan->approve_hr = 2;
                    $pengajuan->status     = 2;

                    $this->dispatch('swal', params: [
                        'title' => 'Pengajuan Ditolak',
                        'icon'  => 'error',
                        'text'  => 'Berhasil menolak pengajuan.'
                    ]);
                }
            } elseif ($entitasUser === 'FIZNA') {
                if ($status == 1) {
                    $pengajuan->approve_hr = 1;
                    $pengajuan->status     = 1;
                    $this->dispatch('swal', params: [
                        'title' => 'Status Diperbarui',
                        'icon'  => 'success',
                        'text'  => 'Status dan jadwal berhasil diperbarui.'
                    ]);
                } elseif ($status == 2) {
                    $pengajuan->approve_hr = 2;
                    $pengajuan->status     = 2;
                    $this->dispatch('swal', params: [
                        'title' => 'Pengajuan Rejected',
                        'icon'  => 'error',
                        'text'  => 'Berhasil Menolak Pengajuan ini.'
                    ]);
                }
            }
            // Jika bukan kasus di atas → ikuti flow SPV dulu
            else {

                if ($pengajuan->approve_spv == 1) {
                    if ($status == 1) {
                        $pengajuan->approve_hr = 1;
                        $pengajuan->status     = 1;
                        $this->dispatch('swal', params: [
                            'title' => 'Status Diperbarui',
                            'icon'  => 'success',
                            'text'  => 'Status dan jadwal berhasil diperbarui.'
                        ]);
                    } elseif ($status == 2) {
                        $pengajuan->approve_hr = 2;
                        $pengajuan->status     = 2;
                        $this->dispatch('swal', params: [
                            'title' => 'Pengajuan Rejected',
                            'icon'  => 'error',
                            'text'  => 'Berhasil Menolak Pengajuan ini.'
                        ]);
                    }
                } elseif ($pengajuan->approve_spv == 2) {
                    $pengajuan->status = 2;
                    $this->dispatch('swal', params: [
                        'title' => 'Gagal Menyimpan',
                        'icon'  => 'error',
                        'text'  => 'SPV sudah menolak pengajuan ini.'
                    ]);
                    return;
                } else {
                    $this->dispatch('swal', params: [
                        'title' => 'Gagal Menyimpan',
                        'icon'  => 'error',
                        'text'  => 'Pengajuan belum disetujui oleh SPV.'
                    ]);
                    return;
                }
            }
        }


        // === Admin approval ===
        if (in_array('admin', $userRoles)) {
            if (!array_intersect(['hr', 'admin', 'user'], $pengajuRoles)) {
                $this->dispatch('swal', params: [
                    'title' => 'Tidak Diizinkan',
                    'icon'  => 'error',
                    'text'  => 'Admin hanya bisa menyetujui pengajuan dari HR.'
                ]);
                return;
            }

            if ($status == 1) {
                $pengajuan->approve_admin = 1;
                $pengajuan->status = 1;
            } elseif ($status == 2) {
                $pengajuan->approve_admin = 2;
                $pengajuan->status = 2;
            }
        }

        // Final status kalau SPV & HR sudah approve
        if ($pengajuan->approve_spv == 1 && $pengajuan->approve_hr == 1) {
            $pengajuan->status = 1;
        }

        $pengajuan->save();

        // === Update jadwal kalau status = 1 ===
        if ($pengajuan->status == 1) {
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

                $jadwalBaru = new M_Jadwal([
                    'karyawan_id' => $pengajuan->karyawan_id,
                    'bulan_tahun' => $bulanTahun,
                    $hari         => $pengajuan->shift_id,
                ]);
                $jadwalBaru->save();
            }
        }

        // $this->dispatch('swal', params: [
        //     'title' => 'Status Diperbarui',
        //     'icon'  => 'success',
        //     'text'  => 'Status dan jadwal berhasil diperbarui.'
        // ]);

        $this->dispatch('refresh');
    }

    public function render()
    {
        $query = M_Pengajuan::with(['getKaryawan', 'getShift']);
        $user = Auth::user();
        $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
        $entitas = session('selected_entitas', 'UHO');

        if ($user->hasRole('user')) {
            $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
            if ($dataKaryawan) {
                $query->where('karyawan_id', $dataKaryawan->id);
            }
        } elseif ($user->hasRole('admin')) {
            $karyawanIdList = M_DataKaryawan::where('entitas', $entitas)->pluck('id');
            $query->whereIn('karyawan_id', $karyawanIdList);
        } elseif ($user->hasRole(['spv', 'manager'])) {
            $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
            if ($dataKaryawan) {

                $divisi  = strtolower($dataKaryawan->divisi);
                $entitas = strtoupper($dataKaryawan->entitas);
                $jabatan = strtoupper($dataKaryawan->jabatan);
                // dd($divisi, $entitas, $jabatan);

                if ($divisi === 'noc') {
                    // Divisi NOC → tidak pakai entitas
                    $karyawanIdList = M_DataKaryawan::where('divisi', $dataKaryawan->divisi)
                        ->pluck('id');
                } elseif ($divisi === 'finance' && $entitas === 'UNR') {
                    $karyawanIdList = M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
                        // 1. Semua karyawan entitas MC
                        $q->whereRaw('UPPER(entitas) = ?', ['MC'])

                            // 2. Divisi & entitas sendiri
                            ->orWhere(function ($sub) use ($dataKaryawan) {
                                $sub->where('divisi', $dataKaryawan->divisi)
                                    ->where('entitas', $dataKaryawan->entitas);
                            });
                    })->pluck('id');
                } elseif ($divisi === 'teknisi' && $entitas === 'UNR') {
                    $karyawanIdList = M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
                        // 1. Semua karyawan entitas MC
                        $q->whereRaw('UPPER(entitas) = ?', ['UNR'])
                            ->whereIn(DB::raw('UPPER(jabatan)'), ['TEKNISI'])

                            // 2. Divisi & entitas sendiri
                            ->orWhere(function ($sub) use ($dataKaryawan) {
                                $sub->where('divisi', $dataKaryawan->divisi)
                                    ->where('entitas', $dataKaryawan->entitas);
                            });
                    })->pluck('id');
                } elseif ($divisi === 'sales marketing' && $entitas === 'UNB') {

                    $karyawanIdList = M_DataKaryawan::where(function ($q) use ($dataKaryawan) {
                        $q->whereRaw('UPPER(entitas) = ?', ['UHO'])
                            ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING'])
                            ->orWhere(function ($sub) use ($dataKaryawan) {
                                $sub->where('divisi', $dataKaryawan->divisi)
                                    ->where('entitas', $dataKaryawan->entitas);
                            });
                    })->pluck('id');
                } elseif ($divisi === 'sales marketing') {

                    $karyawanIdList = M_DataKaryawan::whereRaw(
                        'UPPER(entitas) = ?',
                        [$entitas]
                    )
                        ->whereIn(DB::raw('UPPER(jabatan)'), ['SALES MARKETING', 'GO'])
                        ->pluck('id');
                } elseif ($divisi === 'helpdesk') {

                    $karyawanIdList = M_DataKaryawan::whereRaw(
                        'UPPER(entitas) = ?',
                        [$entitas]
                    )
                        ->whereIn(DB::raw('UPPER(jabatan)'), ['Helpdesk', 'Teknisi'])
                        ->pluck('id');
                } else {
                    $karyawanIdList = M_DataKaryawan::where('divisi', $dataKaryawan->divisi)
                        ->where('entitas', $dataKaryawan->entitas)
                        ->pluck('id');
                }

                $query->whereIn('karyawan_id', $karyawanIdList);
            }

            // HR → semua karyawan semua entitas
        } elseif ($user->hasRole('hr')) {
            $karyawanIdList = M_DataKaryawan::where('entitas', $entitas)->pluck('id');
            $query->whereIn('karyawan_id', $karyawanIdList);
        } elseif ($user->hasRole('branch-manager')) {
            $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
            $karyawanIdList = M_DataKaryawan::where('entitas', $dataKaryawan->entitas)
                ->pluck('id');
            $query->whereIn('karyawan_id', $karyawanIdList);
            // dd($entitas);
        }

        $query->when($this->selectedKaryawan, function ($query) {
            $query->where('karyawan_id', $this->selectedKaryawan);
        });

        // Filter Status
        if (in_array($this->filterPengajuan, ['0', '1', '2'], true)) {
            $query->where('status', (int) $this->filterPengajuan);
        }

        if (!empty($this->filterBulan)) {
            $year  = Carbon::parse($this->filterBulan)->year;
            $month = Carbon::parse($this->filterBulan)->month;
        } else {
            $year  = now()->year;
            $month = now()->month;
        }

        // resolve cutoff 26–25
        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        $cutoffStart = $cutoff['start'];
        $cutoffEnd   = $cutoff['end'];

        // Filter Bulan
        $query->whereBetween('tanggal', [
            $cutoffStart->toDateTimeString(),
            $cutoffEnd->toDateTimeString(),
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

<?php

namespace App\Livewire\Karyawan;

use Carbon\Carbon;
use Livewire\Component;
use App\Models\M_Jadwal;
use App\Models\M_Presensi;
use App\Models\M_DataKaryawan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use App\Livewire\Forms\TambahDataKaryawanForm;
use App\Traits\CutoffPayrollTrait;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class JadwalShift extends Component
{
    use CutoffPayrollTrait;
    use WithPagination, WithoutUrlPagination;
    protected $paginationTheme = 'bootstrap';
    public TambahDataKaryawanForm $form;

    public $selectedTemplateId;
    public $bulan_tahun;
    public $filterBulan;
    public $kalender = [];
    public $selectedKaryawan;
    public $namaKaryawan;
    public $karyawans;
    public $users;
    public $filterJadwals = [];
    public $filterKaryawan;

    protected $listeners = ['refreshTable' => 'refresh',  'jadwalAdded' => 'onJadwalAdded', 'jadwalUpdated' => 'onJadwalUpdated'];

    public function mount()
    {
        $this->bulan_tahun = now()->format('Y-m');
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

        $this->karyawans = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->when($karyawanIds !== null, function ($q) use ($karyawanIds) {
                $q->whereIn('id', $karyawanIds);
            })
            ->orderBy('nama_karyawan')
            ->get();

        $this->applyFilters();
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

    private function getAccessibleKaryawanIds($user, $dataKaryawan)
    {
        $entitasFilter = $this->resolveEntitasFilter($user);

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
                ->where(function ($query) use ($assignedDivisi, $dataKaryawan) {
                    $query->whereIn('divisi', $assignedDivisi)
                        // Tetap tampilkan jadwal milik user itu sendiri jika sesuai branch aktif
                        ->when($dataKaryawan, function ($q) use ($dataKaryawan) {
                            $q->orWhere('id', $dataKaryawan->id);
                        });
                })
                ->pluck('id');
        }

        // 4. FALLBACK: Jika belum diatur di user_divisi
        if ($user->hasRole('user')) {
            return $dataKaryawan ? collect([$dataKaryawan->id]) : collect();
        }

        if (! empty($entitasFilter)) {
            return M_DataKaryawan::whereIn('entitas', $entitasFilter)->pluck('id');
        }

        return null;
    }

    public function onJadwalAdded()
    {
        $this->applyFilters();
    }
    public function onJadwalUpdated()
    {
        $this->applyFilters();
    }

    public function showAdd()
    {
        $this->form->reset();
        $this->dispatch('modalTambahJadwal', action: 'show');
    }

    public function showEdit($id)
    {
        $jadwal = M_Jadwal::findOrFail(Crypt::decrypt($id));

        $this->selectedKaryawan = $jadwal->karyawan_id;
        $this->namaKaryawan = M_DataKaryawan::find($this->selectedKaryawan)?->nama_karyawan ?? '';

        $carbon = Carbon::parse($jadwal->bulan_tahun);
        $year  = $carbon->year;
        $month = $carbon->month;

        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        $start = $cutoff['start']->copy();
        $end   = $cutoff['end']->copy();

        $this->bulan_tahun = $cutoff['bulanTahun'];

        $currentMonth  = $carbon->format('Y-m');
        $previousMonth = $carbon->copy()->subMonth()->format('Y-m');

        $jadwalCurrent = M_Jadwal::where('bulan_tahun', $currentMonth)
            ->where('karyawan_id', $this->selectedKaryawan)
            ->first();

        $jadwalPrevious = M_Jadwal::where('bulan_tahun', $previousMonth)
            ->where('karyawan_id', $this->selectedKaryawan)
            ->first();

        $this->kalender = [];

        $currentDate = $start->copy();

        while ($currentDate <= $end) {

            $tanggal = $currentDate->format('Y-m-d');
            $day     = $currentDate->day;

            if ($currentDate->format('Y-m') === $currentMonth) {
                $this->kalender[$tanggal] =
                    $jadwalCurrent?->{'d' . $day} ?? null;
            } else {
                $this->kalender[$tanggal] =
                    $jadwalPrevious?->{'d' . $day} ?? null;
            }

            $currentDate->addDay();
        }
        $this->dispatch('loadData', [
            'id'           => $jadwal->id,
            'bulan_tahun'  => $this->bulan_tahun,
            'karyawan_id'  => $this->selectedKaryawan,
            'kalender'     => $this->kalender,
        ])->to(ModalJadwalShift::class);

        $this->dispatch('modalEditJadwal', action: 'show');
    }

    public function showDetail($id)
    {
        $jadwal = M_Jadwal::findOrFail(Crypt::decrypt($id));

        $this->selectedKaryawan = $jadwal->karyawan_id;

        $carbon = Carbon::parse($jadwal->bulan_tahun);
        $year  = $carbon->year;
        $month = $carbon->month;

        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        $startDate = $cutoff['start']->copy()->startOfDay();
        $endDate   = $cutoff['end']->copy()->startOfDay();

        $this->bulan_tahun = $cutoff['bulanTahun'];

        $currentMonth  = $carbon->format('Y-m');
        $previousMonth = $carbon->copy()->subMonth()->format('Y-m');

        $jadwalCurrent = M_Jadwal::where('bulan_tahun', $currentMonth)
            ->where('karyawan_id', $this->selectedKaryawan)
            ->first();

        $jadwalPrevious = M_Jadwal::where('bulan_tahun', $previousMonth)
            ->where('karyawan_id', $this->selectedKaryawan)
            ->first();

        $this->kalender = [];
        $izin = 0;
        $cuti = 0;

        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {

            $tanggal = $currentDate->format('Y-m-d');
            $day     = $currentDate->day;

            if ($currentDate->format('Y-m') === $currentMonth) {
                $shiftId = $jadwalCurrent?->{'d' . $day} ?? null;
            } else {
                $shiftId = $jadwalPrevious?->{'d' . $day} ?? null;
            }

            $this->kalender[$tanggal] = $shiftId;

            if ($shiftId == 3) $izin++;
            if ($shiftId == 2) $cuti++;

            $currentDate->addDay();
        }

        $presensi = M_Presensi::where('user_id', $this->selectedKaryawan)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->get();

        $presensiHadir = [];

        foreach ($presensi as $p) {
            $tanggal = Carbon::parse($p->tanggal)->format('Y-m-d');
            $presensiHadir[$tanggal] = $p->status;
        }

        $this->dispatch('detail-data', [
            'karyawan_id' => $this->selectedKaryawan,
            'kalender' => $this->kalender,
            'presensiHadir' => $presensiHadir,
            'bulan_tahun' => $this->bulan_tahun,
            'rekap' => [
                'izin'       => $izin,
                'cuti'       => $cuti,
                'terlambat'  => $presensi->where('status', 1)->count(),
                'kehadiran'  => $presensi->count(),
            ],
        ])->to(ModalJadwalShift::class);

        $this->dispatch('modalDetailJadwal', action: 'show');
    }

    public function showLog($id)
    {
        $jadwal = M_Jadwal::findOrFail(Crypt::decrypt($id));

        $this->dispatch('loadLogData', [
            'karyawan_id' => $jadwal->karyawan_id,
            'bulan_tahun' => $jadwal->bulan_tahun,
        ])->to(ModalJadwalShift::class);

        $this->dispatch('modalLogJadwal', action: 'show');
    }

    public function showLogAll()
    {
        $user         = Auth::user();
        $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
        $karyawanIds  = $this->getAccessibleKaryawanIds($user, $dataKaryawan);

        $this->dispatch('loadLogData', [
            'karyawan_id'             => $this->filterKaryawan ?: null,
            'bulan_tahun'             => $this->filterBulan ?: null,
            'accessible_karyawan_ids' => $karyawanIds?->values()->toArray(),
        ])->to(ModalJadwalShift::class);

        $this->dispatch('modalLogJadwal', action: 'show');
    }

    public function delete($id)
    {
        $jadwal = M_Jadwal::findOrFail(Crypt::decrypt($id));
        // dd($jadwal);
        $jadwal->delete();
        $this->dispatch('modal-confirm-delete', action: 'hide');
    }

    public function updatedFilterBulan()
    {
        $this->applyFilters();
    }

    public function filterByKaryawan($karyawanId)
    {
        $this->filterKaryawan = $karyawanId ?: null;
        $this->applyFilters();
    }

    public function applyFilters()
    {
        $this->resetPage();
    }

    public function render()
    {
        $query        = M_Jadwal::with('getKaryawan');
        $user         = Auth::user();
        $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();

        if (! empty($this->filterKaryawan)) {
            $query->where('karyawan_id', $this->filterKaryawan);
        }

        if (! empty($this->filterBulan)) {
            $query->where('bulan_tahun', 'like', $this->filterBulan . '%');
        }

        $karyawanIds = $this->getAccessibleKaryawanIds($user, $dataKaryawan);

        if ($karyawanIds !== null) {
            $query->whereIn('karyawan_id', $karyawanIds);
        } else {
            $query->whereHas('getKaryawan');
        }

        $jadwals = $query->paginate(25);
        return view('livewire.karyawan.jadwal-shift', [
            'jadwals' => $jadwals,
        ]);
    }
}

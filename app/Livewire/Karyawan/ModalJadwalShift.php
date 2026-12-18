<?php

namespace App\Livewire\Karyawan;

use Carbon\Carbon;
use App\Models\User;
use Livewire\Component;
use App\Models\M_Jadwal;
use App\Models\M_JadwalLog;
use App\Models\M_Presensi;
use App\Models\M_JadwalShift;
use App\Models\M_DataKaryawan;
use App\Models\M_TemplateWeek;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use App\Services\IndonesiaHolidayService;
use App\Traits\CutoffPayrollTrait;
use Livewire\Attributes\On;

class ModalJadwalShift extends Component
{
    use CutoffPayrollTrait;
    public $holidays = [];
    public $karyawans = [];
    public $users;
    public $jadwalShifts;
    public $templateWeeks;
    public $bulan;
    public $bulan_tahun;
    public $selectedKaryawan;
    public $jadwal_id;
    public $namaKaryawan;

    public $selectedTemplateId;
    public $kalender = []; // format: ['minggu' => '', 'senin' => '', dst]
    public $kalenderVersion = 0;
    public $rekap = [];
    public $presensiHadir = [];
    public $jadwalLogs = [];
    public $logContextLabel = '';

    // public $userId;

    protected $listeners = ['setKaryawan', 'bulanChanged' => 'setBulan'];

    public function getBulanTahunProperty()
    {
        $carbon = Carbon::parse($this->bulan_tahun);

        return [
            'bulan' => (int) $carbon->format('m'),
            'tahun' => (int) $carbon->format('Y'),
        ];
    }

    public function setBulan($value)
    {
        $this->bulan = $value;
    }

    public function updatedBulanTahun(IndonesiaHolidayService $holidayService)
    {
        $this->loadAvailableKaryawans();
        $this->holidays = $holidayService->getHolidaysByMonth($this->bulan_tahun);
        $this->selectedKaryawan = null;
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
                        // Tetap tampilkan karyawan milik user itu sendiri jika sesuai branch aktif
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

    private function loadAvailableKaryawans(): void
    {
        $user         = Auth::user();
        $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
        $karyawanIds  = $this->getAccessibleKaryawanIds($user, $dataKaryawan);

        // Ambil ID karyawan yang sudah punya jadwal di bulan-tahun tersebut
        $jadwalId = M_Jadwal::where('bulan_tahun', $this->bulan_tahun)
            ->pluck('karyawan_id')
            ->toArray();

        $this->karyawans = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->when(! empty($jadwalId), function ($q) use ($jadwalId) {
                $q->whereNotIn('id', $jadwalId);
            })
            ->when($karyawanIds !== null, function ($q) use ($karyawanIds) {
                $q->whereIn('id', $karyawanIds);
            })
            ->orderBy('nama_karyawan')
            ->get();
    }


    public function fillCalendarFromTemplate()
    {
        if (empty($this->selectedTemplateId)) {
            $this->kalender = [];
            return;
        }

        $template = M_TemplateWeek::find($this->selectedTemplateId);
        if (!$template) return;

        if (!$this->bulan_tahun) {
            $this->bulan_tahun = now()->format('Y-m');
        }

        $carbon = Carbon::parse($this->bulan_tahun);
        $year  = $carbon->year;
        $month = $carbon->month;

        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        $startDate = $cutoff['start']->copy()->startOfDay();
        $endDate   = $cutoff['end']->copy()->startOfDay();

        $this->kalender = [];

        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {

            $tanggalFull = $currentDate->format('Y-m-d');
            $namaHari = strtolower($currentDate->locale('id')->isoFormat('dddd'));

            // pastikan nama kolom template cocok
            if (isset($template->{$namaHari})) {
                $this->kalender[$tanggalFull] = $template->{$namaHari};
            } else {
                $this->kalender[$tanggalFull] = null;
            }

            $currentDate->addDay();
        }

        $this->kalenderVersion++;
    }

    private function normalizeShiftId($value): ?int
    {
        return ($value === '' || $value === null) ? null : (int) $value;
    }

    private function saveJadwalWithLog(string $action): void
    {
        $carbon = Carbon::parse($this->bulan_tahun);
        $year   = $carbon->year;
        $month  = $carbon->month;

        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        $startDate = $cutoff['start']->copy()->startOfDay();
        $endDate   = $cutoff['end']->copy()->startOfDay();

        $currentMonth  = $carbon->format('Y-m');
        $previousMonth = $carbon->copy()->subMonth()->format('Y-m');

        $oldCurrent = M_Jadwal::where('bulan_tahun', $currentMonth)
            ->where('karyawan_id', $this->selectedKaryawan)
            ->first();

        $oldPrevious = M_Jadwal::where('bulan_tahun', $previousMonth)
            ->where('karyawan_id', $this->selectedKaryawan)
            ->first();

        $user     = Auth::user();
        $userName = $user?->name;

        $dataCurrent  = ['updated_by' => $userName];
        $dataPrevious = ['updated_by' => $userName];
        $changes      = [];

        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {
            $tanggal  = $currentDate->format('Y-m-d');
            $day      = $currentDate->day;
            $newShift = $this->normalizeShiftId($this->kalender[$tanggal] ?? null);

            if ($currentDate->format('Y-m') === $currentMonth) {
                $dataCurrent["d{$day}"] = $newShift;
                $oldShift = $this->normalizeShiftId($oldCurrent?->{"d{$day}"});
            } else {
                $dataPrevious["d{$day}"] = $newShift;
                $oldShift = $this->normalizeShiftId($oldPrevious?->{"d{$day}"});
            }

            if ($oldShift !== $newShift) {
                $changes[] = [
                    'tanggal'      => $tanggal,
                    'old_shift_id' => $oldShift,
                    'new_shift_id' => $newShift,
                ];
            }

            $currentDate->addDay();
        }

        DB::transaction(function () use ($currentMonth, $previousMonth, $dataCurrent, $dataPrevious, $action, $changes, $user, $userName) {
            M_Jadwal::updateOrCreate(
                [
                    'bulan_tahun' => $currentMonth,
                    'karyawan_id' => $this->selectedKaryawan,
                ],
                $dataCurrent
            );

            M_Jadwal::updateOrCreate(
                [
                    'bulan_tahun' => $previousMonth,
                    'karyawan_id' => $this->selectedKaryawan,
                ],
                $dataPrevious
            );

            if ($action === 'created' || ! empty($changes)) {
                M_JadwalLog::create([
                    'karyawan_id' => $this->selectedKaryawan,
                    'bulan_tahun' => $currentMonth,
                    'action'      => $action,
                    'changes'     => $changes,
                    'updated_by'  => $userName,
                    'user_id'     => $user?->id,
                ]);
            }
        });
    }

    public function store()
    {
        if (!$this->bulan_tahun || !$this->selectedKaryawan) return;

        $this->saveJadwalWithLog('created');

        // Reset
        $this->reset(['bulan_tahun', 'selectedKaryawan', 'kalender', 'selectedTemplateId']);

        $this->dispatch('swal', params: [
            'title' => 'Data Saved',
            'icon' => 'success',
            'text' => 'Data has been saved successfully'
        ]);

        $this->dispatch('modalTambahJadwal', action: 'hide');
        $this->dispatch('refresh');
        $this->dispatch('jadwalAdded');
    }

    #[On('loadData')]
    public function loadData($data)
    {
        $this->jadwal_id        = $data['id'] ?? null;
        $this->bulan_tahun      = $data['bulan_tahun'] ?? null;
        $this->selectedKaryawan = $data['karyawan_id'] ?? null;
        $this->namaKaryawan     = M_DataKaryawan::find($this->selectedKaryawan)?->nama_karyawan ?? '';
        $this->kalender         = $data['kalender'] ?? [];
    }

    #[On('loadLogData')]
    public function loadLogData($data = [])
    {
        $karyawanId            = $data['karyawan_id'] ?? null;
        $bulanTahun            = $data['bulan_tahun'] ?? null;
        $accessibleKaryawanIds = $data['accessible_karyawan_ids'] ?? null;

        $shiftMap = collect($this->jadwalShifts)->pluck('nama_shift', 'id');

        $logs = M_JadwalLog::with('getKaryawan')
            ->when($karyawanId, fn ($q) => $q->where('karyawan_id', $karyawanId))
            ->when(! $karyawanId && is_array($accessibleKaryawanIds), fn ($q) => $q->whereIn('karyawan_id', $accessibleKaryawanIds))
            ->when($bulanTahun, fn ($q) => $q->where('bulan_tahun', $bulanTahun))
            ->latest('id')
            ->limit(100)
            ->get();

        $formatShift = function ($shiftId) use ($shiftMap): string {
            if ($shiftId === null || $shiftId === '') {
                return 'Kosong';
            }

            return $shiftMap[$shiftId] ?? ('Shift #' . $shiftId);
        };

        $this->jadwalLogs = $logs->map(function ($log) use ($formatShift) {
            $changes = collect($log->changes ?? [])->map(function ($item) use ($formatShift) {
                return [
                    'tanggal'        => $item['tanggal'] ?? '-',
                    'old_shift_name' => $formatShift($item['old_shift_id'] ?? null),
                    'new_shift_name' => $formatShift($item['new_shift_id'] ?? null),
                ];
            })->values()->toArray();

            return [
                'id'            => $log->id,
                'karyawan_nama' => $log->getKaryawan?->nama_karyawan ?? '-',
                'bulan_tahun'   => $log->bulan_tahun,
                'action'        => $log->action,
                'updated_by'    => $log->updated_by ?? '-',
                'created_at'    => $log->created_at?->format('d/m/Y H:i') ?? '-',
                'changes'       => $changes,
            ];
        })->toArray();

        $namaKaryawan = $karyawanId
            ? (M_DataKaryawan::find($karyawanId)?->nama_karyawan ?? 'Karyawan')
            : null;

        if ($namaKaryawan && $bulanTahun) {
            $this->logContextLabel = "{$namaKaryawan} ({$bulanTahun})";
        } elseif ($namaKaryawan) {
            $this->logContextLabel = $namaKaryawan;
        } elseif ($bulanTahun) {
            $this->logContextLabel = "Periode {$bulanTahun}";
        } else {
            $this->logContextLabel = 'Semua Jadwal';
        }
    }

    #[On('detail-data')]
    public function loadDetail($data)
    {
        $this->presensiHadir = $data['presensiHadir'] ?? [];
        $this->rekap         = $data['rekap'] ?? [];
        $this->jadwal_id     = $data['id'] ?? null;
        $this->bulan_tahun   = $data['bulan_tahun'] ?? null;
        $this->selectedKaryawan = $data['karyawan_id'] ?? null;
        $this->namaKaryawan = $this->selectedKaryawan
            ? M_DataKaryawan::find($this->selectedKaryawan)?->nama_karyawan
            : null;
        // dd($this->bulan_tahun);

        $this->kalender = $data['kalender'] ?? [];
        $this->loadRekap($this->selectedKaryawan);
        // dd($this->kalender);
        $this->dispatch('$refresh');
    }

    private function getEffectiveDay($id)
    {
        $karyawan = M_DataKaryawan::findOrFail($id);

        if (strtolower(trim($karyawan->level)) === 'spv') {
            return 26;
        }

        return in_array(
            strtolower(trim($karyawan->jabatan)),
            ['teknisi', 'helpdesk']
        ) ? 22 : 26;
    }

    public function loadRekap($id)
    {
        $carbon = Carbon::parse($this->bulan_tahun);

        $cutoff = $this->getCutoff2625(
            $carbon->year,
            $carbon->month
        );

        $bulanAwal  = $cutoff['start']->format('Y-m');
        $bulanAkhir = $cutoff['end']->format('Y-m');

        $jadwalList = M_Jadwal::where('karyawan_id', $id)
            ->whereIn('bulan_tahun', [$bulanAwal, $bulanAkhir])
            ->get()
            ->keyBy('bulan_tahun');

        $izin = 0;
        $cuti = 0;
        $izinSetengahHari = 0;
        $izinSetengahHariPagi = 0;
        $izinSetengahHariSiang = 0;
        $konterIzinSetengahHariPagi = 0;

        $tanggal = $cutoff['start']->copy();

        while ($tanggal->lte($cutoff['end'])) {

            $bulanTahun = $tanggal->format('Y-m');
            $hari       = $tanggal->day;

            $jadwal = $jadwalList[$bulanTahun] ?? null;

            if (!$jadwal) {
                $tanggal->addDay();
                continue;
            }

            $kode = $jadwal->{'d' . $hari} ?? null;

            if ($kode == 3) {
                $izin++;
            } elseif ($kode == 2) {
                $cuti++;
            } elseif ($kode == 8) {
                $izinSetengahHari++;
            } elseif ($kode == 22) {
                $izinSetengahHariPagi++;
            } elseif ($kode == 23) {
                $izinSetengahHariSiang++;
            } elseif ($kode == 29) {
                $konterIzinSetengahHariPagi++;
            }

            $tanggal->addDay();
        }

        $presensi = M_Presensi::where('user_id', $id)
            ->whereBetween('tanggal', [
                $cutoff['start']->toDateString(),
                $cutoff['end']->toDateString(),
            ])
            ->get();

        $effectiveDay = $this->getEffectiveDay($id);

        $this->rekap['izin'] = $izin
            + ($izinSetengahHari * 0.5)
            + ($izinSetengahHariPagi * 0.5)
            + ($izinSetengahHariSiang * 0.5)
            + ($konterIzinSetengahHariPagi * 0.5);

        $this->rekap['cuti'] = $cuti;
        $this->rekap['terlambat'] = $presensi->where('status', 1)->count();

        $this->rekap['kehadiran'] = max(
            0,
            $effectiveDay
                - $izin
                - $cuti
                - ($izinSetengahHari * 0.5)
                - ($izinSetengahHariPagi * 0.5)
                - ($izinSetengahHariSiang * 0.5)
                - ($konterIzinSetengahHariPagi * 0.5)
        );
    }

    public function saveEdit()
    {
        if (!$this->bulan_tahun || !$this->selectedKaryawan) return;

        $this->saveJadwalWithLog('updated');

        $this->dispatch('swal', params: [
            'title' => 'Data Updated',
            'icon' => 'success',
            'text' => 'Data has been updated successfully'
        ]);

        $this->dispatch('modalEditJadwal', action: 'hide');
        $this->dispatch('refresh');
        $this->dispatch('jdawalUpdated');
    }

    public function delete($id)
    {
        $jadwal = M_Jadwal::find(Crypt::decrypt($id));
        if (! $jadwal) {
            return;
        }

        $user     = Auth::user();
        $userName = $user?->name;

        $monthStart  = Carbon::createFromFormat('Y-m', $jadwal->bulan_tahun)->startOfMonth();
        $daysInMonth = $monthStart->daysInMonth;
        $changes     = [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $oldShift = $this->normalizeShiftId($jadwal->{"d{$day}"});
            if ($oldShift !== null) {
                $changes[] = [
                    'tanggal'      => $monthStart->copy()->day($day)->format('Y-m-d'),
                    'old_shift_id' => $oldShift,
                    'new_shift_id' => null,
                ];
            }
        }

        DB::transaction(function () use ($jadwal, $changes, $user, $userName) {
            $jadwal->updated_by = $userName;
            $jadwal->save();
            $jadwal->delete();

            M_JadwalLog::create([
                'karyawan_id' => $jadwal->karyawan_id,
                'bulan_tahun' => $jadwal->bulan_tahun,
                'action'      => 'deleted',
                'changes'     => $changes,
                'updated_by'  => $userName,
                'user_id'     => $user?->id,
            ]);
        });

        $this->dispatch('swal', params: [
            'title' => 'Data Deleted',
            'icon' => 'success',
            'text' => 'Data has been deleted successfully'
        ]);
        $this->dispatch('modal-confirm-delete', action: 'show');
        $this->dispatch('refresh');
    }

    public function mount(IndonesiaHolidayService $holidayService)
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
        $this->bulan_tahun = sprintf('%04d-%02d', $year, $month);
        $this->loadAvailableKaryawans();

        $this->holidays = $holidayService->getHolidaysByMonth($this->bulan_tahun);

        $this->jadwalShifts = M_JadwalShift::orderBy('nama_shift')->get();
        $this->templateWeeks = M_TemplateWeek::orderBy('nama_template')->get();
    }

    public function render()
    {
        if (empty($this->kalender)) {
            return view('livewire.karyawan.modal-jadwal-shift', [
                'jumlahBaris' => 0,
                'hariPertama' => 0,
                'totalHari'   => 0,
                'startDate'   => null,
                'endDate'     => null,
            ]);
        }

        $dates = collect(array_keys($this->kalender))->sort()->values();

        $startDate = \Carbon\Carbon::parse($dates->first());
        $endDate   = \Carbon\Carbon::parse($dates->last());

        $totalHari = $dates->count();
        $hariPertama = $startDate->dayOfWeek;
        $totalCell   = $hariPertama + $totalHari;
        $jumlahBaris = ceil($totalCell / 7);

        return view('livewire.karyawan.modal-jadwal-shift', [
            'jumlahBaris' => $jumlahBaris,
            'hariPertama' => $hariPertama,
            'totalHari'   => $totalHari,
            'startDate'   => $startDate,
            'endDate'     => $endDate,
        ]);
    }
}

<?php

namespace App\Livewire;

use Carbon\Carbon;
use Livewire\Component;
use App\Models\M_Entitas;
use App\Models\PayrollModel;
use Livewire\WithPagination;
use App\Exports\PayrollExport;
use App\Models\M_DataKaryawan;
use App\Models\JenisPotonganModel;
use App\Models\JenisTunjanganModel;
use App\Services\PayrollService;
use App\Traits\CutoffPayrollTrait;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithoutUrlPagination;

class Payroll extends Component
{
    use WithPagination, WithoutUrlPagination;
    protected $paginationTheme = 'bootstrap';

    protected $queryString = [
        'page1' => ['except' => 1],
        'page2' => ['except' => 1],
    ];

    public $search = '';
    public $selectedYear;
    public $selectedMonth;
    public $selectedStatus;
    public $selectedKaryawan = '';
    public $karyawanList = '';
    public $periode;
    public $perPage = 10;
    public $payrollIdToDelete;
    public $startDate;
    public $endDate;
    public $currentEntitas;

    public $payroll_id, $no_slip, $karyawan_id, $bulan_tahun, $nip_karyawan, $divisi, $nama_karyawan, $jabatan, $jml_psb, $insentif;
    public $gaji_pokok, $tunjangan = [], $potongan = [], $total_gaji, $tunjangan_jabatan, $lembur_nominal, $izin_nominal, $terlambat_nominal, $kebudayaan, $transport, $uang_makan, $fee_sharing;
    public $terlambat, $izin, $cuti, $kehadiran, $lembur;
    public $jenis_tunjangan, $jenis_potongan;
    public $persentase_bpjs = 1;
    public $bpjs_nominal = 0;

    public $persentase_bpjs_jht = 2;
    public $bpjs_jht_nominal = 0;

    public $jumlahBelumPunyaSlip;
    public $jumlahBelumPunyaSlipTitip;
    public $JumlahKaryawanTitip;
    public $JumlahKaryawanInternal;
    public $cutoffStart;
    public $cutoffEnd;
    public $bpjs_kes_pt;
    public $bpjs_kes;
    public $bpjs_jht_pt;
    public $bpjs_jht;
    public $total_gaji_titip;
    public $potongan_terlambat;
    public $potongan_terlambat_titip;
    public $churn;
    public $churn_titip;
    public $note;
    public $tittle;
    public $noteId;
    public $kasbon;

    public $year;
    public $month;
    public $months     = [];
    public $indicators = [];
    public $totals     = [];

    public $staticRows = [
        'biaya_tambahan' => [],
        'kenaikan_gaji'  => [],
    ];

    use CutoffPayrollTrait;

    #[Url(as: 'tab')]
    public $tab = 'dashboard';

    public function setTab($tab)
    {
        $this->tab = $tab;
    }

    public function mount($year = null, $month = null)
    {
        \Carbon\Carbon::setLocale('id');

        $this->selectedMonth = request()->query('month', now()->month);
        $this->selectedYear  = request()->query('year', now()->year);

        // Format periode (YYYY-MM) dari bulan yang dipilih
        $bulanFormatted = str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        $this->periode  = $this->selectedYear . '-' . $bulanFormatted;

        // Hitung tanggal cutoff
        $cutoff = $this->resolveCutoff(
            $this->selectedYear,
            $this->selectedMonth,
            'cutoff_25'
        );

        $this->cutoffStart = $cutoff['start'];
        $this->cutoffEnd   = $cutoff['end'];
        $this->periode     = $cutoff['bulanTahun'];

        $this->jenis_tunjangan = JenisTunjanganModel::all();
        $this->jenis_potongan  = JenisPotonganModel::all();

        // Entitas
        $selectedEntitas = session('selected_entitas', 'UHO');
        if (!session()->has('selected_entitas')) {
            session(['selected_entitas' => 'UHO']);
            $selectedEntitas = 'UHO';
        }

        $this->currentEntitas = $selectedEntitas;

        $this->karyawanList = M_DataKaryawan::where('entitas', $this->currentEntitas)
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->orderBy('nama_karyawan', 'asc')
            ->get();

        $this->hitungSlip();
        $this->countGaji();

        // Load data tabel indikator payroll
        $this->year  = $this->selectedYear;
        $this->month = $this->selectedMonth;

        // $this->loadPeriods();
        // $this->loadIndicators();
        // $this->loadTotals();
        // $this->loadStaticRows();
    }

    public $editMode = [
        'kenaikan_gaji' => false,
        'biaya_tambahan' => false,
    ];

    public function countGaji()
    {
        $bulanFormatted = str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        $this->periode = $this->selectedYear . '-' . $bulanFormatted;

        $entitas = session('selected_entitas', 'UHO');
        $entitasId = M_Entitas::where('nama', session('selected_entitas'))->value('id');
        $karyawanIds = M_DataKaryawan::where('entitas', $entitas)->pluck('id');

        $this->total_gaji = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->where('titip', 0)
            ->get()
            ->sum(function ($item) {

                $tunjanganArray = collect(json_decode($item->tunjangan, true) ?? []);
                $potonganArray  = collect(json_decode($item->potongan, true) ?? []);

                // =====================
                // PENDAPATAN
                // =====================
                $pendapatan =
                    ($item->gaji_pokok ?? 0)
                    + ($item->tunjangan_jabatan ?? 0)
                    + (($item->lembur ?? 0) + ($item->lembur_libur ?? 0))
                    + ($item->tunjangan_kebudayaan ?? 0)
                    + ($item->transport ?? 0)
                    + ($item->uang_makan ?? 0)
                    + ($item->fee_sharing ?? 0)
                    + ($item->insentif ?? 0)
                    + ($item->inov_reward ?? 0)
                    + ((string)$item->insentif_tot ?? 0)
                    + ($item->tunjangan_coc ?? 0)
                    + (float) ($item->achievement ?? 0)
                    + ($item->tunjangan_kinerja ?? 0);

                // Tambahan tunjangan dari JSON
                foreach ($tunjanganArray as $t) {
                    $pendapatan += (int) ($t['nominal'] ?? 0);
                }

                // =====================
                // POTONGAN
                // =====================
                $potongan =
                    ($item->izin ?? 0) + ($item->terlambat ?? 0) + ($item->churn ?? 0);

                $excludePotongan = ['pph 21', 'pph21', 'potongan kebudayaan'];

                foreach ($potonganArray as $p) {
                    if (in_array(strtolower($p['nama'] ?? ''), $excludePotongan)) {
                        continue;
                    }
                    $potongan += (int) ($p['nominal'] ?? 0);
                }

                return $pendapatan - $potongan;
            });


        $this->total_gaji_titip = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->where('titip', 1)
            ->get()
            ->sum(function ($item) {

                $tunjanganArray = collect(json_decode($item->tunjangan, true) ?? []);
                $potonganArray  = collect(json_decode($item->potongan, true) ?? []);

                // =====================
                // PENDAPATAN
                // =====================
                $pendapatan =
                    ($item->gaji_pokok ?? 0)
                    + ($item->tunjangan_jabatan ?? 0)
                    + (($item->lembur ?? 0) + ($item->lembur_libur ?? 0))
                    + ($item->tunjangan_kebudayaan ?? 0)
                    + ($item->transport ?? 0)
                    + ($item->uang_makan ?? 0)
                    + ($item->fee_sharing ?? 0)
                    + ($item->insentif ?? 0)
                    + ($item->inov_reward ?? 0)
                    + ((string)$item->insentif_tot ?? 0)
                    + ($item->tunjangan_coc ?? 0)
                    + (float) ($item->achievement ?? 0)
                    + ($item->tunjangan_kinerja ?? 0);

                // Tambahan tunjangan dari JSON
                foreach ($tunjanganArray as $t) {
                    $pendapatan += (int) ($t['nominal'] ?? 0);
                }

                // =====================
                // POTONGAN
                // =====================
                $potongan =
                    ($item->izin ?? 0) + ($item->terlambat ?? 0) + ($item->churn ?? 0);

                $excludePotongan = ['pph 21', 'pph21', 'potongan kebudayaan'];

                foreach ($potonganArray as $p) {
                    if (in_array(strtolower($p['nama'] ?? ''), $excludePotongan)) {
                        continue;
                    }
                    $potongan += (int) ($p['nominal'] ?? 0);
                }

                return $pendapatan - $potongan;
            });

        $this->bpjs_kes_pt = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->sum('bpjs_perusahaan');


        $this->bpjs_jht_pt = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->sum('bpjs_jht_perusahaan');

        $this->potongan_terlambat = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->sum('terlambat');

        $this->potongan_terlambat_titip = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->where('titip', 1)
            ->sum('terlambat');

        $this->churn = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->where('titip', 0)
            ->sum('churn');

        $this->churn_titip = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->where('titip', 1)
            ->sum('churn');
        $this->kasbon = PayrollModel::where('entitas_id', $entitasId)
            ->where('periode', $this->periode)
            ->sum('kasbon');
    }

    public function createSlipGaji($month, $year)
    {
        return redirect()->route('create-slip-gaji-tambah', [
            'month' => $month,
            'year'  => $year,
        ]);
    }

    public function updatedSelectedMonth()
    {
        $this->year  = $this->selectedYear;
        $this->month = $this->selectedMonth;

        $this->hitungSlip();
        $this->countGaji();

        $this->dispatch('monthYearUpdated', month: $this->selectedMonth, year: $this->selectedYear);
        // $this->loadPeriods();
        // $this->loadIndicators();
        // $this->loadTotals();
        // $this->loadStaticRows();
    }

    public function updatedSelectedYear()
    {
        $this->year  = $this->selectedYear;
        $this->month = $this->selectedMonth;

        $this->hitungSlip();
        $this->countGaji();

        $this->dispatch('monthYearUpdated', month: $this->selectedMonth, year: $this->selectedYear);
        // $this->loadPeriods();
        // $this->loadIndicators();
        // $this->loadTotals();
    }

    #[On('refresh-slip')]
    public function hitungSlip()
    {
        // Format periode (YYYY-MM) dari bulan yang dipilih
        $bulanFormatted = str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        $this->periode = $this->selectedYear . '-' . $bulanFormatted;

        // Hitung tanggal cutoff
        $cutoffEnd = \Carbon\Carbon::createFromDate($this->selectedYear, $this->selectedMonth, 25);
        $cutoffStart = $cutoffEnd->copy()->subMonthNoOverflow()->setDay(26);

        $this->cutoffStart = $cutoffStart->format('Y-m-d');
        $this->cutoffEnd = $cutoffEnd->format('Y-m-d');

        $selectedEntitas = $this->currentEntitas;

        $this->jumlahBelumPunyaSlip = M_DataKaryawan::query()
            ->where('entitas', $selectedEntitas)
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->leftJoin('payroll', function ($join) {
                $join->on('data_karyawan.id', '=', 'payroll.karyawan_id')
                    ->where('payroll.periode', '=', $this->periode);
            })
            ->whereNull('payroll.id')
            ->count();

        $this->jumlahBelumPunyaSlipTitip = M_DataKaryawan::query()
            ->where('entitas', '!=', $selectedEntitas)
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->leftJoin('payroll', function ($join) {
                $join->on('data_karyawan.id', '=', 'payroll.karyawan_id')
                    ->where('payroll.periode', '=', $this->periode);
            })
            ->whereNull('payroll.id')
            ->count();

        $selectedEntitasId = M_Entitas::where('nama', $selectedEntitas)->value('id');

        $this->JumlahKaryawanTitip = PayrollModel::with('getKaryawan')
            ->where('titip', 1)
            ->where('periode', $this->periode)
            ->whereHas('getKaryawan', function ($query) use ($selectedEntitasId) {
                $query->where('data_karyawan.entitas', '!=', $selectedEntitasId);
            })
            ->where('payroll.entitas_id', $selectedEntitasId)
            ->count();

        $this->JumlahKaryawanInternal = PayrollModel::with('getKaryawan')
            ->where('titip', 0)
            ->where('periode', $this->periode)
            ->where('payroll.entitas_id', $selectedEntitasId)
            ->count();
    }

    public function toggleTitip($karyawan_id)
    {
        $userTitip = PayrollModel::findOrFail($karyawan_id);
        $userTitip->titip = !$userTitip->titip;
        $userTitip->save();
    }

    public function export()
    {
        $entitasNama = session('selected_entitas', 'UHO');
        $entitasAktif = M_Entitas::where('nama', $entitasNama)->first();
        $entitasIdAktif = $entitasAktif?->id;
        // dd($entitasIdAktif);

        $bulanFormatted = str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        $periode = $this->selectedYear . '-' . $bulanFormatted;

        $periodeLokal = Carbon::createFromFormat('Y-m', $periode)
            ->locale('id')
            ->translatedFormat('F Y');
        $filename = 'slip_gaji_' . $periodeLokal . '.xlsx';
        // dd($periode, $periodeLokal, $entitasIdAktif);

        return Excel::download(new PayrollExport($periode, $entitasIdAktif), $filename);
    }

    public function downloadSlip($id)
    {
        return Redirect::route('slip-gaji.download', ['id' => $id]);
    }

    public function setPeriode()
    {
        if ($this->selectedYear && $this->selectedMonth) {
            $this->periode = $this->selectedYear . '-' . str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        }
    }

    public function editPayroll($id)
    {
        $this->periode = $this->selectedYear . '-' . str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        // dd($this->periode);
        return redirect()
            ->route('edit-payroll', $id)
            ->with(['periode' => $this->periode]);
    }

    public function confirmHapusPayroll($id)
    {
        $this->payrollIdToDelete = $id;
        // dd($this->payrollIdToDelete);
        $this->dispatch('hapusPayrollModal', action: 'show');
    }

    public function deletePayroll()
    {
        if ($this->payrollIdToDelete) {
            PayrollModel::find($this->payrollIdToDelete)?->delete();

            $this->dispatch(
                'swal',
                params: [
                    'title' => 'Data Saved',
                    'icon' => 'success',
                    'text' => 'Data has been saved successfully',
                    'showConfirmButton' => false,
                    'timer' => 1500
                ]
            );
            $this->payrollIdToDelete = null;
        }
    }

    public function publishAll()
    {
        $entitasNama = session('selected_entitas', 'UHO');
        $entitasAktif = M_Entitas::where('nama', $entitasNama)->first();
        $entitasIdAktif = $entitasAktif?->id;

        // Filter periode
        $periode = null;
        if ($this->selectedMonth && $this->selectedYear) {
            $periode = $this->selectedYear . '-' . str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        }

        // Payroll utama (titip = 0)
        $dataQuery = PayrollModel::with('getKaryawan')
            ->where('entitas_id', $entitasIdAktif)
            ->where('titip', 0)
            ->when($this->selectedStatus !== null && $this->selectedStatus !== '', function ($q) {
                $q->where('accepted', $this->selectedStatus);
            });

        // Payroll titip (titip = 1)
        $data2Query = PayrollModel::with('getKaryawan')
            ->where('entitas_id', $entitasIdAktif)
            ->where('titip', 1)
            ->whereHas('getKaryawan', function ($q) use ($entitasIdAktif) {
                $q->where('entitas_id', '!=', $entitasIdAktif);
            })
            ->when($this->selectedStatus !== null && $this->selectedStatus !== '', function ($q) {
                $q->where('accepted', $this->selectedStatus);
            });

        // Apply filter periode jika ada
        if ($periode) {
            $dataQuery->where('periode', $periode);
            $data2Query->where('periode', $periode);
        }

        // Update sekaligus tanpa looping
        $dataQuery->where('published', 0)->update(['published' => 1]);
        $data2Query->where('published', 0)->update(['published' => 1]);
    }

    public function publishPayroll($id)
    {
        $payroll = PayrollModel::findOrFail($id);
        $payroll->published = 1; // Set published ke 1
        $payroll->save();

        $this->dispatch('swal', params: [
            'title' => 'Payroll Published',
            'icon' => 'success',
            'text' => 'Payroll has been published successfully'
        ]);
    }

    public function showModal($id = null)
    {
        $this->periode = $this->selectedYear . '-' . str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        // dd($this->periode);
        $this->dispatch('modalPayroll', action: 'show', periode: $this->periode, id: encrypt($id));
    }

    public function showModalEks()
    {
        $this->periode = $this->selectedYear . '-' . str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        // dd($this->periode);
        $this->dispatch('modalPayrollEks', action: 'show', periode: $this->periode);
    }

    public function generateMassal()
    {
        $service = new PayrollService();

        $cutoff = $this->resolveCutoff(
            $this->selectedYear,
            $this->selectedMonth,
            'cutoff_25' // atau pakai property kalau dinamis
        );

        $cutoffStart = $cutoff['start'];
        $cutoffEnd   = $cutoff['end'];
        $periode     = $cutoff['bulanTahun'];

        $karyawans = M_DataKaryawan::where('entitas', session('selected_entitas', 'UHO'))
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->where('divisi', '!=', 'SALES MARKETING')
            ->get();
        // dd($cutoffStart, $cutoffEnd, $periode, $karyawans->count());
        foreach ($karyawans as $karyawan) {

            // ❗ anti duplicate
            $exists = PayrollModel::where('karyawan_id', $karyawan->id)
                ->where('periode', $periode)
                ->exists();

            if ($exists) continue;

            $service->generate(
                $karyawan->id,
                $cutoffStart,
                $cutoffEnd,
                $periode
            );
        }
        $this->dispatch('refresh-slip');
        $this->dispatch(
            'swal',
            params: [
                'title' => 'Data Saved',
                'icon' => 'success',
                'text' => 'Payroll has been generated successfully',
                'showConfirmButton' => false,
                'timer' => 1500
            ]
        );
    }

    public function render()
    {
        $entitasNama = session('selected_entitas', 'UHO');
        $entitasAktif = M_Entitas::where('nama', $entitasNama)->first();
        $entitasIdAktif = $entitasAktif?->id;

        // Filter periode
        $periode = null;
        if ($this->selectedMonth && $this->selectedYear) {
            $periode = $this->selectedYear . '-' . str_pad($this->selectedMonth, 2, '0', STR_PAD_LEFT);
        }

        $dataQuery = PayrollModel::with('getKaryawan')
            ->whereHas('getKaryawan')
            ->where('entitas_id', $entitasIdAktif)
            ->where('titip', 0)
            ->when($this->selectedStatus !== null && $this->selectedStatus !== '', function ($q) {
                $q->where('accepted', $this->selectedStatus);
            })
            ->when($this->selectedKaryawan !== null && $this->selectedKaryawan !== '', function ($q) {
                $q->where('karyawan_id', $this->selectedKaryawan);
            });

        $data2Query = PayrollModel::with('getKaryawan')
            ->whereHas('getKaryawan')
            ->where('entitas_id', $entitasIdAktif)
            ->where('titip', 1)
            ->whereHas('getKaryawan', function ($q) use ($entitasNama) {
                $q->where('entitas_id', '!=', $entitasNama);
            })
            ->when($this->selectedStatus !== null && $this->selectedStatus !== '', function ($q) {
                $q->where('accepted', $this->selectedStatus);
            })
            ->when($this->selectedKaryawan !== null && $this->selectedKaryawan !== '', function ($q) {
                $q->where('karyawan_id', $this->selectedKaryawan);
            });

        // Apply filter periode jika ada
        if ($periode) {
            $dataQuery->where('periode', $periode);
            $data2Query->where('periode', $periode);
        }

        $data = $dataQuery
            ->orderBy('created_at', 'desc')
            ->paginate($this->perPage, ['*'], 'page1');

        $data2 = $data2Query
            ->orderBy('created_at', 'desc')
            ->paginate($this->perPage, ['*'], 'page2');

        // $note = DB::table('notes_payroll')
        //     ->where('date', '>=', $this->cutoffStart)
        //     ->where('date', '<=', $this->cutoffEnd)
        //     ->where('branch_id', $entitasIdAktif)
        //     ->orderBy('date', 'desc')
        //     ->get();

        return view('livewire.payroll', [
            'data' => $data,
            'data2' => $data2,
            // 'notes' => $note,
        ]);
    }
}

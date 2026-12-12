<?php

namespace App\Livewire\Navigation;

use App\Models\M_DataKaryawan;
use App\Models\M_Dispensation;
use App\Models\M_Lembur;
use App\Models\M_Pengajuan;
use App\Models\M_Presensi;
use App\Models\M_Sharing;
use App\Traits\CutoffPayrollTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class SideNavigation extends Component
{
    use CutoffPayrollTrait;

    private function getCurrentCutoffRange(): array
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

        $cutoff = $this->resolveCutoff($year, $month, 'cutoff_25');

        return [
            $cutoff['start']->toDateTimeString(),
            $cutoff['end']->toDateTimeString(),
        ];
    }

    private function resolveEntitasFilter($user): ?array
    {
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
            $user->hasAnyRole(['admin', 'hr', 'manager-hc', 'branch-manager'])
            || $user->can('approve-admin')
            || $user->can('approve-hr')
        ) {
            return null;
        }

        if (
            $user->hasAnyRole(['manager', 'manager-marketing', 'manager-teknis', 'manager-services', 'manager-finance'])
            || $user->can('approve-manager')
        ) {
            return ['spv', 'user'];
        }

        if ($user->hasRole('spv') || $user->can('approve-spv')) {
            return ['user'];
        }

        return null;
    }

    private function getSubordinateKaryawanIds($user, $dataKaryawan): ?array
    {
        $entitasFilter = $this->resolveEntitasFilter($user);
        $visibleRoles  = $this->resolveVisibleRoles($user);

        $assignedDivisi = DB::table('user_divisi')
            ->where('user_id', $user->id)
            ->pluck('divisi')
            ->toArray();

        $query = M_DataKaryawan::query()
            ->when($dataKaryawan, fn ($q) => $q->where('id', '!=', $dataKaryawan->id));

        if (! empty($assignedDivisi)) {
            $query->whereIn('divisi', $assignedDivisi);

            if (! empty($entitasFilter)) {
                $query->whereIn('entitas', $entitasFilter);
            }

            if ($visibleRoles !== null) {
                $query->whereHas('user.roles', fn ($roleQuery) => $roleQuery->whereIn('name', $visibleRoles));
            }

            return $query->pluck('id')->toArray();
        }

        if ($user->hasRole('branch-manager') || $user->can('approve-bm')) {
            if (! empty($entitasFilter)) {
                return $query->whereIn('entitas', $entitasFilter)->pluck('id')->toArray();
            }

            if ($dataKaryawan?->entitas) {
                return $query->where('entitas', $dataKaryawan->entitas)->pluck('id')->toArray();
            }

            return null;
        }

        if (! empty($entitasFilter) || $visibleRoles !== null) {
            if (! empty($entitasFilter)) {
                $query->whereIn('entitas', $entitasFilter);
            }

            if ($visibleRoles !== null) {
                $query->whereHas('user.roles', fn ($roleQuery) => $roleQuery->whereIn('name', $visibleRoles));
            }

            return $query->pluck('id')->toArray();
        }

        return null;
    }

    private function countPendingApproval(
        string $modelClass,
        string $approveColumn,
        string $dateColumn,
        array $cutoffRange,
        ?array $karyawanIds,
        $dataKaryawan,
        ?callable $extraScope = null
    ): int {
        $query = $modelClass::query()
            ->where('status', 0)
            ->whereBetween($dateColumn, $cutoffRange)
            ->when($dataKaryawan, fn ($q) => $q->where('karyawan_id', '!=', $dataKaryawan->id))
            ->when($karyawanIds !== null, fn ($q) => $q->whereIn('karyawan_id', $karyawanIds))
            ->where(function ($q) use ($approveColumn) {
                $q->where($approveColumn, 0)->orWhereNull($approveColumn);
            });

        if ($extraScope !== null) {
            $extraScope($query);
        }

        return $query->count();
    }

    public function render()
    {
        $user               = Auth::user();
        $countPengajuan     = 0;
        $countLembur        = 0;
        $countPresensiStaff = 0;
        $countDispensasi    = 0;
        $countFeeSharing    = 0;

        if ($user) {
            $cutoffRange  = $this->getCurrentCutoffRange();
            $dataKaryawan = M_DataKaryawan::where('user_id', $user->id)->first();
            $karyawanIds  = $this->getSubordinateKaryawanIds($user, $dataKaryawan);

            if ($user->can('approve-admin')) {
                $countPengajuan = $this->countPendingApproval(
                    M_Pengajuan::class,
                    'approve_admin',
                    'tanggal',
                    $cutoffRange,
                    $karyawanIds,
                    $dataKaryawan,
                    fn ($q) => $q->whereHas('getKaryawan.user.roles', fn ($r) => $r->whereIn('name', ['manager-hc', 'admin', 'user']))
                );
                $countLembur = $this->countPendingApproval(
                    M_Lembur::class,
                    'approve_admin',
                    'tanggal',
                    $cutoffRange,
                    $karyawanIds,
                    $dataKaryawan,
                    fn ($q) => $q->whereHas('getKaryawan.user.roles', fn ($r) => $r->whereIn('name', ['manager-hc', 'user']))
                );
            } elseif ($user->can('approve-hr')) {
                $divisiApprover = $dataKaryawan?->divisi;
                $entitasFilter  = $this->resolveEntitasFilter($user);
                $hrEntitasIds   = ! empty($entitasFilter)
                    ? M_DataKaryawan::whereIn('entitas', $entitasFilter)->pluck('id')->toArray()
                    : null;
                $hrSpvScope     = function ($query) use ($divisiApprover) {
                    $query->where(function ($q) use ($divisiApprover) {
                        $q->where('approve_spv', 1)
                            ->orWhereHas('getKaryawan', function ($karyawanQuery) use ($divisiApprover) {
                                $karyawanQuery->where('divisi', 'HC')
                                    ->when($divisiApprover, fn ($sub) => $sub->orWhere('divisi', $divisiApprover))
                                    ->orWhereIn('entitas', ['FIZNA', 'UNB'])
                                    ->orWhereHas('user.roles', fn ($roleQuery) => $roleQuery->whereIn('name', ['spv', 'branch-manager']));
                            });
                    });
                };

                $countPengajuan  = $this->countPendingApproval(M_Pengajuan::class, 'approve_hr', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan, $hrSpvScope);
                $countLembur     = $this->countPendingApproval(M_Lembur::class, 'approve_hr', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan, $hrSpvScope);
                $countDispensasi = $this->countPendingApproval(M_Dispensation::class, 'approve_hr', 'date', $cutoffRange, $hrEntitasIds, $dataKaryawan);
                $countFeeSharing = $this->countPendingApproval(M_Sharing::class, 'approve_hr', 'date', $cutoffRange, $hrEntitasIds, $dataKaryawan);
            } elseif ($user->can('approve-manager')) {
                $managerSpvScope = function ($query) {
                    $query->where(function ($q) {
                        $q->where('approve_spv', 1)
                            ->orWhereHas('getKaryawan.user.roles', fn ($r) => $r->where('name', 'spv'));
                    });
                };

                $countPengajuan = $this->countPendingApproval(M_Pengajuan::class, 'approve_manager', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan, $managerSpvScope);
                $countLembur    = $this->countPendingApproval(M_Lembur::class, 'approve_manager', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan, $managerSpvScope);
            } elseif ($user->can('approve-spv')) {
                $countPengajuan = $this->countPendingApproval(M_Pengajuan::class, 'approve_spv', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan);
                $countLembur    = $this->countPendingApproval(M_Lembur::class, 'approve_spv', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan);
            } elseif ($user->can('approve-bm')) {
                $countPengajuan = $this->countPendingApproval(M_Pengajuan::class, 'approve_bm', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan);
                $countLembur    = $this->countPendingApproval(M_Lembur::class, 'approve_bm', 'tanggal', $cutoffRange, $karyawanIds, $dataKaryawan);
            } elseif ($user->hasRole('user') && $dataKaryawan) {
                $countPengajuan = M_Pengajuan::where('karyawan_id', $dataKaryawan->id)
                    ->where('status', 0)
                    ->whereBetween('tanggal', $cutoffRange)
                    ->count();

                $countLembur = M_Lembur::where('karyawan_id', $dataKaryawan->id)
                    ->where('status', 0)
                    ->whereBetween('tanggal', $cutoffRange)
                    ->count();
            }

            if ($user->hasAnyRole(['spv-sales', 'branch-manager'])) {
                $countPresensiStaff = M_Presensi::where('lokasi_lock', 0)
                    ->where('approve', 0)
                    ->whereBetween('tanggal', $cutoffRange)
                    ->when($dataKaryawan, fn ($q) => $q->where('user_id', '!=', $dataKaryawan->id))
                    ->when($karyawanIds !== null, fn ($q) => $q->whereIn('user_id', $karyawanIds))
                    ->count();
            }
        }

        return view('livewire.navigation.side-navigation', [
            'pengajuanMenungguCount'  => $countPengajuan,
            'lemburMenungguCount'     => $countLembur,
            'PresensiMenungguCount'   => $countPresensiStaff,
            'DispensasiMenungguCount' => $countDispensasi,
            'FeeSharingMenungguCount' => $countFeeSharing,
        ]);
    }
}

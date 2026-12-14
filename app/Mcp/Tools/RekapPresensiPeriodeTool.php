<?php

namespace App\Mcp\Tools;

use App\Models\M_DataKaryawan;
use App\Models\M_Lembur;
use App\Models\M_Pengajuan;
use App\Models\M_Presensi;
use Carbon\Carbon;
use Generator;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tools\Annotations\Title;
use Laravel\Mcp\Server\Tools\ToolInputSchema;
use Laravel\Mcp\Server\Tools\ToolResult;

#[Title('Rekap Presensi Periode')]
#[IsReadOnly]
class RekapPresensiPeriodeTool extends Tool
{
    public function description(): string
    {
        return 'Menghitung rekapitulasi presensi karyawan pada rentang tanggal tertentu (tepat waktu, terlambat, dispensasi, lupa clock-out, rata-rata jam kerja, lembur, dan pengajuan).';
    }

    public function schema(ToolInputSchema $schema): ToolInputSchema
    {
        $schema->string('tanggal_mulai')
            ->description('Tanggal mulai periode dalam format YYYY-MM-DD.')
            ->required();

        $schema->string('tanggal_selesai')
            ->description('Tanggal selesai periode dalam format YYYY-MM-DD.')
            ->required();

        $schema->string('entitas')
            ->description('Filter opsional berdasarkan nama/kode entitas karyawan (misal: UHO, UNB).');

        $schema->integer('divisi_id')
            ->description('Filter opsional berdasarkan ID divisi.');

        return $schema;
    }

    public function handle(array $arguments): ToolResult|Generator
    {
        try {
            $start = Carbon::parse($arguments['tanggal_mulai'])->startOfDay();
            $end = Carbon::parse($arguments['tanggal_selesai'])->endOfDay();
        } catch (\Throwable $e) {
            return ToolResult::error('Format tanggal tidak valid. Gunakan format YYYY-MM-DD.');
        }

        if ($start->gt($end)) {
            return ToolResult::error('tanggal_mulai tidak boleh lebih besar dari tanggal_selesai.');
        }

        $entitas = isset($arguments['entitas']) ? trim((string) $arguments['entitas']) : null;
        $divisiId = $arguments['divisi_id'] ?? null;

        $karyawanQuery = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF');

        if ($entitas !== null && $entitas !== '') {
            $karyawanQuery->where('entitas', $entitas);
        }
        if ($divisiId !== null) {
            $karyawanQuery->where('divisi', $divisiId);
        }

        $karyawanIds = $karyawanQuery->pluck('id');
        $totalKaryawanAktif = $karyawanIds->count();

        if ($totalKaryawanAktif === 0) {
            return ToolResult::text(json_encode([
                'periode' => [
                    'tanggal_mulai' => $start->toDateString(),
                    'tanggal_selesai' => $end->toDateString(),
                ],
                'total_karyawan_aktif' => 0,
                'pesan' => 'Tidak ada karyawan aktif yang sesuai dengan filter.',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $presensiStats = M_Presensi::query()
            ->whereIn('user_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->selectRaw('
                COUNT(*) as total_presensi,
                COUNT(DISTINCT user_id) as karyawan_pernah_hadir,
                SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as tepat_waktu,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as terlambat,
                SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) as dispensasi,
                SUM(CASE WHEN clock_in IS NOT NULL AND clock_out IS NULL THEN 1 ELSE 0 END) as tanpa_clock_out,
                AVG(CASE
                    WHEN clock_in IS NOT NULL AND clock_out IS NOT NULL THEN
                        CASE
                            WHEN TIME(clock_out) < TIME(clock_in)
                            THEN TIMESTAMPDIFF(MINUTE, TIME(clock_in), ADDTIME(TIME(clock_out), "24:00:00"))
                            ELSE TIMESTAMPDIFF(MINUTE, TIME(clock_in), TIME(clock_out))
                        END
                    ELSE NULL
                END) as rata_rata_menit_kerja
            ')
            ->first();

        $totalPresensi = (int) ($presensiStats->total_presensi ?? 0);
        $tepatWaktu = (int) ($presensiStats->tepat_waktu ?? 0);
        $terlambat = (int) ($presensiStats->terlambat ?? 0);
        $dispensasi = (int) ($presensiStats->dispensasi ?? 0);
        $avgMenit = $presensiStats->rata_rata_menit_kerja !== null
            ? round((float) $presensiStats->rata_rata_menit_kerja, 1)
            : null;

        $rekapPerDivisi = M_Presensi::query()
            ->join('data_karyawan', 'presensi.user_id', '=', 'data_karyawan.id')
            ->leftJoin('divisi', 'data_karyawan.divisi', '=', 'divisi.id')
            ->whereIn('presensi.user_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(presensi.tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->whereNull('presensi.deleted_at')
            ->selectRaw('
                COALESCE(divisi.nama, "Tanpa Divisi") as nama_divisi,
                COUNT(*) as total_presensi,
                SUM(CASE WHEN presensi.status = 0 THEN 1 ELSE 0 END) as tepat_waktu,
                SUM(CASE WHEN presensi.status = 1 THEN 1 ELSE 0 END) as terlambat,
                SUM(CASE WHEN presensi.status = 2 THEN 1 ELSE 0 END) as dispensasi
            ')
            ->groupBy('divisi.id', 'divisi.nama')
            ->orderByDesc('terlambat')
            ->get();

        $totalLembur = M_Lembur::query()
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->count();

        $totalPengajuan = M_Pengajuan::query()
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->count();

        return ToolResult::text(json_encode([
            'periode' => [
                'tanggal_mulai' => $start->toDateString(),
                'tanggal_selesai' => $end->toDateString(),
                'entitas' => $entitas ?: 'Semua',
                'divisi_id' => $divisiId,
            ],
            'ringkasan' => [
                'total_karyawan_aktif' => $totalKaryawanAktif,
                'karyawan_pernah_hadir' => (int) ($presensiStats->karyawan_pernah_hadir ?? 0),
                'total_catatan_presensi' => $totalPresensi,
                'tepat_waktu' => $tepatWaktu,
                'terlambat' => $terlambat,
                'dispensasi' => $dispensasi,
                'persentase_tepat_waktu' => $totalPresensi > 0 ? round(($tepatWaktu / $totalPresensi) * 100, 2) : 0,
                'persentase_terlambat' => $totalPresensi > 0 ? round(($terlambat / $totalPresensi) * 100, 2) : 0,
                'tanpa_clock_out' => (int) ($presensiStats->tanpa_clock_out ?? 0),
                'rata_rata_jam_kerja' => $avgMenit !== null ? round($avgMenit / 60, 2) : null,
                'total_lembur' => $totalLembur,
                'total_pengajuan' => $totalPengajuan,
            ],
            'rekap_per_divisi' => $rekapPerDivisi,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

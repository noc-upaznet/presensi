<?php

namespace App\Mcp\Tools;

use App\Models\M_DataKaryawan;
use App\Models\M_Presensi;
use Carbon\Carbon;
use Generator;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tools\Annotations\Title;
use Laravel\Mcp\Server\Tools\ToolInputSchema;
use Laravel\Mcp\Server\Tools\ToolResult;

#[Title('Analisa Anomali Presensi')]
#[IsReadOnly]
class AnalisaAnomaliPresensiTool extends Tool
{
    public function description(): string
    {
        return 'Mendeteksi anomali presensi karyawan pada rentang tanggal tertentu: karyawan paling sering terlambat, paling sering tidak clock-out, dan karyawan aktif yang tidak memiliki presensi sama sekali.';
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
            ->description('Filter opsional berdasarkan entitas karyawan (misal: UHO, UNB).');

        $schema->integer('divisi_id')
            ->description('Filter opsional berdasarkan ID divisi.');

        $schema->integer('limit')
            ->description('Jumlah maksimal daftar per kategori anomali (default 10, maksimal 50).');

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
        $limit = max(1, min(50, (int) ($arguments['limit'] ?? 10)));

        $karyawanQuery = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF');

        if ($entitas !== null && $entitas !== '') {
            $karyawanQuery->where('entitas', $entitas);
        }
        if ($divisiId !== null) {
            $karyawanQuery->where('divisi', $divisiId);
        }

        $karyawanIds = $karyawanQuery->pluck('id');

        if ($karyawanIds->isEmpty()) {
            return ToolResult::text(json_encode([
                'pesan' => 'Tidak ada karyawan aktif yang sesuai dengan filter.',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $topTerlambat = M_Presensi::query()
            ->join('data_karyawan', 'presensi.user_id', '=', 'data_karyawan.id')
            ->leftJoin('divisi', 'data_karyawan.divisi', '=', 'divisi.id')
            ->whereIn('presensi.user_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(presensi.tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->where('presensi.status', 1)
            ->whereNull('presensi.deleted_at')
            ->selectRaw('
                data_karyawan.id as karyawan_id,
                data_karyawan.nip_karyawan,
                data_karyawan.nama_karyawan,
                data_karyawan.entitas,
                COALESCE(divisi.nama, "Tanpa Divisi") as nama_divisi,
                COUNT(*) as jumlah_terlambat
            ')
            ->groupBy('data_karyawan.id', 'data_karyawan.nip_karyawan', 'data_karyawan.nama_karyawan', 'data_karyawan.entitas', 'divisi.nama')
            ->orderByDesc('jumlah_terlambat')
            ->limit($limit)
            ->get();

        $topLupaClockOut = M_Presensi::query()
            ->join('data_karyawan', 'presensi.user_id', '=', 'data_karyawan.id')
            ->leftJoin('divisi', 'data_karyawan.divisi', '=', 'divisi.id')
            ->whereIn('presensi.user_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(presensi.tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->whereNotNull('presensi.clock_in')
            ->whereNull('presensi.clock_out')
            ->whereNull('presensi.deleted_at')
            ->selectRaw('
                data_karyawan.id as karyawan_id,
                data_karyawan.nip_karyawan,
                data_karyawan.nama_karyawan,
                data_karyawan.entitas,
                COALESCE(divisi.nama, "Tanpa Divisi") as nama_divisi,
                COUNT(*) as jumlah_lupa_clock_out
            ')
            ->groupBy('data_karyawan.id', 'data_karyawan.nip_karyawan', 'data_karyawan.nama_karyawan', 'data_karyawan.entitas', 'divisi.nama')
            ->orderByDesc('jumlah_lupa_clock_out')
            ->limit($limit)
            ->get();

        $hadirIds = M_Presensi::query()
            ->whereIn('user_id', $karyawanIds)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->distinct()
            ->pluck('user_id');

        $tanpaPresensi = M_DataKaryawan::query()
            ->leftJoin('divisi', 'data_karyawan.divisi', '=', 'divisi.id')
            ->whereIn('data_karyawan.id', $karyawanIds)
            ->whereNotIn('data_karyawan.id', $hadirIds)
            ->select(
                'data_karyawan.id as karyawan_id',
                'data_karyawan.nip_karyawan',
                'data_karyawan.nama_karyawan',
                'data_karyawan.entitas',
                DB::raw('COALESCE(divisi.nama, "Tanpa Divisi") as nama_divisi'),
                'data_karyawan.status_karyawan'
            )
            ->orderBy('data_karyawan.nama_karyawan')
            ->limit($limit)
            ->get();

        return ToolResult::text(json_encode([
            'periode' => [
                'tanggal_mulai' => $start->toDateString(),
                'tanggal_selesai' => $end->toDateString(),
                'entitas' => $entitas ?: 'Semua',
                'divisi_id' => $divisiId,
            ],
            'top_terlambat' => $topTerlambat,
            'top_lupa_clock_out' => $topLupaClockOut,
            'karyawan_tanpa_presensi' => [
                'total_ditemukan' => $karyawanIds->count() - $hadirIds->count(),
                'sampel' => $tanpaPresensi,
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

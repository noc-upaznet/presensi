<?php

namespace App\Mcp\Tools;

use App\Models\M_DataKaryawan;
use App\Models\M_Dispensation;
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

#[Title('Detail Presensi Karyawan')]
#[IsReadOnly]
class DetailPresensiKaryawanTool extends Tool
{
    private const STATUS_LABELS = [
        0 => 'Tepat Waktu',
        1 => 'Terlambat',
        2 => 'Dispensasi',
    ];

    public function description(): string
    {
        return 'Mengambil rincian presensi harian, pengajuan, dispensasi, dan lembur untuk satu karyawan berdasarkan nama, NIP, atau ID karyawan.';
    }

    public function schema(ToolInputSchema $schema): ToolInputSchema
    {
        $schema->string('kata_kunci')
            ->description('Nama karyawan, NIP, atau ID karyawan.')
            ->required();

        $schema->string('tanggal_mulai')
            ->description('Tanggal mulai periode dalam format YYYY-MM-DD.')
            ->required();

        $schema->string('tanggal_selesai')
            ->description('Tanggal selesai periode dalam format YYYY-MM-DD.')
            ->required();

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

        $keyword = trim((string) $arguments['kata_kunci']);
        if ($keyword === '') {
            return ToolResult::error('kata_kunci wajib diisi.');
        }

        $karyawanMatches = M_DataKaryawan::query()
            ->with(['getDivisi:id,nama', 'getJabatan:id,nama_jabatan'])
            ->where(function ($q) use ($keyword) {
                if (is_numeric($keyword)) {
                    $q->where('id', (int) $keyword)
                        ->orWhere('nip_karyawan', $keyword);
                } else {
                    $q->where('nama_karyawan', 'like', "%{$keyword}%")
                        ->orWhere('nip_karyawan', 'like', "%{$keyword}%");
                }
            })
            ->limit(5)
            ->get();

        if ($karyawanMatches->isEmpty()) {
            return ToolResult::error("Karyawan dengan kata kunci '{$keyword}' tidak ditemukan.");
        }

        if ($karyawanMatches->count() > 1 && ! is_numeric($keyword)) {
            $kandidat = $karyawanMatches->map(fn ($k) => [
                'id' => $k->id,
                'nip' => $k->nip_karyawan,
                'nama_karyawan' => $k->nama_karyawan,
                'entitas' => $k->entitas,
                'divisi' => $k->getDivisi?->nama,
            ]);

            return ToolResult::text(json_encode([
                'pesan' => 'Ditemukan beberapa karyawan yang cocok. Gunakan ID atau NIP untuk hasil spesifik.',
                'kandidat' => $kandidat,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $karyawan = $karyawanMatches->first();

        $presensiRows = M_Presensi::query()
            ->where('user_id', $karyawan->id)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->orderBy('tanggal')
            ->get();

        $ringkasan = [
            'total_presensi' => $presensiRows->count(),
            'tepat_waktu' => $presensiRows->where('status', 0)->count(),
            'terlambat' => $presensiRows->where('status', 1)->count(),
            'dispensasi' => $presensiRows->where('status', 2)->count(),
            'tanpa_clock_out' => $presensiRows->filter(fn ($p) => $p->clock_in && ! $p->clock_out)->count(),
        ];

        $logHarian = $presensiRows->map(function ($p) {
            $durasiMenit = null;
            if ($p->clock_in && $p->clock_out) {
                try {
                    $in = Carbon::parse($p->clock_in);
                    $out = Carbon::parse($p->clock_out);
                    if ($out->lt($in)) {
                        $out->addDay();
                    }
                    $durasiMenit = $in->diffInMinutes($out);
                } catch (\Throwable $e) {
                    $durasiMenit = null;
                }
            }

            return [
                'tanggal' => Carbon::parse($p->tanggal)->toDateString(),
                'clock_in' => $p->clock_in,
                'clock_out' => $p->clock_out,
                'status' => self::STATUS_LABELS[(int) $p->status] ?? (string) $p->status,
                'durasi_kerja_jam' => $durasiMenit !== null ? round($durasiMenit / 60, 2) : null,
            ];
        })->values();

        $pengajuan = M_Pengajuan::query()
            ->where('karyawan_id', $karyawan->id)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->select('tanggal', 'keterangan', 'status')
            ->orderBy('tanggal')
            ->get();

        $dispensasi = M_Dispensation::query()
            ->where('karyawan_id', $karyawan->id)
            ->whereBetween(DB::raw('DATE(date)'), [$start->toDateString(), $end->toDateString()])
            ->select('date as tanggal', 'type', 'description', 'status')
            ->orderBy('date')
            ->get();

        $lembur = M_Lembur::query()
            ->where('karyawan_id', $karyawan->id)
            ->whereBetween(DB::raw('DATE(tanggal)'), [$start->toDateString(), $end->toDateString()])
            ->select('tanggal', 'jenis', 'waktu_mulai', 'waktu_akhir', 'total_jam', 'status')
            ->orderBy('tanggal')
            ->get();

        return ToolResult::text(json_encode([
            'karyawan' => [
                'id' => $karyawan->id,
                'nip_karyawan' => $karyawan->nip_karyawan,
                'nama_karyawan' => $karyawan->nama_karyawan,
                'entitas' => $karyawan->entitas,
                'divisi' => $karyawan->getDivisi?->nama,
                'jabatan' => $karyawan->getJabatan?->nama_jabatan,
                'status_karyawan' => $karyawan->status_karyawan,
            ],
            'periode' => [
                'tanggal_mulai' => $start->toDateString(),
                'tanggal_selesai' => $end->toDateString(),
            ],
            'ringkasan' => $ringkasan,
            'log_harian' => $logHarian,
            'pengajuan' => $pengajuan,
            'dispensasi' => $dispensasi,
            'lembur' => $lembur,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

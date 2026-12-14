<?php

namespace App\Mcp\Tools;

use App\Models\M_DataKaryawan;
use App\Models\M_Divisi;
use App\Models\M_Entitas;
use Generator;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tools\Annotations\Title;
use Laravel\Mcp\Server\Tools\ToolInputSchema;
use Laravel\Mcp\Server\Tools\ToolResult;

#[Title('Daftar Divisi dan Entitas')]
#[IsReadOnly]
class DaftarDivisiEntitasTool extends Tool
{
    public function description(): string
    {
        return 'Mengambil daftar divisi, entitas, dan jumlah karyawan aktif untuk membantu memfilter analisa presensi.';
    }

    public function schema(ToolInputSchema $schema): ToolInputSchema
    {
        $schema->string('search')
            ->description('Kata kunci opsional untuk memfilter nama divisi atau entitas.');

        return $schema;
    }

    public function handle(array $arguments): ToolResult|Generator
    {
        $search = trim((string) ($arguments['search'] ?? ''));

        $divisiQuery = M_Divisi::query()->select('id', 'nama', 'deskripsi');
        if ($search !== '') {
            $divisiQuery->where('nama', 'like', "%{$search}%");
        }
        $divisi = $divisiQuery->orderBy('nama')->get();

        $entitasMaster = M_Entitas::query()
            ->select('id', 'nama', 'alamat')
            ->when($search !== '', fn ($q) => $q->where('nama', 'like', "%{$search}%"))
            ->orderBy('nama')
            ->get();

        $entitasKaryawan = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->whereNotNull('entitas')
            ->selectRaw('entitas, COUNT(*) as total_karyawan')
            ->groupBy('entitas')
            ->orderBy('entitas')
            ->get();

        $totalKaryawanAktif = M_DataKaryawan::query()
            ->where('status_karyawan', '!=', 'NONAKTIF')
            ->count();

        return ToolResult::text(json_encode([
            'total_karyawan_aktif' => $totalKaryawanAktif,
            'divisi' => $divisi,
            'entitas_master' => $entitasMaster,
            'entitas_pada_karyawan' => $entitasKaryawan,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

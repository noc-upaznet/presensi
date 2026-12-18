<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AnalisaAnomaliPresensiTool;
use App\Mcp\Tools\DaftarDivisiEntitasTool;
use App\Mcp\Tools\DetailPresensiKaryawanTool;
use App\Mcp\Tools\RekapPresensiPeriodeTool;
use Laravel\Mcp\Server;

class PresensiServer extends Server
{
    public array $supportedProtocolVersion = [
        '2025-11-25',
        '2025-11-05',
        '2025-06-18',
        '2025-03-26',
        '2024-11-05',
    ];

    public string $serverName = 'Presensi Server';

    public string $serverVersion = '1.0.0';

    public string $instructions = 'MCP Server untuk menganalisa data presensi, keterlambatan, lembur, dan pengajuan karyawan pada aplikasi Presensi. Semua tool bersifat read-only.';

    public array $tools = [
        DaftarDivisiEntitasTool::class,
        RekapPresensiPeriodeTool::class,
        AnalisaAnomaliPresensiTool::class,
        DetailPresensiKaryawanTool::class,
    ];

    public array $resources = [];

    public array $prompts = [];
}

<?php

use App\Mcp\Servers\PresensiServer;
use Laravel\Mcp\Server\Facades\Mcp;

Mcp::local('presensi', PresensiServer::class);

Mcp::web('presensi', PresensiServer::class)
    ->middleware('mcp.token');

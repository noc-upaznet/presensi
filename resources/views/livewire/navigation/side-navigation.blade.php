@php
    $user = auth()->user();
@endphp

<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
    <div class="sidebar-brand">
        <a href="" class="brand-link">
            <img src="{{ asset('assets/img/logo.png') }}" alt="Logo" class="brand-image opacity-75 shadow" />
            <span class="brand-text fw-light"><b>Sistem Presensi</b></span>
        </a>
    </div>

    <div class="sidebar-wrapper">
        <nav class="mt-2">
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">

                {{-- Dashboard --}}
                @role('admin')
                    <li class="nav-item">
                        <a href="{{ route('dashboard') }}"
                            class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                            <i class="bi bi-speedometer"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('data-karyawan') }}"
                            class="nav-link {{ request()->routeIs('data-karyawan') ? 'active' : '' }}">
                            <i class="bi bi-person-add"></i>
                            <p>Data Karyawan</p>
                        </a>
                    </li>
                @endrole
                @role('hr')
                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-speedometer"></i>
                            <p>Dashboard<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('dashboard') }}"
                                    class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                    <i class="bi bi-circle"></i>
                                    <p>Dashboard</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('clock-in') }}"
                                    class="nav-link {{ request()->routeIs('clock-in') ? 'active' : '' }}">
                                    <i class="bi bi-circle"></i>
                                    <p>Dashboard</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                @endrole

                @can('report-ticket')
                    <li class="nav-item">
                        <a href="{{ route('report-ticket') }}"
                            class="nav-link {{ request()->routeIs('report-ticket') ? 'active' : '' }}">
                            <i class="bi bi-list-task"></i>
                            <p>Laporan Ticket</p>
                        </a>
                    </li>
                @endcan

                @hasanyrole('user|spv|branch-manager|manager')
                    <li class="nav-item">
                        <a href="{{ route('clock-in') }}"
                            class="nav-link {{ request()->routeIs('clock-in') ? 'active' : '' }}">
                            <i class="bi bi-speedometer"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>
                @endhasanyrole

                {{-- Data Master khusus Admin --}}
                @can('karyawan-view')
                    <li class="nav-item">
                        <a href="{{ route('data-karyawan') }}"
                            class="nav-link {{ request()->routeIs('data-karyawan') ? 'active' : '' }}">
                            <i class="bi bi-person-add"></i>
                            <p>Data Karyawan</p>
                        </a>
                    </li>
                @endcan
                @can('pengajuan-approve')
                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-clipboard-plus"></i>
                            <p>Approval<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('pengajuan') }}"
                                    class="nav-link {{ request()->routeIs('pengajuan') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Pengajuan Cuti/Izin</p>
                                    @if ($pengajuanMenungguCount > 0)
                                        <span class="badge bg-danger ms-2">{{ $pengajuanMenungguCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('pengajuan-lembur') }}"
                                    class="nav-link {{ request()->routeIs('pengajuan-lembur') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Pengajuan Lembur</p>
                                    @if ($lemburMenungguCount > 0)
                                        <span class="badge bg-danger ms-2">{{ $lemburMenungguCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('dispensasi') }}"
                                    class="nav-link {{ request()->routeIs('dispensasi') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Dispensasi</p>
                                    @if ($DispensasiMenungguCount > 0)
                                        <span class="badge bg-danger ms-2">{{ $DispensasiMenungguCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('sharing') }}"
                                    class="nav-link {{ request()->routeIs('sharing') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Fee Sharing</p>
                                    @if ($FeeSharingMenungguCount > 0)
                                        <span class="badge bg-danger ms-2">{{ $FeeSharingMenungguCount }}</span>
                                    @endif
                                </a>
                            </li>
                        </ul>
                    </li>
                @endcan
                {{-- Riwayat Presensi (semua role) --}}
                <li class="nav-item">
                    <a href="{{ route('riwayat-presensi') }}"
                        class="nav-link {{ request()->routeIs('riwayat-presensi') ? 'active' : '' }}">
                        <i class="bi bi-list-task"></i>
                        <p>Riwayat Presensi</p>
                    </a>
                </li>
                @can('employee-absent-view')
                    <li class="nav-item">
                        <a href="{{ route('employee-absent') }}"
                            class="nav-link {{ request()->routeIs('employee-absent') ? 'active' : '' }}">
                            <i class="bi bi-list-task"></i>
                            <p>Karyawan Absen</p>
                        </a>
                    </li>
                @endcan

                @can('gamifikasi-view')
                    <li class="nav-item">
                        <a href="{{ route('gamifikasi') }}"
                            class="nav-link {{ request()->routeIs('gamifikasi') ? 'active' : '' }}">
                            <i class="bi bi-list-task"></i>
                            <p>Gamifikasi</p>
                        </a>
                    </li>
                @endcan
                @hasanyrole('spv|hr|manager')
                    <li class="nav-item">
                        <a href="{{ route('riwayat-presensi-staff') }}"
                            class="nav-link {{ request()->routeIs('riwayat-presensi-staff') ? 'active' : '' }}">
                            <i class="bi bi-list-task"></i>
                            <p>Riwayat Presensi Staff</p>
                            @if ($PresensiMenungguCount > 0)
                                <span class="badge bg-danger ms-2">{{ $PresensiMenungguCount }}</span>
                            @endif
                        </a>
                    </li>
                @endhasanyrole
                @can('manage-lokasi')
                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-map"></i>
                            <p>Lokasi<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('list-lokasi') }}"
                                    class="nav-link {{ request()->routeIs('list-lokasi') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>List Lokasi</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('role-lokasi') }}"
                                    class="nav-link {{ request()->routeIs('role-lokasi') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Role Lokasi Presensi</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                @endcan
                @hasanyrole('admin|hr')
                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-clipboard-plus"></i>
                            <p>Payroll<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('payroll') }}"
                                    class="nav-link {{ request()->routeIs('payroll') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Slip Gaji</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('kasbon') }}"
                                    class="nav-link {{ request()->routeIs('kasbon') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Kasbon</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('jenis-tunjangan') }}"
                                    class="nav-link {{ request()->routeIs('jenis-tunjangan') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Jenis Tunjangan</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('jenis-potongan') }}"
                                    class="nav-link {{ request()->routeIs('jenis-potongan') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Jenis Potongan</p>
                                </a>
                            </li>
                        </ul>
                    </li>

                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-calendar-range"></i>
                            <p>Manage Jadwal<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('template-mingguan') }}"
                                    class="nav-link {{ request()->routeIs('template-mingguan') ? 'active' : '' }}">
                                    <i class="bi bi-calendar2-plus"></i>
                                    <p>Template Mingguan</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('pembagian-shift') }}"
                                    class="nav-link {{ request()->routeIs('pembagian-shift') ? 'active' : '' }}">
                                    <i class="bi bi-calendar2-plus"></i>
                                    <p>Pembagian Shift</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('jadwal-shift') }}"
                                    class="nav-link {{ request()->routeIs('jadwal-shift') ? 'active' : '' }}">
                                    <i class="bi bi-calendar-range"></i>
                                    <p>Jadwal Shift</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('planner-jadwal') }}"
                                    class="nav-link {{ request()->routeIs('planner-jadwal') ? 'active' : '' }}">
                                    <i class="bi bi-calendar-range"></i>
                                    <p>Planner Jadwal</p>
                                </a>
                            </li>
                        </ul>
                    </li>

                    <li class="nav-item">
                        <a href="{{ route('data-masters') }}"
                            class="nav-link {{ request()->routeIs('data-masters') ? 'active' : '' }}">
                            <i class="bi bi-person-fill-gear"></i>
                            <p>Data Master</p>
                        </a>
                    </li>
                @endhasanyrole

                @can('payroll-finance-view')
                    <li class="nav-item">
                        <a href="{{ route('dashboard-payroll') }}"
                            class="nav-link {{ request()->routeIs('dashboard-payroll') ? 'active' : '' }}">
                            <i class="bi bi-clipboard"></i>
                            <p>Dashboard Payroll</p>
                        </a>
                    </li>
                @endcan

                @can('data-master-create')
                    <li class="nav-item">
                        <a href="{{ route('data-masters') }}"
                            class="nav-link {{ request()->routeIs('data-masters') ? 'active' : '' }}">
                            <i class="bi bi-person-fill-gear"></i>
                            <p>Data Master</p>
                        </a>
                    </li>
                @endcan

                {{-- @hasanyrole('spv-teknisi|spv-helpdesk|spv-sales')
                    <li class="nav-item">
                        <a href="{{ route('template-mingguan') }}"
                            class="nav-link {{ request()->routeIs('template-mingguan') ? 'active' : '' }}">
                            <i class="bi bi-calendar2-plus"></i>
                            <p>Template Mingguan</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="{{ route('pembagian-shift') }}"
                            class="nav-link {{ request()->routeIs('pembagian-shift') ? 'active' : '' }}">
                            <i class="bi bi-calendar2-plus"></i>
                            <p>Pembagian Shift</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="{{ route('jadwal-shift') }}"
                            class="nav-link {{ request()->routeIs('jadwal-shift') ? 'active' : '' }}">
                            <i class="bi bi-calendar-range"></i>
                            <p>Jadwal Shift</p>
                        </a>
                    </li>
                @endhasanyrole --}}

                {{-- Manage Jadwal untuk selain admin/hr --}}
                @can('jadwal-shift-create')
                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-calendar-range"></i>
                            <p>Manage Jadwal<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('template-mingguan') }}"
                                    class="nav-link {{ request()->routeIs('template-mingguan') ? 'active' : '' }}">
                                    <i class="bi bi-calendar2-plus"></i>
                                    <p>Template Mingguan</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('pembagian-shift') }}"
                                    class="nav-link {{ request()->routeIs('pembagian-shift') ? 'active' : '' }}">
                                    <i class="bi bi-calendar2-plus"></i>
                                    <p>Pembagian Shift</p>
                                </a>
                            </li>

                            <li class="nav-item">
                                <a href="{{ route('jadwal-shift') }}"
                                    class="nav-link {{ request()->routeIs('jadwal-shift') ? 'active' : '' }}">
                                    <i class="bi bi-calendar-range"></i>
                                    <p>Jadwal Shift</p>
                                </a>
                            </li>
                            @role('spv-teknisi|spv-helpdesk')
                                <li class="nav-item">
                                    <a href="{{ route('planner-jadwal') }}"
                                        class="nav-link {{ request()->routeIs('planner-jadwal') ? 'active' : '' }}">
                                        <i class="bi bi-calendar-range"></i>
                                        <p>Planner Jadwal</p>
                                    </a>
                                </li>
                            @endrole
                        </ul>
                    </li>
                @endcan
                {{-- @hasanyrole('spv|hr')
                    <li class="nav-item">
                        <a href="{{ route('slip-gaji') }}"
                            class="nav-link {{ request()->routeIs('slip-gaji') ? 'active' : '' }}">
                            <i class="bi bi-box-arrow-left"></i>
                            <p>Slip Gaji</p>
                        </a>
                    </li>
                @endhasanyrole --}}

                {{-- Approval untuk hr, spv, admin --}}
                {{-- @hasanyrole('spv|admin|hr') --}}
                {{-- @endhasanyrole --}}

                {{-- Extra untuk SPV --}}

                {{-- Pengajuan khusus user --}}
                @can('presensi-staff-view')
                    <li class="nav-item">
                        <a href="{{ route('riwayat-presensi-staff') }}"
                            class="nav-link {{ request()->routeIs('riwayat-presensi-staff') ? 'active' : '' }}">
                            <i class="bi bi-list-task"></i>
                            <p>Riwayat Presensi Staff</p>
                            @if ($PresensiMenungguCount > 0)
                                <span class="badge bg-danger ms-2">{{ $PresensiMenungguCount }}</span>
                            @endif
                        </a>
                    </li>
                @endcan
                @hasanyrole('user')
                    <li class="nav-item menu-open">
                        <a href="#" class="nav-link active">
                            <i class="bi bi-clipboard-plus"></i>
                            <p>Pengajuan<i class="nav-arrow bi bi-chevron-right"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="margin-left: 20px;">
                            <li class="nav-item">
                                <a href="{{ route('pengajuan') }}"
                                    class="nav-link {{ request()->routeIs('pengajuan') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Pengajuan Cuti/Izin</p>
                                    @if ($pengajuanMenungguCount > 0)
                                        <span class="badge bg-danger ms-2">{{ $pengajuanMenungguCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('pengajuan-lembur') }}"
                                    class="nav-link {{ request()->routeIs('pengajuan-lembur') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Pengajuan Lembur</p>
                                    @if ($lemburMenungguCount > 0)
                                        <span class="badge bg-danger ms-2">{{ $lemburMenungguCount }}</span>
                                    @endif
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('dispensasi') }}"
                                    class="nav-link {{ request()->routeIs('dispensasi') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Dispensasi</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('sharing') }}"
                                    class="nav-link {{ request()->routeIs('sharing') ? 'active' : '' }}">
                                    <i class="nav-icon bi bi-circle"></i>
                                    <p>Fee Sharing</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                @endhasanyrole
                @can('slip-gaji-view')
                    <li class="nav-item">
                        <a href="{{ route('slip-gaji') }}"
                            class="nav-link {{ request()->routeIs('slip-gaji') ? 'active' : '' }}">
                            <i class="bi bi-box-arrow-left"></i>
                            <p>Slip Gaji</p>
                        </a>
                    </li>
                @endcan
                @role('admin|hr')
                    @can('manage-user')
                        <li class="nav-item">
                            <a href="{{ route('manage-user') }}"
                                class="nav-link {{ request()->routeIs('manage-user') ? 'active' : '' }}">
                                <i class="bi bi-person-fill-gear"></i>
                                <p>Manage User</p>
                            </a>
                        </li>
                    @endcan
                @endrole

                {{-- Ganti Password --}}
                <li class="nav-item">
                    <a href="{{ route('ganti-password') }}"
                        class="nav-link {{ request()->routeIs('ganti-password') ? 'active' : '' }}">
                        <i class="bi bi-key"></i>
                        <p>Ganti Password</p>
                    </a>
                </li>

                {{-- Logout --}}
                <li class="nav-item">
                    <a href="{{ route('logout') }}"
                        class="nav-link {{ request()->routeIs('logout') ? 'active' : '' }}">
                        <i class="bi bi-box-arrow-left"></i>
                        <p>Logout</p>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
</aside>

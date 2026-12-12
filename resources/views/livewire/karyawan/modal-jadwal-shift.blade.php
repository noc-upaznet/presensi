<div>
    <div wire:ignore.self class="modal fade" id="modalTambahJadwal" tabindex="-1" aria-labelledby="modalTambahJadwalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" style="background-color: var(--bs-body-bg);">
                <div class="modal-header border-bottom" style="color: var(--bs-body-color);">
                    <h5 class="modal-title text-primary fw-bold" id="modalTambahJadwalLabel">Tambah Jadwal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" style="color: var(--bs-body-color);">
                    {{-- Pilih Bulan --}}
                    <div wire:ignore class="mb-3">
                        <label class="form-label fw-semibold">Bulan</label>
                        <input type="month" id="bulan" wire:model="bulan_tahun" class="form-control">
                    </div>

                    {{-- Pilih Karyawan --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Karyawan</label>
                        <select class="form-select" wire:model="selectedKaryawan">
                            <option value="">-- Pilih Karyawan --</option>
                            @foreach ($karyawans ?? [] as $key)
                                <option value="{{ $key->id }}">
                                    {{ $key->nama_karyawan }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Pilih Template --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Template Mingguan</label>
                        <select wire:model="selectedTemplateId" wire:change="fillCalendarFromTemplate"
                            class="form-select">
                            <option value="">-- Pilih Template --</option>
                            @foreach ($templateWeeks as $template)
                                <option value="{{ $template->id }}">{{ $template->nama_template }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Kalender Jadwal --}}
                    <div>
                        <label class="form-label fw-semibold">Kalender</label>
                        <div class="table-responsive">
                            @php $tanggal = 0; @endphp

                            {{-- <table class="table table-bordered" wire:key="kalender-{{ $kalenderVersion }}">
                            <thead>
                                <tr>
                                    <th>Minggu</th>
                                    <th>Senin</th>
                                    <th>Selasa</th>
                                    <th>Rabu</th>
                                    <th>Kamis</th>
                                    <th>Jumat</th>
                                    <th>Sabtu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @for ($i = 0; $i < $jumlahBaris; $i++)
                                    <tr>
                                        @for ($j = 0; $j < 7; $j++)
                                            @php
                                                $cellIndex = $i * 7 + $j;
                                            @endphp

                                            @if ($cellIndex < $hariPertama || $tanggal > $totalHari)
                                                <td></td>
                                            @else
                                                <td>
                                                    <div class="fw-semibold small">{{ $tanggal }}</div>
                                                    <select class="form-select form-select-sm mt-1 text-center" name="shift[{{ $tanggal }}]" wire:model.defer="kalender.{{ $tanggal }}">
                                                        <option value="">-- Pilih Shift --</option>
                                                        @foreach ($jadwalShifts as $shift)
                                                            <option value="{{ $shift->id }}">{{ $shift->nama_shift }}</option>
                                                        @endforeach
                                                    </select>
                                                    @php $tanggal++; @endphp
                                                </td>
                                            @endif
                                        @endfor
                                    </tr>
                                @endfor
                            </tbody>
                        </table> --}}

                            <table class="table table-bordered" wire:key="kalender-{{ $kalenderVersion }}">
                                <thead>
                                    <tr>
                                        <th>Minggu</th>
                                        <th>Senin</th>
                                        <th>Selasa</th>
                                        <th>Rabu</th>
                                        <th>Kamis</th>
                                        <th>Jumat</th>
                                        <th>Sabtu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $dayIndex = 0; @endphp

                                    @for ($i = 0; $i < $jumlahBaris; $i++)
                                        <tr>
                                            @for ($j = 0; $j < 7; $j++)
                                                @php
                                                    $cellIndex = $i * 7 + $j;
                                                @endphp

                                                @if ($cellIndex < $hariPertama || $dayIndex >= $totalHari)
                                                    <td></td>
                                                @else
                                                    @php
                                                        $currentDate = $startDate->copy()->addDays($dayIndex);
                                                        $tanggalFull = $currentDate->format('Y-m-d');
                                                        $tanggalAngka = $currentDate->day;

                                                        $isHoliday = isset($holidays[$tanggalFull]);
                                                        $holidayName = $isHoliday
                                                            ? $holidays[$tanggalFull]['name'] ?? 'Libur Nasional'
                                                            : null;
                                                    @endphp

                                                    <td class="{{ $isHoliday ? 'bg-danger-subtle' : '' }}">
                                                        <div class="fw-semibold small d-flex justify-content-between">
                                                            <span>{{ $tanggalAngka }}</span>
                                                            <small class="text-muted">
                                                                {{ $currentDate->format('M') }}
                                                            </small>
                                                        </div>

                                                        @if ($isHoliday)
                                                            <div class="small text-muted">
                                                                {{ $holidayName }}
                                                            </div>
                                                        @endif

                                                        <select class="form-select form-select-sm mt-1 text-center"
                                                            wire:model.defer="kalender.{{ $tanggalFull }}"
                                                            {{ $isHoliday ? 'disabled' : '' }}>
                                                            <option value="">-- Pilih Shift --</option>
                                                            @foreach ($jadwalShifts as $shift)
                                                                <option value="{{ $shift->id }}">
                                                                    {{ $shift->nama_shift }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </td>

                                                    @php $dayIndex++; @endphp
                                                @endif
                                            @endfor
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
                <div class="modal-footer">
                    {{-- <button type="button" wire:click="store" class="btn btn-primary">Simpan</button> --}}
                    <button type="button" class="btn btn-primary" wire:click='store' wire:loading.attr="disabled"
                        wire:target="store">
                        <div wire:loading wire:target="store" class="spinner-border spinner-border-sm" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <span wire:loading.remove wire:target="store"><i class="fa fa-save"></i> Simpan</span>
                        <span wire:loading wire:target="store">Loading...</span>
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade" id="modalEditJadwal" tabindex="-1" aria-labelledby="modalEditJadwalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" style="background-color: var(--bs-body-bg);">
                <div class="modal-header border-bottom" style="color: var(--bs-body-color);">
                    <h5 class="modal-title text-primary fw-bold" id="modalEditJadwalLabel">Edit Jadwal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" style="color: var(--bs-body-color);">
                    {{-- Pilih Bulan --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Bulan</label>
                        <input type="month" id="bulan2" wire:model="bulan_tahun" class="form-control">
                    </div>
                    {{-- Pilih Karyawan --}}

                    <div class="mb-3">
                        <input type="hidden" wire:model="selectedKaryawan">
                        <label class="form-label fw-semibold">Karyawan</label>

                        <input type="text" class="form-control" value="{{ $namaKaryawan }}" readonly>
                    </div>

                    {{-- Pilih Template --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Template Mingguan</label>
                        <select class="form-select" wire:model="selectedTemplateId"
                            wire:change="fillCalendarFromTemplate">
                            <option>-- Pilih Template --</option>
                            @foreach ($templateWeeks as $template)
                                <option value="{{ $template->id }}" @selected($selectedTemplateId == $template->id)>
                                    {{ $template->nama_template }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Kalender Jadwal --}}
                    <div>
                        <label class="form-label fw-semibold">Kalender</label>
                        <div class="table-responsive">
                            <table class="table table-bordered" wire:key="kalender-{{ $this->bulan_tahun }}">
                                <thead>
                                    <tr>
                                        <th>Minggu</th>
                                        <th>Senin</th>
                                        <th>Selasa</th>
                                        <th>Rabu</th>
                                        <th>Kamis</th>
                                        <th>Jumat</th>
                                        <th>Sabtu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $dayIndex = 0; @endphp

                                    @for ($i = 0; $i < $jumlahBaris; $i++)
                                        <tr>
                                            @for ($j = 0; $j < 7; $j++)
                                                @php
                                                    $cellIndex = $i * 7 + $j;
                                                @endphp

                                                @if ($cellIndex < $hariPertama || $dayIndex >= $totalHari)
                                                    <td></td>
                                                @else
                                                    @php
                                                        $currentDate = $startDate->copy()->addDays($dayIndex);
                                                        $tanggalFull = $currentDate->format('Y-m-d');
                                                        $tanggalAngka = $currentDate->day;

                                                        $isHoliday = isset($holidays[$tanggalFull]);
                                                        $holidayName = $isHoliday
                                                            ? $holidays[$tanggalFull]['name'] ?? 'Libur Nasional'
                                                            : null;
                                                    @endphp

                                                    <td class="{{ $isHoliday ? 'bg-danger-subtle' : '' }}">
                                                        <div class="fw-semibold small d-flex justify-content-between">
                                                            <span>{{ $tanggalAngka }}</span>
                                                            <small class="text-muted">
                                                                {{ $currentDate->format('M') }}
                                                            </small>
                                                        </div>

                                                        @if ($isHoliday)
                                                            <div class="small text-muted">
                                                                {{ $holidayName }}
                                                            </div>
                                                        @endif

                                                        <select class="form-select form-select-sm mt-1 text-center"
                                                            wire:model="kalender.{{ $tanggalFull }}"
                                                            {{ $isHoliday ? 'disabled' : '' }}>
                                                            <option value="">-- Pilih Shift --</option>
                                                            @foreach ($jadwalShifts as $shift)
                                                                <option value="{{ $shift->id }}">
                                                                    {{ $shift->nama_shift }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </td>

                                                    @php $dayIndex++; @endphp
                                                @endif
                                            @endfor
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" wire:click='saveEdit'
                        wire:loading.attr="disabled" wire:target="edit">
                        <div wire:loading wire:target="edit" class="spinner-border spinner-border-sm" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <span wire:loading.remove wire:target="edit"><i class="fa fa-save"></i> Simpan</span>
                        <span wire:loading wire:target="edit">Loading...</span>
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade" id="modalDetailJadwal" tabindex="-1"
        aria-labelledby="modalDetailJadwalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" style="background-color: var(--bs-body-bg);">
                <div class="modal-header border-bottom" style="color: var(--bs-body-color);">
                    <h5 class="modal-title text-primary fw-bold" id="modalDetailJadwalLabel">Detail Jadwal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" style="color: var(--bs-body-color);">
                    {{-- Pilih Bulan --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Bulan</label>
                        <input type="month" id="bulan2" wire:model="bulan_tahun" class="form-control" disabled>
                    </div>
                    {{-- Pilih Karyawan --}}
                    <div class="mb-3">
                        <input type="hidden" wire:model="selectedKaryawan">
                        <label class="form-label fw-semibold">Karyawan</label>

                        <input type="text" class="form-control" value="{{ $namaKaryawan }}" readonly>
                    </div>

                    {{-- Kalender Jadwal --}}
                    <div>
                        <label class="form-label fw-semibold">Kalender</label>
                        <div class="table-responsive">
                            <table class="table table-bordered" wire:key="kalender-{{ $this->bulan_tahun }}">
                                <thead>
                                    <tr>
                                        <th>Minggu</th>
                                        <th>Senin</th>
                                        <th>Selasa</th>
                                        <th>Rabu</th>
                                        <th>Kamis</th>
                                        <th>Jumat</th>
                                        <th>Sabtu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $dayIndex = 0; @endphp

                                    @for ($i = 0; $i < $jumlahBaris; $i++)
                                        <tr>
                                            @for ($j = 0; $j < 7; $j++)
                                                @php
                                                    $cellIndex = $i * 7 + $j;
                                                @endphp

                                                @if ($cellIndex < $hariPertama || $dayIndex >= $totalHari)
                                                    <td></td>
                                                @else
                                                    @php
                                                        $currentDate = $startDate->copy()->addDays($dayIndex);
                                                        $tanggalFull = $currentDate->format('Y-m-d');
                                                        $tanggalAngka = $currentDate->day;

                                                        $isHoliday = isset($holidays[$tanggalFull]);
                                                        $holidayName = $isHoliday
                                                            ? $holidays[$tanggalFull]['name'] ?? 'Libur Nasional'
                                                            : null;

                                                        $statusPresensi = $presensiHadir[$tanggalFull] ?? null;
                                                        $shiftId = $kalender[$tanggalFull] ?? null;

                                                        $cellClass = match (true) {
                                                            in_array($shiftId, [8, 22, 23, 29])
                                                                => 'bg-warning-subtle border border-warning',
                                                            $statusPresensi === 0 => 'bg-success text-white',
                                                            $statusPresensi === 1 => 'bg-danger text-white',
                                                            $statusPresensi === 2 => 'bg-primary text-white',
                                                            default => '',
                                                        };
                                                    @endphp

                                                    <td class="{{ $isHoliday ? 'bg-danger-subtle' : $cellClass }}">
                                                        <div class="fw-semibold small d-flex justify-content-between">
                                                            <span>{{ $tanggalAngka }}</span>
                                                            <small class="text-muted">
                                                                {{ $currentDate->format('M') }}
                                                            </small>
                                                        </div>

                                                        @if ($isHoliday)
                                                            <div class="small text-muted">
                                                                {{ $holidayName }}
                                                            </div>
                                                        @endif

                                                        <select class="form-select form-select-sm mt-1 text-center"
                                                            wire:model="kalender.{{ $tanggalFull }}"
                                                            {{ $isHoliday ? 'disabled' : '' }}>
                                                            <option value="">-- Pilih Shift --</option>
                                                            @foreach ($jadwalShifts as $shift)
                                                                <option value="{{ $shift->id }}">
                                                                    {{ $shift->nama_shift }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </td>

                                                    @php $dayIndex++; @endphp
                                                @endif
                                            @endfor
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h6 class="fw-bold mb-3">Rekap</h6>
                        <div class="row g-3">
                            <div class="col-6 col-md-3">
                                <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
                                    <div class="card-body d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="text-muted small">Izin</div>
                                            <div class="fs-4 fw-semibold">{{ $rekap['izin'] ?? 0 }}</div>
                                        </div>
                                        <i class="bi bi-file-earmark-text fs-4 text-warning"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
                                    <div class="card-body d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="text-muted small">Cuti</div>
                                            <div class="fs-4 fw-semibold">{{ $rekap['cuti'] ?? 0 }}</div>
                                        </div>
                                        <i class="bi bi-calendar-event fs-4 text-info"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="card border-0 shadow-sm h-100 border-start border-4 border-danger">
                                    <div class="card-body d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="text-muted small">Terlambat</div>
                                            <div class="fs-4 fw-semibold">{{ $rekap['terlambat'] ?? 0 }}</div>
                                        </div>
                                        <i class="bi bi-clock-history fs-4 text-danger"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="col-6 col-md-3">
                                <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
                                    <div class="card-body d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="text-muted small">Kehadiran</div>
                                            <div class="fs-4 fw-semibold">{{ $rekap['kehadiran'] ?? 0 }}</div>
                                        </div>
                                        <i class="bi bi-check-circle fs-4 text-success"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade" id="modalLogJadwal" tabindex="-1" aria-labelledby="modalLogJadwalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-secondary text-white">
                    <div>
                        <h5 class="modal-title mb-0" id="modalLogJadwalLabel">
                            <i class="bi bi-clock-history me-1"></i> Riwayat Log Jadwal Shift
                        </h5>
                        @if ($logContextLabel)
                            <small class="opacity-75">{{ $logContextLabel }}</small>
                        @endif
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if (empty($jadwalLogs))
                        <div class="text-center text-muted py-4">
                            Belum ada riwayat perubahan jadwal.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 140px;">Waktu</th>
                                        <th>Karyawan</th>
                                        <th style="width: 90px;">Bulan</th>
                                        <th style="width: 90px;">Aksi</th>
                                        <th style="width: 150px;">Diubah Oleh</th>
                                        <th>Perubahan Shift</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($jadwalLogs as $log)
                                        <tr>
                                            <td class="small text-nowrap">{{ $log['created_at'] }}</td>
                                            <td class="small">{{ $log['karyawan_nama'] }}</td>
                                            <td class="small text-nowrap">{{ $log['bulan_tahun'] }}</td>
                                            <td>
                                                @if ($log['action'] === 'created')
                                                    <span class="badge bg-success">Created</span>
                                                @elseif ($log['action'] === 'updated')
                                                    <span class="badge bg-warning text-dark">Updated</span>
                                                @elseif ($log['action'] === 'deleted')
                                                    <span class="badge bg-danger">Deleted</span>
                                                @else
                                                    <span class="badge bg-secondary">{{ $log['action'] }}</span>
                                                @endif
                                            </td>
                                            <td class="small">{{ $log['updated_by'] }}</td>
                                            <td>
                                                @if (empty($log['changes']))
                                                    <span class="text-muted small">-</span>
                                                @else
                                                    <div class="d-flex flex-wrap gap-1">
                                                        @foreach ($log['changes'] as $change)
                                                            <span class="badge bg-light text-dark border fw-normal">
                                                                <strong>{{ $change['tanggal'] }}</strong>:
                                                                {{ $change['old_shift_name'] }}
                                                                &rarr;
                                                                {{ $change['new_shift_name'] }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modal-confirm-delete" tabindex="-1" wire:ignore.self data-bs-backdrop="static"
        data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Perhatian!</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    Anda yakin ingin menghapus jadwal shift ini?
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-danger" wire:ignore.self id="btn-confirm-delete"
                        wire:loading.attr="disabled">
                        <div wire:loading class="spinner-border spinner-border-sm" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        Ya, Hapus
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const inputBulan = document.getElementById('bulan');
            if (inputBulan && !inputBulan.value) {
                const now = new Date();
                const year = now.getFullYear();
                const month = (now.getMonth() + 1).toString().padStart(2, '0');
                inputBulan.value = `${year}-${month}`;
            }
            inputBulan.addEventListener('change', function() {
                Livewire.dispatch('bulanChanged', {
                    value: this.value
                });
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            const inputBulan = document.getElementById('bulan2');
            if (inputBulan && !inputBulan.value) {
                const now = new Date();
                const year = now.getFullYear();
                const month = (now.getMonth() + 1).toString().padStart(2, '0');
                inputBulan.value = `${year}-${month}`;
            }
            inputBulan.addEventListener('change', function() {
                Livewire.dispatch('bulanChanged', {
                    value: this.value
                });
            });
        });

        Livewire.on('swal', (e) => {
            Swal.fire(e.params);
        });
    </script>
@endpush

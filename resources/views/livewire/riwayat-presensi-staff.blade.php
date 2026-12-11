<div>
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0" style="color: var(--bs-body-color);">Riwayat Presensi Staff</h3>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="#">Home</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Riwayat Presensi Staff</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <div class="card shadow-sm p-4 rounded" style="background-color: var(--bs-body-bg);">
            <div class="mb-4">
                <div class="d-flex justify-content-end gap-2 flex-wrap mb-4">
                    <select class="form-select" wire:model.lazy="filterkaryawan" style="width: 150px;">
                        <option value="">Pilih Karyawan</option>
                        @foreach ($karyawanList as $karyawan)
                            <option value="{{ $karyawan->id }}">{{ $karyawan->nama_karyawan }}</option>
                        @endforeach
                    </select>

                    <select class="form-select" wire:model.lazy="filterStatus" style="width: 150px;">
                        <option value="">Pilih Status</option>
                        <option value="0">Tepat Waktu</option>
                        <option value="1">Terlambat</option>
                        <option value="2">Dispensasi</option>
                    </select>

                    <input type="month" class="form-control" style="width: 150px;" placeholder="Bulan"
                        wire:model.lazy="filterBulan">

                    <input type="date" class="form-control" style="width: 150px;" id="bulanPicker"
                        placeholder="Tanggal" wire:model.lazy="filterTanggal">
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <label>Show <select class="form-select form-select-sm d-inline-block w-auto"
                                wire:model.lazy="perPage">
                                <option>25</option>
                                <option>50</option>
                                <option>100</option>
                            </select> entries per page</label>
                    </div>
                    <div>
                        <input type="search" class="form-control form-control-sm" placeholder="Search..."
                            wire:model.live="search">
                    </div>
                </div>
                @php
                    $divisi = auth()->user()->karyawan->divisi ?? '-';
                @endphp

                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Nama Karyawan</th>
                                <th>Clock In</th>
                                <th>Clock Out</th>
                                <th>Lokasi</th>
                                <th>Old Status</th>
                                <th>Foto Clock In</th>
                                @role('spv-sales|manager-marketing')
                                    <th>Foto Clock Out</th>
                                @endrole
                                <th>Status</th>
                                @role('spv-sales|branch-manager')
                                    <th>Approve</th>
                                @endrole
                                @role('hr')
                                    <th>Action</th>
                                @endrole
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($datas as $key)
                                <tr>
                                    <td>{{ $key->tanggal }}</td>

                                    <td>{{ $key->getUser->nama_karyawan }}</td>

                                    <td>{{ $key->clock_in }}</td>
                                    <td>{{ $key->clock_out }}</td>
                                    <td>
                                        <span>Clock-In :</span>
                                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($key->lokasi_final) }}"
                                            target="_blank" class="badge bg-primary text-decoration-none">
                                            {{ $key->lokasi_final }}
                                        </a>
                                        <br>
                                        <span>Clock-Out :</span>
                                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($key->lokasi_clock_out_final) }}"
                                            target="_blank" class="badge bg-danger text-decoration-none">
                                            {{ $key->lokasi_clock_out_final }}
                                        </a>
                                    </td>
                                    <td>
                                        @switch($key->previous_status)
                                            @case('0')
                                                <span class="badge bg-success">Tepat Waktu</span>
                                            @break

                                            @case('1')
                                                <span class="badge bg-danger">Terlambat</span>
                                            @break

                                            @case('2')
                                                <span class="badge bg-primary">Dispensasi</span>
                                            @break

                                            @default
                                                <span class="badge bg-secondary">Unknown</span>
                                        @endswitch
                                    </td>
                                    <td style="color: var(--bs-body-color);">
                                        @if ($key->file)
                                            @php
                                                $fileUrl = route('file.selfies', encrypt(basename($key->file)));
                                            @endphp
                                            <img src="{{ $fileUrl }}" alt="Bukti"
                                                style="max-width: 100px; cursor: pointer;" data-bs-toggle="modal"
                                                data-bs-target="#modalGambar"
                                                onclick="setModalImage('{{ $fileUrl }}')">
                                        @else
                                            -
                                        @endif
                                    </td>
                                    @role('spv-sales|manager-marketing')
                                        <td style="color: var(--bs-body-color);">
                                            @if ($key->file_clock_out)
                                                @php
                                                    $fileClockOutUrl = route(
                                                        'file.selfies',
                                                        encrypt(basename($key->file_clock_out)),
                                                    );
                                                @endphp
                                                <img src="{{ $fileClockOutUrl }}" alt="Bukti"
                                                    style="max-width: 100px; cursor: pointer;" data-bs-toggle="modal"
                                                    data-bs-target="#modalGambar"
                                                    onclick="setModalImage('{{ $fileClockOutUrl }}')">
                                            @else
                                                -
                                            @endif
                                        </td>
                                    @endrole
                                    <td>
                                        @switch($key->status)
                                            @case('0')
                                                <span class="badge bg-success">Tepat Waktu</span>
                                            @break

                                            @case('1')
                                                <span class="badge bg-danger">Terlambat</span>
                                            @break

                                            @case('2')
                                                <span class="badge bg-primary">Dispensasi</span>
                                            @break

                                            @default
                                                <span class="badge bg-secondary">Unknown</span>
                                        @endswitch
                                    </td>

                                    @role('spv-sales|branch-manager')
                                        <td>
                                            {{-- @if ($key->lokasi_lock == 0) --}}
                                            @if ($key->approve == 0)
                                                <button class="btn btn-success btn-sm mt-2 mb-2"
                                                    wire:click="approve({{ $key->id }})">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                                <button class="btn btn-danger btn-sm"
                                                    wire:click="reject({{ $key->id }})">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            @elseif ($key->approve == 1)
                                                <span class="badge bg-success">Approved</span>
                                            @elseif ($key->approve == 2)
                                                <span class="badge bg-danger">Rejected</span>
                                            @endif
                                            {{-- @endif --}}
                                        </td>
                                    @endrole

                                    @role('hr')
                                        <td>
                                            @can('presensi-edit')
                                                <button class="btn btn-warning btn-sm"
                                                    wire:click="showModal('{{ Crypt::encrypt($key->id) }}')">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                            @endcan
                                        </td>
                                    @endrole
                                </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="text-center text-muted">Data tidak ditemukan</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">
                        {{ $datas->links() }}
                    </div>
                </div>
            </div>
        </div>
        <div wire:ignore.self class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel"
            aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editModalLabel">Edit</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3 container">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" wire:model="status">
                                @foreach ($statusList as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="modal-footer justify-content-center">
                        <button type="button" wire:click="updateStatus" class="btn btn-primary">Simpan</button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal fade" id="modalGambar" tabindex="-1" aria-labelledby="modalGambarLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalGambarLabel">Foto</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body text-center">
                        <img id="modalImage" src="" alt="Bukti" class="img-fluid">
                    </div>
                </div>
            </div>
        </div>
    </div>



    @push('scripts')
        <script>
            Livewire.on('editModal', (event) => {
                $('#editModal').modal(event.action);
            });

            Livewire.on('swal', (e) => {
                Swal.fire(e.params);
            });

            function setModalImage(src) {
                document.getElementById('modalImage').src = src;
            }
        </script>
    @endpush

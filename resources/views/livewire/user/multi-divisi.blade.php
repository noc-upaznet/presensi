<div>
    <div class="mb-4">
        <h4 class="mb-4" style="color: var(--bs-body-color);">Settings</h4>
        <!-- /.card-header -->
    </div>
    <div class="row g-3">
        {{-- Bagian Kiri: Form Pengaturan --}}
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0">
                        {{ $isEdit ? 'Edit Divisi User' : 'Tambah Pengaturan Divisi' }}
                    </h6>
                </div>
                <div class="card-body">
                    <form wire:submit.prevent="save">
                        {{-- Pilih User --}}
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih User</label>
                            <select wire:model="selectedUserId"
                                class="form-select @error('selectedUserId') is-invalid @enderror"
                                @disabled($isEdit)>
                                <option value="">-- Pilih User --</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                            @error('selectedUserId')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Pilih Banyak Divisi (Checkbox) --}}
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Divisi yang Dipegang</label>
                            <div class="border rounded p-2" style="max-height: 250px; overflow-y: auto;">
                                @forelse ($listDivisi as $div)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="{{ $div }}"
                                            id="div-{{ Str::slug($div) }}" wire:model="selectedDivisi">
                                        <label class="form-check-label" for="div-{{ Str::slug($div) }}">
                                            {{ $div }}
                                        </label>
                                    </div>
                                @empty
                                    <small class="text-muted">Belum ada data divisi.</small>
                                @endforelse
                            </div>
                            @error('selectedDivisi')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Tombol Simpan & Batal --}}
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-save me-1"></i> Simpan
                            </button>
                            @if ($isEdit)
                                <button type="button" wire:click="resetForm" class="btn btn-secondary btn-sm">
                                    Batal
                                </button>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Bagian Kanan: Tabel Daftar User & Divisinya --}}
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Daftar User Multi-Divisi</h6>
                </div>
                <div class="card-body">
                    {{-- Filter Length & Search --}}
                    <div class="d-flex justify-content-between mb-3">
                        <div>
                            <select wire:model.live="tableLength" class="form-select form-select-sm">
                                <option value="10">10</option>
                                <option value="25">25</option>
                                <option value="50">50</option>
                            </select>
                        </div>
                        <div>
                            <input type="text" wire:model.live.debounce.300ms="tableSearch"
                                class="form-control form-control-sm" placeholder="Cari nama user...">
                        </div>
                    </div>

                    {{-- Tabel --}}
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th width="5%">No</th>
                                    <th width="30%">Nama User</th>
                                    <th width="20%">Divisi</th>
                                    <th>Divisi yang Dipegang</th>
                                    <th width="15%" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($dataUserDivisi as $index => $item)
                                    <tr>
                                        <td>{{ $dataUserDivisi->firstItem() + $index }}</td>
                                        <td>{{ $item->name }}</td>
                                        <td>
                                            {{ $item->karyawan?->level ?? '-' }} {{ $item->karyawan?->divisi ?? '-' }}
                                        </td>
                                        <td>
                                            @foreach ($divisiMap[$item->id] ?? [] as $row)
                                                <span class="badge bg-info text-dark me-1 mb-1">
                                                    {{ $row->divisi }}
                                                </span>
                                            @endforeach
                                        </td>
                                        <td class="text-center">
                                            <button class="btn btn-sm btn-warning"
                                                wire:click="edit({{ $item->id }})" title="Edit">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <button class="btn btn-sm btn-danger"
                                                wire:click="delete({{ $item->id }})"
                                                wire:confirm="Hapus semua akses divisi untuk user ini?" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">
                                            Belum ada pengaturan divisi user.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-2">
                        {{ $dataUserDivisi->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

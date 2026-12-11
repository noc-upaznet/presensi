<?php

namespace App\Livewire\User;

use App\Models\M_DataKaryawan;
use App\Models\M_Divisi;
use App\Models\M_Entitas;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class MultiDivisi extends Component
{
    use WithPagination, WithoutUrlPagination;

    protected $paginationTheme = 'bootstrap';

    public $selectedUserId = '';
    public $selectedDivisi = [];
    public $tableSearch = '';
    public $tableLength = 10;
    public $isEdit = false;

    public function updatedTableSearch()
    {
        $this->resetPage();
    }

    public function updatedTableLength()
    {
        $this->resetPage();
    }

    public function save()
    {
        $this->validate([
            'selectedUserId' => 'required|exists:users,id',
            'selectedDivisi' => 'required|array|min:1',
        ], [
            'selectedUserId.required' => 'Pilih user terlebih dahulu.',
            'selectedDivisi.required' => 'Pilih minimal satu divisi.',
        ]);

        DB::table('user_divisi')->where('user_id', $this->selectedUserId)->delete();

        $insertData = collect($this->selectedDivisi)->map(fn($divisi) => [
            'user_id'    => $this->selectedUserId,
            'divisi'     => $divisi,
            'created_at' => now(),
            'updated_at' => now(),
        ])->toArray();

        DB::table('user_divisi')->insert($insertData);

        $this->dispatch('swal', params: [
            'title' => 'Berhasil',
            'html'  => 'Pengaturan divisi user berhasil disimpan.',
            'icon'  => 'success',
        ]);

        $this->resetForm();
    }

    public function edit($userId)
    {
        $this->selectedUserId = $userId;
        $this->selectedDivisi = DB::table('user_divisi')
            ->where('user_id', $userId)
            ->pluck('divisi')
            ->toArray();

        $this->isEdit = true;
    }

    public function delete($userId)
    {
        DB::table('user_divisi')->where('user_id', $userId)->delete();

        $this->dispatch('swal', params: [
            'title' => 'Terhapus',
            'html'  => 'Akses divisi user berhasil dihapus.',
            'icon'  => 'success',
        ]);
    }

    public function resetForm()
    {
        $this->reset(['selectedUserId', 'selectedDivisi', 'isEdit']);
    }

    public function render()
    {
        $branch   = session('selected_entitas', 'UHO');
        $branchId = M_Entitas::where('nama', $branch)->value('id');

        $users = User::where('branch_id', $branchId)
            ->where('status', 1)
            ->orderBy('name', 'asc')
            ->get();

        $listDivisi = M_Divisi::orderBy('nama', 'asc')->pluck('nama');

        $userIdsWithDivisi = DB::table('user_divisi')->distinct()->pluck('user_id');

        $dataUserDivisi = User::with('karyawan:id,user_id,divisi,level')
            ->whereIn('id', $userIdsWithDivisi)
            ->where('branch_id', $branchId) // Sinkron dengan entitas yang dipilih
            ->when($this->tableSearch, function ($query) {
                $query->where('name', 'like', '%' . $this->tableSearch . '%');
            })
            ->orderBy('name', 'asc')
            ->paginate($this->tableLength);

        $divisiMap = DB::table('user_divisi')
            ->whereIn('user_id', $dataUserDivisi->pluck('id'))
            ->get()
            ->groupBy('user_id');

        return view('livewire.user.multi-divisi', [
            'users'          => $users,
            'listDivisi'     => $listDivisi,
            'dataUserDivisi' => $dataUserDivisi,
            'divisiMap'      => $divisiMap,
        ]);
    }
}

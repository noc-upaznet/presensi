<?php

namespace App\Livewire\Navigation;

use App\Models\User;
use Livewire\Component;
use App\Models\M_Entitas;
use App\Models\M_DataKaryawan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class Navbar extends Component
{
    public $entitasList = [];
    public $selectedEntitas = null;
    public $roles = [];
    public $currentRole;
    public $showRoleSwitcher = false;

    public function mount()
    {
        $user = Auth::user();

        if ($user) {
            $this->roles = $user->roles->pluck('name')->toArray();

            // Ambil branch milik user
            $branches = $user->branches()
                ->pluck('nama', 'id')
                ->toArray();

            $this->entitasList = $branches;

            // Tentukan default entitas jika session belum diset
            if (session()->has('selected_entitas')) {
                $this->selectedEntitas = session('selected_entitas');
            } elseif ($user->branch_id == 0) {
                $this->selectedEntitas = 'All Branch';
            } else {
                $this->selectedEntitas = $user->branch?->nama ?? '';
                session(['selected_entitas' => $this->selectedEntitas]);
            }
        }
    }
    public function switchRole($role)
    {
        $user = User::find(Auth::id());

        // Gunakan hasRole() agar sesuai dengan kolom 'name' bawaan Spatie
        if (! $user || ! $user->hasRole($role)) {
            session()->flash('error', 'Kamu tidak memiliki role tersebut.');
            return;
        }

        $user->current_role = $role;
        $user->save();

        $this->currentRole = $user->current_role;

        return redirect(request()->header('Referer') ?? '/');
    }

    public function selectEntitas($entitas)
    {
        $user = Auth::user();

        // Validasi akses: jika bukan All Branch (branch_id != 0), pastikan entitas ada di daftar akses user
        if ($user->branch_id != 0 && ! in_array($entitas, $this->entitasList)) {
            session()->flash('error', 'Anda tidak memiliki akses ke entitas tersebut.');
            return;
        }

        $this->selectedEntitas = $entitas;
        Session::put('selected_entitas', $entitas);

        return redirect(request()->header('Referer') ?? '/');
    }

    public function render()
    {
        return view('livewire.navigation.navbar');
    }
}

<?php

namespace App\Livewire\User;

use Illuminate\Support\Facades\Crypt;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;
use Spatie\Permission\Models\Permission;

class Roles extends Component
{
    use WithPagination, WithoutUrlPagination;
    protected $paginationTheme = 'bootstrap';


    public $permissions;
    public $permission_categories;

    public $roleName = '';
    public $selectedPermissions = [];
    public $deleteId = null;
    public $deleteName = '';
    public $tableLength = 25;
    public $tableSearch = '';

    public function showAdd()
    {
        $this->roleName = '';
        $this->selectedPermissions = [];
        $this->dispatch('modal-role', action: 'show');
    }


    public function store()
    {
        $this->validate([
            'roleName' => 'required',
            'selectedPermissions' => 'required',
        ]);

        $role = \Spatie\Permission\Models\Role::create(['name' => $this->roleName]);

        $role->syncPermissions($this->selectedPermissions);


        $this->roleName = '';
        $this->selectedPermissions = [];
        $this->dispatch('update-role');
        $this->dispatch('modal-role', action: 'hide');
    }


    public function showEdit($id)
    {
        $role = \Spatie\Permission\Models\Role::find(Crypt::decrypt($id));
        $this->roleName = $role->name;
        $this->selectedPermissions = $role->permissions->pluck('name')->toArray();
        $this->dispatch('modal-role', action: 'show', method: 'edit', id: $id);
    }

    public function edit($id)
    {
        $this->validate([
            'roleName' => 'required',
            'selectedPermissions' => 'required',
        ]);

        $role = \Spatie\Permission\Models\Role::find(Crypt::decrypt($id));
        $role->name = $this->roleName;
        $role->save();

        $role->syncPermissions($this->selectedPermissions);


        $this->roleName = '';
        $this->selectedPermissions = [];
        $this->dispatch('update-role');
        $this->dispatch('modal-role', action: 'hide');
    }

    public function confirmDelete($id)
    {
        $roleId = is_numeric($id) ? (int) $id : null;

        if ($roleId === null) {
            try {
                $roleId = Crypt::decrypt($id);
            } catch (\Throwable $e) {
                $this->dispatch('swal', params: [
                    'title' => 'Gagal',
                    'icon'  => 'error',
                    'text'  => 'ID role tidak valid.',
                ]);
                return;
            }
        }

        $role = \Spatie\Permission\Models\Role::find($roleId);

        if (! $role) {
            $this->dispatch('swal', params: [
                'title' => 'Gagal',
                'icon'  => 'error',
                'text'  => 'Role tidak ditemukan.',
            ]);
            return;
        }

        $this->deleteId   = $role->id;
        $this->deleteName = $role->name;
        $this->dispatch('modal-confirm-delete-role', action: 'show');
    }

    public function delete($id = null)
    {
        $roleId = $this->deleteId;

        if (! $roleId && $id && $id !== 'undefined') {
            if (is_numeric($id)) {
                $roleId = (int) $id;
            } else {
                try {
                    $roleId = Crypt::decrypt($id);
                } catch (\Throwable $e) {
                    $roleId = null;
                }
            }
        }

        if (! $roleId) {
            $this->dispatch('swal', params: [
                'title' => 'Gagal',
                'icon'  => 'error',
                'text'  => 'Role tidak ditemukan.',
            ]);
            $this->reset(['deleteId', 'deleteName']);
            $this->dispatch('modal-confirm-delete-role', action: 'hide');
            return;
        }

        $role = \Spatie\Permission\Models\Role::find($roleId);

        if (! $role) {
            $this->dispatch('swal', params: [
                'title' => 'Gagal',
                'icon'  => 'error',
                'text'  => 'Role tidak ditemukan.',
            ]);
            $this->reset(['deleteId', 'deleteName']);
            $this->dispatch('modal-confirm-delete-role', action: 'hide');
            return;
        }

        $role->delete();
        $this->reset(['deleteId', 'deleteName']);

        $this->dispatch('swal', params: [
            'title' => 'Role Deleted',
            'icon'  => 'success',
            'text'  => 'Role has been deleted successfully',
        ]);
        $this->dispatch('update-role');
        $this->dispatch('modal-confirm-delete-role', action: 'hide');
    }

    #[On('update-permission')]
    public function mount()
    {

        foreach (Permission::orderBy('name', 'asc')->get() as $key => $permission) {
            preg_match('/^([^-]*)-/', $permission->name, $output_array);
            $this->permission_categories[$key] = $output_array[1];
        }

        $this->permission_categories = array_unique($this->permission_categories);

        foreach ($this->permission_categories as $key => $category) {
            $this->permissions[$category] = Permission::orderBy('name', 'asc')->where('name', 'like', $category . '-%')->get();
        }
    }
    public function updatedTableSearch()
    {
        $this->resetPage();
    }

    public function updatedTableLength()
    {
        $this->resetPage();
    }

    public function render()
    {
        $roles = \Spatie\Permission\Models\Role::query()
            ->when($this->tableSearch, function ($query) {
                $query->where('name', 'like', '%' . $this->tableSearch . '%');
            })
            ->orderBy('name', 'asc')
            ->paginate($this->tableLength);

        return view('livewire.user.roles', ['roles' => $roles]);
    }
}

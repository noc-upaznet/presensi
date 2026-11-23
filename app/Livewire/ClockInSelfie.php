<?php

namespace App\Livewire;

use Carbon\Carbon;
use App\Models\Lokasi;
use Livewire\Component;
use App\Models\M_Jadwal;
use App\Models\M_Presensi;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use App\Models\M_JadwalShift;
use Livewire\WithFileUploads;
use App\Models\M_DataKaryawan;
use App\Models\RoleLokasiModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ClockInSelfie extends Component
{
    use WithFileUploads;
    public $photo;
    public $photo1;
    public $type = 'clock-in';
    public $lokasis;
    public $clockInTime;
    public $tanggal;
    public $lokasiId;
    public float|null $latitude = null;
    public float|null $longitude = null;
    public $lokasisTerdekat = [];
    public $errorMessage = null;
    public $successMessage = null;
    public bool $canClockIn = false;
    public $currentTime;

    public function mount()
    {
        $this->lokasisTerdekat = collect();
        $this->type = request()->get('type', 'clock-in');
        $this->photo = session('selfie_path');
    }

    private function getRoleLokasiKaryawan(?int $karyawanId = null): array
    {
        if (!$karyawanId) {
            $karyawanId = M_DataKaryawan::where('user_id', Auth::id())->value('id');
        }

        if (!$karyawanId) {
            return [
                'has_role'   => false,
                'locked'     => true,
                'lokasi_ids' => [],
            ];
        }

        $roleLokasis = RoleLokasiModel::where('karyawan_id', $karyawanId)->get();

        if ($roleLokasis->isEmpty()) {
            return [
                'has_role'   => false,
                'locked'     => true,
                'lokasi_ids' => [],
            ];
        }

        $locked = (int) ($roleLokasis->first()?->lock ?? 1) === 1;

        $lokasiIds = $roleLokasis->flatMap(function ($role) {
            $raw = $role->lokasi_presensi ?? [];
            if (is_string($raw)) {
                $raw = json_decode($raw, true) ?? [];
            }
            return is_array($raw) ? $raw : [$raw];
        })->filter()->map(fn($id) => (int) $id)->unique()->values()->all();

        return [
            'has_role'   => true,
            'locked'     => $locked,
            'lokasi_ids' => $lokasiIds,
        ];
    }

    #[On('lokasiAwal')]
    public function LokasiAwal($longitude, $latitude)
    {
        $this->latitude = $latitude;
        $this->longitude = $longitude;

        if (!$this->latitude || !$this->longitude) {
            $this->errorMessage = 'Gagal mendapatkan lokasi.';
            $this->successMessage = null;
            $this->canClockIn = false;
            return;
        }

        $roleData = $this->getRoleLokasiKaryawan();

        if (!$roleData['has_role']) {
            $this->lokasisTerdekat = collect();
            $this->canClockIn = false;
            $this->successMessage = null;
            $this->errorMessage = 'Role lokasi Anda tidak ditemukan.';
            $this->dispatch('lokasi-terdekat-diperbarui', lokasi: [], radius: 40);
            return;
        }

        $lokasiLocked = $roleData['locked'];
        $allowedIds   = $roleData['lokasi_ids'];

        if ($lokasiLocked && empty($allowedIds)) {
            $this->lokasisTerdekat = collect();
            $this->canClockIn = false;
            $this->successMessage = null;
            $this->errorMessage = 'Anda belum memiliki lokasi presensi yang ditentukan.';
            $this->dispatch('lokasi-terdekat-diperbarui', lokasi: [], radius: 40);
            return;
        }

        // Hitung jarak HANYA terhadap lokasi yang sesuai role (jika lock = 1)
        $this->hitungLokasiTerdekat($allowedIds, $lokasiLocked);

        $radiusMaks = 0.04; // 40 meter
        $radiusFix = false;

        foreach ($this->lokasisTerdekat as $lokasi) {
            if (!$lokasi) continue;

            $lokasi->lock = $lokasiLocked ? 1 : 0;

            if ($lokasi->jarak <= $radiusMaks && (!$lokasiLocked || in_array((int) $lokasi->id, $allowedIds, true))) {
                $radiusFix = true;
            }
        }

        $this->errorMessage = null;
        $this->successMessage = null;

        if (!$lokasiLocked) {
            $this->canClockIn = true;
            $this->successMessage = 'Lokasi tidak terkunci — Presensi diizinkan di mana saja.';
            $this->dispatch('lokasiStop', message: 'Lokasi tidak terkunci.');
        } elseif ($radiusFix && $lokasiLocked) {
            $this->canClockIn = true;
            $this->successMessage = 'Anda sudah berada di lokasi yang diizinkan.';
            $this->dispatch('lokasiStop');
        } else {
            $this->canClockIn = false;
            $this->errorMessage = 'Anda berada di luar radius lokasi yang diizinkan (maks 40 meter).';
        }

        // Untuk frontend
        $lokasiArray = $this->lokasisTerdekat->filter()->map(function ($lokasi) {
            return [
                'nama_lokasi' => $lokasi->nama_lokasi ?? 'Tidak diketahui',
                'koordinat'   => $lokasi->koordinat ?? '-',
                'jarak'       => round($lokasi->jarak * 1000, 2),
                'lock'        => $lokasi->lock,
            ];
        })->values()->toArray();

        $this->dispatch('lokasi-terdekat-diperbarui', lokasi: $lokasiArray, radius: 40);
    }

    public function reloadLocation()
    {
        sleep(2);
        $this->dispatch('ambilUlangLokasi');
    }

    public function updatedLatitude()
    {
        $this->dispatch('updateMap', $this->latitude, $this->longitude);
        $this->hitungLokasiTerdekat();
    }

    public function updatedLongitude()
    {
        $this->dispatch('updateMap', $this->latitude, $this->longitude);
        $this->hitungLokasiTerdekat();
    }

    public function hitungLokasiTerdekat(?array $allowedIds = null, ?bool $lokasiLocked = null)
    {
        if (!$this->latitude || !$this->longitude) return;

        if (is_null($allowedIds) || is_null($lokasiLocked)) {
            $roleData = $this->getRoleLokasiKaryawan();
            $allowedIds   = $roleData['lokasi_ids'];
            $lokasiLocked = $roleData['locked'];
        }

        $userLat = $this->latitude;
        $userLng = $this->longitude;

        // Jika lock = 1, hanya ambil lokasi yang diizinkan untuk karyawan ini
        if ($lokasiLocked) {
            $daftarLokasi = !empty($allowedIds)
                ? Lokasi::whereIn('id', $allowedIds)->get()
                : collect();
        } else {
            $daftarLokasi = !empty($allowedIds)
                ? Lokasi::whereIn('id', $allowedIds)->get()
                : Lokasi::all();
        }

        $radiusMaks = 0.04; // 40 meter

        $lokasiDalamRadius = collect();
        $lokasiTerdekat = null;
        $jarakTerdekat = null;

        foreach ($daftarLokasi as $lokasi) {
            if (!$lokasi->koordinat) continue;

            $coords = array_map('trim', explode(',', $lokasi->koordinat));
            if (count($coords) < 2) continue;

            $distance = $this->calculateDistance($userLat, $userLng, floatval($coords[0]), floatval($coords[1]));

            if ($distance <= $radiusMaks) {
                $lokasi->jarak = $distance;
                $lokasiDalamRadius->push($lokasi);
            }

            if (is_null($jarakTerdekat) || $distance < $jarakTerdekat) {
                $lokasiTerdekat = $lokasi;
                $lokasiTerdekat->jarak = $distance;
                $jarakTerdekat = $distance;
            }
        }

        if ($lokasiDalamRadius->isNotEmpty()) {
            $this->lokasisTerdekat = $lokasiDalamRadius;
        } elseif ($lokasiTerdekat) {
            $this->lokasisTerdekat = collect([$lokasiTerdekat]);
        } else {
            $this->lokasisTerdekat = collect();
        }
    }

    #[On('photoTaken')]
    public function handlePhotoTaken($photo, $latitude, $longitude, $datetime = null)
    {
        $base64Photo = $photo;
        $datetime = $datetime ?? now()->toDateTimeString();

        if (!$base64Photo) {
            $this->dispatch('lokasiError', ['message' => 'Foto tidak ditemukan.']);
            return;
        }

        $base64Image = preg_replace('#^data:image/\w+;base64,#i', '', $base64Photo);
        $image = base64_decode($base64Image);

        $filename = 'selfie_' . Str::uuid() . '.png';
        Storage::disk('s3')->put('presensi/selfies/' . $filename, $image);

        $this->photo = 'selfies/' . $filename;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->currentTime = $datetime;

        if ($this->type === 'clock-out') {
            $this->clockOut();
            return;
        }

        $this->clockIn();
    }


    public function clockIn()
    {
        $user = Auth::user()->id;
        $karyawanId = M_DataKaryawan::where('user_id', $user)->value('id');
        // dd($karyawanId);
        $tanggal = now()->toDateString();
        $clockInTime = now()->toTimeString();

        // Validasi foto
        if (!$this->photo) {
            session()->flash('error', 'Foto tidak valid atau kosong.');
            return;
        }

        // Validasi koordinat
        if (!$this->latitude || !$this->longitude) {
            session()->flash('error', 'Lokasi tidak tersedia. Aktifkan GPS.');
            return;
        }

        // Ambil data role_lokasi
        $roleLokasi = RoleLokasiModel::where('karyawan_id', $karyawanId)
            ->first();
        // dd($roleLokasi);

        if (!$roleLokasi) {
            session()->flash('error', 'Role lokasi Anda tidak ditemukan.');
            return;
        }

        $lokasiPresensi = $roleLokasi->lokasi_presensi ?? '[]';
        if (is_array($lokasiPresensi)) {
            $lokasiIds = collect($lokasiPresensi)
                ->filter()
                ->values()
                ->toArray();
        } else {
            $lokasiIds = collect(json_decode($lokasiPresensi, true))
                ->filter()
                ->values()
                ->toArray();
        }

        if (empty($lokasiIds)) {
            session()->flash('error', 'Anda belum memiliki lokasi presensi yang ditentukan.');
            return;
        }

        $lock = $roleLokasi->lock ?? 1;
        $lokasiIdTerdekat = null;

        if ($lock == 1) {
            // Jika lock = 1, validasi lokasi dengan radius
            $lokasis = Lokasi::whereIn('id', $lokasiIds)->get();

            if ($lokasis->isEmpty()) {
                session()->flash('error', 'Data lokasi tidak ditemukan.');
                return;
            }

            $radiusMaks = 0.04; // 40 meter
            $dalamRadius = false;

            foreach ($lokasis as $lokasi) {
                if (!$lokasi->koordinat) continue;

                [$latDb, $lngDb] = explode(',', $lokasi->koordinat);
                $latDb = floatval($latDb);
                $lngDb = floatval($lngDb);

                $distance = $this->calculateDistance($this->latitude, $this->longitude, $latDb, $lngDb);
                if ($distance <= $radiusMaks) {
                    $dalamRadius = true;
                    $lokasiIdTerdekat = $lokasi->id;
                    break;
                }
            }

            if (!$dalamRadius) {
                session()->flash('error', 'Anda berada di luar radius lokasi yang diizinkan (maks 40 meter).');
                return;
            }
        } else {
            // Jika lock = 0, ambil salah satu lokasi saja untuk disimpan (misalnya pertama)
            $lokasiIdTerdekat = $this->latitude . ', ' . $this->longitude;
        }

        // Ambil jadwal shift
        $hari = 'd' . now()->day;
        $bulanTahun = now()->format('Y-m');
        $jadwal = M_Jadwal::where('karyawan_id', $karyawanId)
            ->where('bulan_tahun', $bulanTahun)
            ->first();

        $shiftId = $jadwal?->{$hari};
        $shift = M_JadwalShift::find($shiftId);

        $status = 0;
        if ($shift && $shift->jam_masuk) {
            $workHourShift = Carbon::parse($shift->jam_masuk)->addSeconds(60);
            $currentTime = Carbon::parse($clockInTime);
            if ($currentTime->gt($workHourShift)) {
                $status = 1;
            }

            $getPoints = false;
            $limitTime = $workHourShift->copy()->subMinutes(15);

            if ($currentTime->lte($limitTime)) {
                $getPoints = true;
            }
        }

        $sudahPresensi = M_Presensi::where('user_id', $karyawanId)
            ->where('tanggal', $tanggal)
            ->exists();

        if ($sudahPresensi) {
            session()->flash('error', 'Anda sudah clock-in hari ini.');
            return;
        }

        $data = [
            'user_id' => $karyawanId,
            'tanggal' => $tanggal,
            'clock_in' => $clockInTime,
            'clock_out' => "00:00:00",
            'lokasi' => json_encode([$lokasiIdTerdekat]),
            'lokasi_lock' => $lock,
            'file' => $this->photo,
            'status' => $status,
        ];
        // dd($data);

        M_Presensi::create($data);

        if ($getPoints) {
            M_DataKaryawan::where('id', $karyawanId)
                ->increment('poin', 1);
        }

        $this->reset(['photo']);
        return redirect()->route('clock-in');
    }

    public function clockOut()
    {
        $userId = Auth::id();

        $karyawanId = M_DataKaryawan::where('user_id', $userId)
            ->value('id');

        if (!$karyawanId) {
            session()->flash('error', 'Data karyawan tidak ditemukan.');
            return;
        }

        if (!$this->photo) {
            session()->flash('error', 'Selfie clock-out tidak ditemukan.');
            return;
        }

        if (!$this->latitude || !$this->longitude) {
            session()->flash('error', 'Lokasi tidak tersedia. Aktifkan GPS.');
            return;
        }

        $today = today();

        $presensi = M_Presensi::where('user_id', $karyawanId)
            ->whereDate('tanggal', '>=', $today->copy()->subDay())
            ->whereDate('tanggal', '<=', $today)
            ->where('clock_in', '!=', '00:00:00')
            ->where(function ($query) {
                $query->where('clock_out', '00:00:00')
                    ->orWhereNull('clock_out');
            })
            ->orderByDesc('tanggal')
            ->first();

        if (!$presensi) {
            session()->flash(
                'error',
                'Presensi yang dapat di-clock-out tidak ditemukan.'
            );
            return;
        }

        // Ambil role lokasi karyawan
        $roleLokasis = RoleLokasiModel::where('karyawan_id', $karyawanId)->get();

        if ($roleLokasis->isEmpty()) {
            session()->flash('error', 'Role lokasi Anda tidak ditemukan.');
            return;
        }

        $lock = $roleLokasis->first()?->lock ?? 1;
        $lokasiClockOut = null;

        if ($lock == 1) {
            // Parsing lokasi_presensi (aman untuk format array maupun JSON string)
            $lokasiIds = $roleLokasis->flatMap(function ($role) {
                $raw = $role->lokasi_presensi ?? [];
                if (is_string($raw)) {
                    $raw = json_decode($raw, true) ?? [];
                }
                return is_array($raw) ? $raw : [$raw];
            })->filter()->unique()->values()->all();

            if (empty($lokasiIds)) {
                session()->flash('error', 'Lokasi presensi tidak ditemukan.');
                return;
            }

            $lokasis = Lokasi::whereIn('id', $lokasiIds)->get();

            if ($lokasis->isEmpty()) {
                session()->flash('error', 'Data lokasi tidak ditemukan.');
                return;
            }

            $radiusMaks = 0.04; // 40 meter
            $dalamRadius = false;
            $jarakTerdekat = PHP_FLOAT_MAX;

            foreach ($lokasis as $lokasi) {
                if (!$lokasi->koordinat) continue;

                $coords = array_map('trim', explode(',', $lokasi->koordinat));
                if (count($coords) < 2) continue;

                $latDb = floatval($coords[0]);
                $lngDb = floatval($coords[1]);

                $distance = $this->calculateDistance($this->latitude, $this->longitude, $latDb, $lngDb);
                if ($distance <= $radiusMaks && $distance < $jarakTerdekat) {
                    $dalamRadius = true;
                    $jarakTerdekat = $distance;
                    $lokasiClockOut = $lokasi->id;
                }
            }

            if (!$dalamRadius) {
                session()->flash('error', 'Anda berada di luar radius lokasi yang diizinkan (maks 40 meter).');
                return;
            }
        } else {
            // lock == 0: langsung simpan koordinat lat, lng
            $lokasiClockOut = $this->latitude . ', ' . $this->longitude;
        }

        $presensi->update([
            'clock_out' => now()->toTimeString(),
            'lokasi_clock_out' => $lokasiClockOut,
            'file_clock_out' => $this->photo,
        ]);

        $this->reset(['photo']);
        return redirect()->route('clock-in');
    }

    public function removePhoto()
    {
        if ($this->photo && Storage::disk('public')->exists($this->photo)) {
            Storage::disk('public')->delete($this->photo);
        }

        $this->photo = null;

        // Hapus session supaya foto sebelumnya gak muncul lagi
        session()->forget($this->photo);
    }

    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371; // Radius bumi dalam kilometer

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c; // Jarak dalam kilometer
    }

    public function render()
    {
        return view('livewire.clock-in-selfie');
    }
}

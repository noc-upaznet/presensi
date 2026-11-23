<?php

namespace App\Livewire;

use App\Livewire\Karyawan\Pengajuan\Dispensasi;
use Carbon\Carbon;
use App\Models\Lokasi;
use Livewire\Component;
use App\Models\M_Jadwal;
use App\Models\M_Presensi;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use App\Models\M_JadwalShift;
use App\Models\M_DataKaryawan;
use App\Models\M_Dispensation;
use App\Models\M_ListQuestion;
use App\Models\RoleLokasiModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ClockIn extends Component
{
    public $userName;
    public $photo;
    public $jamMasuk = '-';
    public $jamKeluar = '-';
    public $hasClockedIn;
    public $hasClockedOut;
    public $hasPendingClockOut;
    public float|null $latitude = null;
    public float|null $longitude = null;
    public $lokasis;
    public $lokasiId;
    public $divisi;
    public $level;
    public $entitas;
    public $poin;

    public $question;
    public $options = [];
    public $correct_answer;
    public $user_answer = null;
    public $isCorrect = false;

    public $correctCount = 0;
    public $requiredCorrect = 3;

    public $showPoin = false;

    public $shouldRedirect = false;
    public $questionKey = null;

    public $usedQuestionIds = [];
    public $questionId = null;
    public array $questionSlots = [];
    public $canClockOut;
    public $hasDispensation;

    public $isSelfieClockOut = false;

    protected $listeners = ['photoTaken' => 'handlePhoto', 'refreshTable' => 'refresh'];

    public function mount()
    {
        if (!Auth::check()) {
            session(['redirect_after_login' => url()->current()]);
            return redirect()->to(route('login'));
        }

        $user = Auth::user();
        $this->userName = $user->name ?? 'Guest';

        // 🔹 Ambil karyawan sekali saja
        $karyawan = M_DataKaryawan::where('user_id', $user->id)->first();
        $karyawanId = $karyawan?->id;

        $this->divisi  = $karyawan?->divisi;
        $this->level   = $karyawan?->level;
        $this->poin    = $karyawan?->poin;
        $this->entitas = $karyawan?->entitas;

        $entitas = strtoupper(trim($this->entitas ?? ''));
        $divisi  = strtoupper(trim($this->divisi ?? ''));

        $this->isSelfieClockOut =
            (
                in_array($entitas, ['UNR', 'UGR'], true)
                && $divisi === 'SALES MARKETING'
            )
            || (
                $entitas === 'UNR'
                && $divisi === 'GENERAL OPERATION'
            );

        $this->showPoin =
            in_array(strtolower($this->divisi), ['teknisi'], true) &&
            in_array(strtolower($this->level), ['staff'], true) &&
            in_array(strtolower($this->entitas), ['unr'], true);

        $now = now();
        $hari = 'd' . $now->day;
        $bulanTahun = $now->format('Y-m');

        // 🔹 Jadwal + shift
        $jadwal = M_Jadwal::where('karyawan_id', $karyawanId)
            ->where('bulan_tahun', $bulanTahun)
            ->first();

        $shift = M_JadwalShift::find($jadwal?->{$hari});

        $this->jamMasuk  = $shift?->jam_masuk ?? '00:00:00';
        $this->jamKeluar = $shift?->jam_pulang ?? '00:00:00';

        $this->refreshClockStatus();

        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();

        // 🔹 Ambil 2 hari sekaligus
        $presensis = M_Presensi::where('user_id', $karyawanId)
            ->whereIn('tanggal', [$today, $yesterday])
            ->get()
            ->keyBy('tanggal');

        $presensiToday = $presensis[$today] ?? null;
        $presensiYesterday = $presensis[$yesterday] ?? null;

        if ($presensiToday && $presensiToday->clock_in !== '00:00:00' && $presensiToday->clock_out === '00:00:00') {
            $this->hasClockedIn = true;
            $this->hasClockedOut = false;
            $this->hasPendingClockOut = false;
        } elseif ($presensiYesterday && $presensiYesterday->clock_in !== '00:00:00' && $presensiYesterday->clock_out === '00:00:00') {
            $this->hasClockedIn = true;
            $this->hasClockedOut = false;
            $this->hasPendingClockOut = true;
        } else {
            $this->hasClockedIn  = $presensiToday?->clock_in && $presensiToday->clock_in !== '00:00:00';
            $this->hasClockedOut = $presensiToday?->clock_out && $presensiToday->clock_out !== '00:00:00';
            $this->hasPendingClockOut = false;
        }

        if ($this->jamMasuk === '00:00:00' && $this->jamKeluar === '00:00:00') {
            session()->flash('error', 'Jadwal hari ini libur.');
        }
    }

    private function refreshClockStatus()
    {
        $userId = Auth::id();

        $karyawanId = M_DataKaryawan::where('user_id', $userId)->value('id');

        $hasDispensation = M_Dispensation::where('karyawan_id', $karyawanId)
            ->where('type', 2)
            ->whereDate('date', today())
            ->where('status', 1)
            ->exists();

        $this->hasDispensation = $hasDispensation;
        $this->canClockOut = $hasDispensation;

        if (
            !empty($this->jamKeluar) &&
            $this->jamKeluar !== '-' &&
            $this->jamKeluar !== '00:00:00'
        ) {
            $jamPulang = Carbon::today()->setTimeFromTimeString($this->jamKeluar);

            $this->canClockOut = $hasDispensation || now()->gte($jamPulang);
        }
    }

    public function showCamera()
    {
        // Emit event untuk membuka kamera
        // $this->dispatch('cameraModal', action: 'show');
        return redirect()->route('clock-in-selfie');
    }

    #[On('photoTaken')]
    public function handlePhotoTaken($photo)
    {
        $base64Image = preg_replace('#^data:image/\w+;base64,#i', '', $photo);
        $image = base64_decode($base64Image);

        $filename = 'selfie_' . Str::uuid() . '.png';
        Storage::disk('public')->put('selfies/' . $filename, $image);

        $this->photo = 'selfies/' . $filename;
        // dd($path);

        // Redirect ke halaman clock-in-selfie dengan query param
        return redirect()->to('/clock-in-selfie')->with('selfie_path', $this->photo);
    }

    protected function resetQuestionSlots()
    {
        $this->questionSlots = ['umum', 'umum', 'divisi'];
    }

    public function loadRandomQuestion()
    {
        if (empty($this->questionSlots)) {
            $this->resetQuestionSlots();
        }

        $slotIndex = array_rand($this->questionSlots);
        $slotType = $this->questionSlots[$slotIndex];
        unset($this->questionSlots[$slotIndex]);
        $this->questionSlots = array_values($this->questionSlots);

        $karyawan = M_DataKaryawan::where('user_id', auth()->id())->first();
        $divisi = $karyawan?->divisi;

        $query = M_ListQuestion::with('answers');

        if ($slotType === 'divisi' && !empty($divisi)) {
            $query->where('divisi', $divisi);
        } else {
            $query->whereNull('divisi');
        }

        if (!empty($this->usedQuestionIds)) {
            $query->whereNotIn('id', $this->usedQuestionIds);
        }

        $q = $query->inRandomOrder()->first();

        if (!$q) {
            $fallbackQuery = M_ListQuestion::with('answers');

            if ($slotType === 'divisi' && !empty($divisi)) {
                $fallbackQuery->whereNull('divisi');
            } else {
                $fallbackQuery->where('divisi', $divisi);
            }

            if (!empty($this->usedQuestionIds)) {
                $fallbackQuery->whereNotIn('id', $this->usedQuestionIds);
            }

            $q = $fallbackQuery->inRandomOrder()->first();
        }

        if (!$q) {
            $this->usedQuestionIds = [];
            $this->resetQuestionSlots();
            return $this->loadRandomQuestion();
        }

        $this->questionId = $q->id;
        $this->question = $q->name;

        $shuffled = $q->answers->shuffle();
        $this->options = $shuffled->pluck('name')->values()->toArray();

        $correct = $q->answers->firstWhere('is_correct', 1);
        $this->correct_answer = $correct?->name;

        $this->user_answer = null;

        $this->questionKey = $this->questionId . '-' . Str::random(6);

        $this->usedQuestionIds[] = $this->questionId;
    }

    public function nextQuestion()
    {
        if (empty($this->user_answer)) {
            session()->flash('error', 'Jawab pertanyaan terlebih dahulu.');
            return;
        }

        if ($this->user_answer === $this->correct_answer) {
            $this->correctCount++;
        } else {
        }

        $this->user_answer = null;
        if ($this->correctCount < $this->requiredCorrect) {
            $this->loadRandomQuestion();
        }
    }

    public function showClockOutModal()
    {
        $this->loadRandomQuestion();

        $this->dispatch('clockOutModal', action: 'show');
    }

    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371; // radius bumi dalam kilometer

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c; // hasil jarak dalam kilometer
    }

    protected function getRandomSwalMessage(): array
    {
        $messages = [
            [
                'title' => 'Kerja Bagus Hari Ini! 🎉',
                'text'  => 'Saatnya istirahat. Sampai jumpa besok!',
                'icon'  => 'success',
            ],
            [
                'title' => 'Clock-Out Berhasil ✔',
                'text'  => 'Terima kasih atas kontribusi Anda hari ini.',
                'icon'  => 'success',
            ],
            [
                'title' => 'Good Job! ✨',
                'text'  => 'Istirahat yang cukup, ya!',
                'icon'  => 'success',
            ],
            [
                'title' => 'Selesai! 💪',
                'text'  => 'Satu langkah lebih dekat menuju tujuan Anda.',
                'icon'  => 'success',
            ],
            [
                'title' => 'Done ✔',
                'text'  => 'Sampai ketemu besok, tetap semangat!',
                'icon'  => 'success',
            ],
            [
                'title' => 'Clock-Out! 😎',
                'text'  => 'Sekarang waktunya rileks sejenak.',
                'icon'  => 'success',
            ],
        ];

        return $messages[array_rand($messages)];
    }

    public function clockOut()
    {
        if ($this->correctCount < $this->requiredCorrect) {

            if (is_null($this->user_answer)) {
                session()->flash('error', 'Jawab pertanyaan terlebih dahulu sebelum clock-out.');
            }

            return;
        }
        $userId = Auth::user()->id;
        $karyawanId = M_DataKaryawan::where('user_id', $userId)->value('id');

        $now = \Carbon\Carbon::now();
        $tanggalSekarang = $now->toDateString();
        $clockOutTime = $now->toTimeString();
        $yesterday = $now->copy()->subDay()->toDateString();

        if (!$this->latitude || !$this->longitude) {
            session()->flash('error', 'Lokasi tidak tersedia. Aktifkan GPS.');
            return;
        }

        $presensiToday = M_Presensi::where('user_id', $karyawanId)
            ->where('tanggal', $tanggalSekarang)
            ->first();

        $presensiToUpdate = null;
        $isPending = false;

        if ($presensiToday && $presensiToday->clock_in !== '00:00:00' && $presensiToday->clock_out === '00:00:00') {
            $presensiToUpdate = $presensiToday;
        } else {
            $presensiYesterday = M_Presensi::where('user_id', $karyawanId)
                ->where('tanggal', $yesterday)
                ->where('clock_in', '!=', '00:00:00')
                ->where('clock_out', '00:00:00')
                ->first();

            if ($presensiYesterday) {
                $presensiToUpdate = $presensiYesterday;
                $isPending = true;
            }
        }

        if (!$presensiToUpdate) {
            session()->flash('error', 'Tidak ada presensi yang dapat di-clock-out (hari ini atau kemarin).');
            return;
        }

        // Pastikan belum di-update oleh proses lain (safety)
        if ($presensiToUpdate->clock_out !== '00:00:00') {
            session()->flash('error', 'Presensi sudah di-clock-out sebelumnya.');
            return;
        }

        // CEK JAM PULANG
        $tanggalPresensi = \Carbon\Carbon::parse($presensiToUpdate->tanggal);
        $days = 'd' . $tanggalPresensi->day;
        $bulanTahun = $tanggalPresensi->format('Y-m');

        $jadwal = M_Jadwal::where('karyawan_id', $karyawanId)
            ->where('bulan_tahun', $bulanTahun)
            ->first();

        $shiftId = $jadwal?->{$days};
        $shift = $shiftId ? M_JadwalShift::find($shiftId) : null;

        $hasDispensation = M_Dispensation::where('karyawan_id', $karyawanId)
            ->where('type', 2)
            ->where('status', 1)
            ->whereDate('date', $tanggalPresensi->toDateString())
            ->exists();

        // Clock-out tertunda maksimal H+1
        $selisihHari = $tanggalPresensi->copy()->startOfDay()->diffInDays(now()->startOfDay());

        if ($selisihHari > 1) {
            session()->flash('error', 'Clock-out tertunda maksimal 1 hari setelah tanggal presensi.');
            return;
        }

        if (
            !$isPending &&
            !$hasDispensation &&
            $shift &&
            !empty($shift->jam_pulang) &&
            $shift->jam_pulang !== '00:00:00' &&
            $shift->jam_pulang !== '-'
        ) {
            $jamPulangShift = Carbon::parse(
                $tanggalPresensi->format('Y-m-d') . ' ' . $shift->jam_pulang
            );

            if (now()->lt($jamPulangShift)) {
                session()->flash(
                    'error',
                    'Belum waktu pulang. Anda baru bisa clock-out setelah jam ' .
                        $jamPulangShift->format('H:i') . '.'
                );
                return;
            }
        }

        // Ambil role lokasi dan cek radius
        $roleLokasis = RoleLokasiModel::where('karyawan_id', $karyawanId)->get();
        $lock = $roleLokasis->first()?->lock ?? 1;

        if ($lock == 1) {
            $lokasiIds = $roleLokasis->pluck('lokasi_presensi')->flatten()->unique()->values()->all();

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
            $lokasiIdTerdekat = null;

            foreach ($lokasis as $lokasi) {
                if (!$lokasi->koordinat) continue;

                [$latDb, $lngDb] = array_map('trim', explode(',', $lokasi->koordinat));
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
            $lokasiIdTerdekat = $this->latitude . ', ' . $this->longitude;
        }

        $presensiToUpdate->update([
            'clock_out' => $clockOutTime,
            'lokasi_clock_out' => $lokasiIdTerdekat,
        ]);

        $swal = $this->getRandomSwalMessage();

        $this->dispatch(
            'swal',
            title: $swal['title'],
            icon: $swal['icon'],
            text: $swal['text'],
            timer: 3000,
            showConfirmButton: false,
        );
    }

    public function showClockOutSelfie()
    {
        $this->refreshClockStatus();

        if ($this->correctCount < $this->requiredCorrect) {
            $this->dispatch(
                'swal',
                title: 'Gagal!',
                icon: 'warning',
                text: 'Jawab pertanyaan terlebih dahulu sebelum clock-out.',
                showConfirmButton: true,
            );
            return;
        }

        if (!$this->canClockOut && !$this->hasPendingClockOut) {
            $jamPulang = (!empty($this->jamKeluar) && $this->jamKeluar !== '00:00:00' && $this->jamKeluar !== '-')
                ? Carbon::parse($this->jamKeluar)->format('H:i')
                : '-';

            $pesan = 'Belum waktu pulang. Anda baru bisa clock-out setelah jam ' . $jamPulang . '.';

            session()->flash('error', $pesan);
            $this->dispatch(
                'swal',
                title: 'Belum Waktu Pulang!',
                icon: 'warning',
                text: $pesan,
                timer: 3500,
                showConfirmButton: true,
            );
            return;
        }

        return redirect()->route('clock-in-selfie', [
            'type' => 'clock-out',
        ]);
    }

    public function render()
    {
        $this->refreshClockStatus();
        $datas = M_Presensi::where('user_id', Auth::id())->orderBy('created_at', 'desc')->get();
        return view('livewire.clock-in', [
            'datas' => $datas,
        ]);
    }
}

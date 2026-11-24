<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class RiwayatPresensiExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    protected $datas;
    protected $statusList;
    private $rowNumber = 0;

    public function __construct($datas, $statusList)
    {
        $this->datas      = $datas;
        $this->statusList = $statusList;
    }

    public function collection()
    {
        return $this->datas;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Karyawan',
            'Tanggal',
            'Waktu Presensi',
            'Status',
        ];
    }

    public function map($item): array
    {
        return [
            ++$this->rowNumber,
            $item->getUser->nama_karyawan ?? $item->getUser->name ?? '-',
            Carbon::parse($item->tanggal)->format('d-m-Y'),
            Carbon::parse($item->created_at)->format('H:i:s'),
            $this->statusList[$item->status] ?? '-',
        ];
    }
}

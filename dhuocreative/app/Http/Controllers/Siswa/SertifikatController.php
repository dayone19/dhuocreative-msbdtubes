<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Services\SertifikatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SertifikatController extends Controller
{
    public function __construct(private SertifikatService $sertifikat)
    {
    }

    public function index()
    {
        $idSiswa = auth()->id();

        $daftar = $this->sertifikat->daftar()
            ->where('s.id_siswa', $idSiswa)
            ->where('s.file_sertifikat', '<>', '')
            ->orderByDesc('s.tanggal_upload')
            ->get();

        // Angka ringkasan (silakan ubah definisinya kalau kurang pas):
        // - Sertifikat Diperoleh : jumlah sertifikat milik siswa
        // - Kursus Selesai       : projek yang nilainya >= batas lulus
        // - Dalam Proses         : projek yang sudah dikumpulkan tapi belum lulus / belum dinilai
        $jumlahSertifikat = $daftar->count();

        $kursusSelesai = DB::table('nilai as n')
            ->join('pengumpulan_tugas as p', 'p.id_pengumpulan', '=', 'n.id_pengumpulan')
            ->join('tugas as t', 't.id_tugas', '=', 'p.id_tugas')
            ->where('t.tipe', 'projek')
            ->where('p.id_siswa', $idSiswa)
            ->where('n.nilai', '>=', SertifikatService::NILAI_MINIMAL)
            ->distinct()
            ->count('p.id_pengumpulan');

        $totalProjek = DB::table('pengumpulan_tugas as p')
            ->join('tugas as t', 't.id_tugas', '=', 'p.id_tugas')
            ->where('t.tipe', 'projek')
            ->where('p.id_siswa', $idSiswa)
            ->count();

        $dalamProses = max($totalProjek - $kursusSelesai, 0);

        // Bentuk data mengikuti variabel yang dipakai blade siswa
        $sertifikat = $daftar->map(function ($r) {
            $ext = strtolower(pathinfo($r->file_sertifikat, PATHINFO_EXTENSION));

            return (object) [
                'nama_projek'   => $r->nama_projek,
                'nama_tentor'   => $r->nama_tentor ?? 'Tentor',
                'tanggal_teks'  => $this->sertifikat->tanggalTeks($r->tanggal_pengumpulan),
                'nomor'         => $this->sertifikat->nomor($r),
                'adalah_gambar' => in_array($ext, ['jpg', 'jpeg', 'png'], true),
                'url'           => route('siswa.sertifikat.file', ['sertifikat' => $r->id_sertifikat]),
                'url_unduh'     => route('siswa.sertifikat.file', ['sertifikat' => $r->id_sertifikat, 'download' => 1]),
                'label_unduh'   => 'Unduh Sertifikat',
            ];
        })->values();

        return view('siswa.sertifikat', compact(
            'sertifikat',
            'jumlahSertifikat',
            'kursusSelesai',
            'dalamProses'
        ));
    }

    /** Hanya sertifikat milik siswa yang sedang login yang bisa dibuka. */
    public function file(Request $request, $idSertifikat)
    {
        $d = $this->sertifikat->ambil($idSertifikat, auth()->id());

        return $this->sertifikat->berkas($d, $request->has('download'));
    }
}
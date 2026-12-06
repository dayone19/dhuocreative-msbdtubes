<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Services\SertifikatService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Menggantikan controller lama yang upload file manual.
 * Method lama simpan() dan update() sudah tidak dipakai.
 */
class SertifikatController extends Controller
{
    public function __construct(private SertifikatService $sertifikat)
    {
    }

    public function index()
    {
        // Tabel utama: semua sertifikat yang sudah terbit (bentuk data sama seperti versi lama)
        $daftar = $this->sertifikat->daftar()
            ->orderByDesc('s.tanggal_upload')
            ->get();

        $sertifikat = $daftar->map(function ($s) {
            $pengumpulan = Carbon::parse($s->tanggal_pengumpulan);
            $terbit      = Carbon::parse($s->tanggal_upload);

            $fileName   = basename($s->file_sertifikat);
            $namaTampil = preg_replace('/^\d+\_/', '', $fileName);
            $ext        = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $fileType = match ($ext) {
                'pdf'         => 'application/pdf',
                'jpg', 'jpeg' => 'image/jpeg',
                'png'         => 'image/png',
                default       => 'application/octet-stream',
            };

            return [
                'id'          => $s->id_sertifikat,
                'studentId'   => (string) $s->id_siswa,
                'student'     => $s->nama_siswa,
                'tentor'      => $s->nama_tentor ?? 'Tentor',
                'exam'        => $s->nama_projek,
                'nomor'       => $this->sertifikat->nomor($s),
                'status'      => $s->status,
                'examDate'    => $pengumpulan->format('d/m/Y'),
                'dateISO'     => $pengumpulan->format('Y-m-d'),
                'uploadDate'  => $terbit->format('d/m/Y H:i'),
                'year'        => (string) $pengumpulan->year,
                'fileName'    => $namaTampil,
                'fileUrl'     => route('operator.sertifikat.file', ['sertifikat' => $s->id_sertifikat]),
                'downloadUrl' => $s->status === 'terbit'
                    ? route('operator.sertifikat.file', ['sertifikat' => $s->id_sertifikat, 'download' => 1])
                    : null,
                'fileType'    => $fileType,
            ];
        })->values();

        $years = $sertifikat->pluck('year')->unique()->sortDesc()->values();

        // Isi modal "Terbitkan Sertifikat": otomatis semua projek bernilai >= batas lulus yang belum punya sertifikat
        $menunggu = $this->sertifikat->kandidat()
            ->orderBy('u.nama')
            ->get();

        return view('operator.sertifikat', [
            'sertifikat'   => $sertifikat,
            'years'        => $years,
            'menunggu'     => $menunggu,
            'nilaiMinimal' => SertifikatService::NILAI_MINIMAL,
        ]);
    }

    public function terbitkan(Request $request)
    {
        $request->validate(
            ['ids' => 'required|array|min:1', 'ids.*' => 'integer'],
            ['ids.required' => 'Pilih minimal satu siswa dulu.']
        );

        try {
            $jumlah = $this->sertifikat->terbitkan($request->input('ids'));
        } catch (Throwable $e) {
            report($e); // tercatat di storage/logs/laravel.log

            // Pesan "abort(...)" (mis. library PDF belum terpasang) selalu ditampilkan.
            // Error lain hanya detail kalau APP_DEBUG=true.
            $pesan = ($e instanceof HttpException || config('app.debug'))
                ? $e->getMessage()
                : 'Terjadi kesalahan di server. Cek storage/logs/laravel.log.';

            return back()->withErrors(['ids' => 'Gagal menerbitkan sertifikat: ' . $pesan]);
        }

        if ($jumlah === 0) {
            return back()->withErrors(['ids' => 'Tidak ada sertifikat yang diterbitkan (siswa belum memenuhi syarat atau sudah punya sertifikat).']);
        }

        return back()->with('success', "{$jumlah} sertifikat berhasil diterbitkan.");
    }

    public function cabut($idSertifikat)
    {
        $this->sertifikat->cabut($idSertifikat);

        return back()->with('success', 'Sertifikat dicabut.');
    }

    public function terbitUlang($idSertifikat)
    {
        try {
            $this->sertifikat->terbitUlang($idSertifikat);
        } catch (Throwable $e) {
            report($e);

            $pesan = ($e instanceof HttpException || config('app.debug'))
                ? $e->getMessage()
                : 'Terjadi kesalahan di server. Cek storage/logs/laravel.log.';

            return back()->withErrors(['ids' => 'Gagal menerbitkan ulang: ' . $pesan]);
        }

        return back()->with('success', 'Sertifikat diterbitkan ulang.');
    }

    /** Tampil di browser; tambahkan ?download untuk mengunduh. */
    public function file(Request $request, $idSertifikat)
    {
        // operator boleh melihat juga yang berstatus dicabut
        $d = $this->sertifikat->ambil($idSertifikat, null, true);

        return $this->sertifikat->berkas($d, $request->has('download'));
    }
}
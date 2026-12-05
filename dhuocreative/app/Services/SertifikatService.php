<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Logika sertifikat yang dipakai bersama oleh controller Operator dan Siswa.
 * Memakai tabel `sertifikat` yang sudah ada (+ kolom id_pengumpulan).
 */
class SertifikatService
{
    /** Nilai projek minimal supaya masuk daftar "Menunggu diterbitkan". */
    public const NILAI_MINIMAL = 85;

    /**
     * Projek (tugas bertipe 'projek') yang nilainya >= batas lulus
     * dan BELUM punya sertifikat.
     */
    public function kandidat()
    {
        return DB::table('nilai as n')
            ->join('pengumpulan_tugas as p', 'p.id_pengumpulan', '=', 'n.id_pengumpulan')
            ->join('tugas as t', 't.id_tugas', '=', 'p.id_tugas')
            ->join('users as u', 'u.id_user', '=', 'p.id_siswa')
            ->join('kelas as k', 'k.id_kelas', '=', 't.id_kelas')
            ->join('kursus as ks', 'ks.id_kursus', '=', 'k.id_kursus')
            ->leftJoin('users as tt', 'tt.id_user', '=', 't.id_tentor')
            ->leftJoin('sertifikat as s', 's.id_pengumpulan', '=', 'p.id_pengumpulan')
            ->where('t.tipe', 'projek')
            ->where('n.nilai', '>=', self::NILAI_MINIMAL)
            ->whereNull('s.id_sertifikat')
            // kalau tentor menilai ulang, pakai nilai paling baru
            ->whereRaw('n.id_nilai = (select max(n2.id_nilai) from nilai n2 where n2.id_pengumpulan = p.id_pengumpulan)')
            ->select(
                'p.id_pengumpulan',
                'p.id_siswa',
                'u.nama as nama_siswa',
                't.id_tentor',
                'tt.nama as nama_tentor',
                // nama_projek = judul tugas (disimpan di tabel sertifikat & dipakai di daftar)
                // nama_kursus = nama kursus (dicetak di sertifikat PDF)
                't.judul as nama_projek',
                'ks.nama_kursus',
                'n.nilai',
                'p.waktu_pengumpulan'
            );
    }

    /** Semua sertifikat yang sudah terbit (termasuk yang dulu diupload manual). */
    public function daftar()
    {
        return DB::table('sertifikat as s')
            ->join('users as u', 'u.id_user', '=', 's.id_siswa')
            ->leftJoin('users as tt', 'tt.id_user', '=', 's.id_tentor')
            ->select(
                's.id_sertifikat',
                's.id_siswa',
                'u.nama as nama_siswa',
                'tt.nama as nama_tentor',
                's.nama_projek',
                's.tanggal_pengumpulan',
                's.file_sertifikat',
                's.tanggal_upload'
            );
    }

    /** Ambil satu sertifikat. Kalau $idSiswa diisi, hanya milik siswa itu. */
    public function ambil($idSertifikat, ?int $idSiswa = null)
    {
        $q = $this->daftar()->where('s.id_sertifikat', $idSertifikat);

        if ($idSiswa !== null) {
            $q->where('s.id_siswa', $idSiswa);
        }

        $d = $q->first();
        abort_if(!$d, 404, 'Sertifikat tidak ditemukan.');

        return $d;
    }

    /** Nomor tidak disimpan di database, dihitung dari id + tahun terbit. Contoh: DHC-2026-0004 */
    public function nomor($row): string
    {
        return sprintf(
            'DHC-%s-%04d',
            Carbon::parse($row->tanggal_upload)->format('Y'),
            $row->id_sertifikat
        );
    }

    /**
     * Terbitkan sertifikat: buat PDF, simpan ke storage, lalu catat di tabel sertifikat.
     * Mengembalikan jumlah yang berhasil.
     */
    public function terbitkan(array $idPengumpulanList): int
    {
        $jumlah   = 0;
        $fileBaru = [];

        try {
            DB::transaction(function () use ($idPengumpulanList, &$jumlah, &$fileBaru) {
                DB::statement('LOCK TABLE sertifikat IN SHARE ROW EXCLUSIVE MODE');

                foreach (array_unique($idPengumpulanList) as $idPengumpulan) {
                    // Jangan percaya data dari form: cek ulang kelayakannya di database
                    // (kandidat() juga otomatis menolak yang sudah punya sertifikat)
                    $k = $this->kandidat()->where('p.id_pengumpulan', $idPengumpulan)->first();
                    if (!$k) {
                        continue;
                    }

                    $now      = now();
                    $idBaru   = (int) DB::table('sertifikat')->max('id_sertifikat') + 1;
                    $nomor    = sprintf('DHC-%s-%04d', $now->format('Y'), $idBaru);
                    $namaFile = time() . '_' . $nomor . '.pdf'; // pola sama dengan upload lama (angka_nama)

                    Storage::disk('public')->put(
                        'sertifikat/' . $namaFile,
                        $this->buatPdf($k->nama_siswa, $k->nama_kursus, $nomor)
                    );
                    $fileBaru[] = $namaFile;

                    DB::table('sertifikat')->insert([
                        'id_sertifikat'       => $idBaru,
                        'id_siswa'            => $k->id_siswa,
                        'id_tentor'           => $k->id_tentor,
                        'nama_projek'         => $k->nama_projek,
                        'tanggal_pengumpulan' => Carbon::parse($k->waktu_pengumpulan)->toDateString(),
                        'file_sertifikat'     => $namaFile,
                        'tanggal_upload'      => $now,
                        'id_pengumpulan'      => $idPengumpulan,
                    ]);

                    $jumlah++;
                }
            });
        } catch (Throwable $e) {
            // transaksi gagal -> hapus PDF yang sudah sempat tersimpan
            foreach ($fileBaru as $f) {
                Storage::disk('public')->delete('sertifikat/' . $f);
            }
            throw $e;
        }

        return $jumlah;
    }

    /** Cabut = hapus baris + file. Projeknya otomatis muncul lagi di "menunggu diterbitkan". */
    public function hapus($idSertifikat): void
    {
        $row = DB::table('sertifikat')->where('id_sertifikat', $idSertifikat)->first();
        abort_if(!$row, 404);

        DB::table('sertifikat')->where('id_sertifikat', $idSertifikat)->delete();
        Storage::disk('public')->delete('sertifikat/' . basename($row->file_sertifikat));
    }

    /** Kirim file sertifikat ke browser. $unduh = true -> download. */
    public function berkas($row, bool $unduh = false)
    {
        $namaFile = basename($row->file_sertifikat);
        $path     = 'sertifikat/' . $namaFile;

        abort_unless(Storage::disk('public')->exists($path), 404, 'File sertifikat tidak ditemukan.');

        $namaTampil = preg_replace('/^\d+\_/', '', $namaFile);

        return $unduh
            ? Storage::disk('public')->download($path, $namaTampil)
            : Storage::disk('public')->response($path, $namaTampil);
    }

    /** Contoh: 12 Maret 2026 */
    public function tanggalTeks($tanggal): string
    {
        return Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y');
    }

    private function buatPdf(string $namaSiswa, string $namaKursus, string $nomor): string
    {
        if (!class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            abort(500, 'Library PDF belum terpasang. Jalankan: composer require barryvdh/laravel-dompdf');
        }

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('sertifikat.template', [
            'namaSiswa'  => $namaSiswa,
            'namaKursus' => $namaKursus,
            'nomor'      => $nomor,
        ])->setPaper('a4', 'landscape')->output();
    }
}
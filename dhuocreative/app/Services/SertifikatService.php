<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Aturan penting: baris sertifikat TIDAK PERNAH dihapus. "Cabut" = file PDF dihapus dan
 * kolom file_sertifikat dikosongkan (sebagai penanda), sedangkan barisnya tetap ada.
 * Jadi id tertinggi tidak pernah turun -> nomor baru selalu naik (increment, tidak ada "--"),
 * dan nomor siswa yang dicabut tetap miliknya (tidak dipakai ulang).
 */
class SertifikatService
{
    public const NILAI_MINIMAL = 85;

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

    /** Semua sertifikat (termasuk yang dicabut dan yang dulu diupload manual). */
    public function daftar()
    {
        return DB::table('sertifikat as s')
            ->join('users as u', 'u.id_user', '=', 's.id_siswa')
            ->leftJoin('users as tt', 'tt.id_user', '=', 's.id_tentor')
            ->select(
                's.id_sertifikat',
                's.id_siswa',
                's.id_tentor',
                'u.nama as nama_siswa',
                'tt.nama as nama_tentor',
                's.nama_projek',
                's.tanggal_pengumpulan',
                's.file_sertifikat',
                's.tanggal_upload',
                // Penanda cabut TANPA kolom baru: file_sertifikat dikosongkan saat dicabut
                DB::raw("case when s.file_sertifikat = '' then 'dicabut' else 'terbit' end as status")
            );
    }

    /**
     * Ambil satu sertifikat.
     * - $idSiswa diisi  -> hanya milik siswa itu
     * - $termasukDicabut = false (default) -> sertifikat yang dicabut dianggap tidak ada
     */
    public function ambil($idSertifikat, ?int $idSiswa = null, bool $termasukDicabut = false)
    {
        $q = $this->daftar()->where('s.id_sertifikat', $idSertifikat);

        if ($idSiswa !== null) {
            $q->where('s.id_siswa', $idSiswa);
        }
        if (!$termasukDicabut) {
            $q->where('s.file_sertifikat', '<>', '');
        }

        $d = $q->first();
        abort_if(!$d, 404, 'Sertifikat tidak ditemukan atau sudah dicabut.');

        return $d;
    }

    /**
     * Nomor dihitung dari id + tahun pengumpulan projek. Keduanya tidak pernah berubah
     * (baris tidak dihapus, tanggal_pengumpulan tetap), jadi nomor PERMANEN walau
     * sertifikat dicabut dan diterbitkan ulang. Contoh: DHC-2026-0004
     */
    public function nomor($row): string
    {
        return sprintf(
            'DHC-%s-%04d',
            Carbon::parse($row->tanggal_pengumpulan)->format('Y'),
            $row->id_sertifikat
        );
    }

    /**
     * Terbitkan sertifikat baru: buat PDF, simpan ke storage, lalu catat di tabel sertifikat.
     * Mengembalikan jumlah yang berhasil.
     */
    public function terbitkan(array $idPengumpulanList): int
    {
        $jumlah   = 0;
        $fileBaru = [];

        try {
            DB::transaction(function () use ($idPengumpulanList, &$jumlah, &$fileBaru) {
                // Kunci ringan: dua operator yang menerbitkan bersamaan tidak akan mendapat nomor kembar.
                // (Otomatis lepas saat transaksi selesai; tidak butuh hak khusus di database.)
                DB::select('select pg_advisory_xact_lock(?)', [8201]);

                foreach (array_unique($idPengumpulanList) as $idPengumpulan) {
                    // Jangan percaya data dari form: cek ulang kelayakannya di database
                    // (kandidat() juga otomatis menolak yang sudah punya sertifikat)
                    $k = $this->kandidat()->where('p.id_pengumpulan', $idPengumpulan)->first();
                    if (!$k) {
                        continue;
                    }

                    $now = now();

                    // id tertinggi + 1. Aman karena baris tidak pernah dihapus (id tertinggi tidak pernah turun),
                    // dan kalau transaksi gagal, nomor ini otomatis tidak terpakai (tidak ada nomor yang bolong).
                    $idBaru   = (int) DB::table('sertifikat')->max('id_sertifikat') + 1;
                    $nomor    = sprintf('DHC-%s-%04d', Carbon::parse($k->waktu_pengumpulan)->format('Y'), $idBaru);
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

    /** Cabut: hapus file PDF dan kosongkan file_sertifikat. Baris + nomornya TETAP ada. */
    public function cabut($idSertifikat): void
    {
        $row = DB::table('sertifikat')->where('id_sertifikat', $idSertifikat)->first();
        abort_if(!$row, 404);

        if ($row->file_sertifikat !== '') {
            Storage::disk('public')->delete('sertifikat/' . basename($row->file_sertifikat));
        }
        DB::table('sertifikat')->where('id_sertifikat', $idSertifikat)->update(['file_sertifikat' => '']);
    }

    /**
     * Terbitkan ulang sertifikat yang pernah dicabut: nomor SAMA, PDF dibuat ulang,
     * tanggal terbit (tanggal_upload) diperbarui ke waktu sekarang.
     * Hanya bisa untuk sertifikat otomatis (punya id_pengumpulan).
     */
    public function terbitUlang($idSertifikat): void
    {
        $d = DB::table('sertifikat as s')
            ->join('users as u', 'u.id_user', '=', 's.id_siswa')
            ->join('pengumpulan_tugas as p', 'p.id_pengumpulan', '=', 's.id_pengumpulan')
            ->join('tugas as t', 't.id_tugas', '=', 'p.id_tugas')
            ->join('kelas as k', 'k.id_kelas', '=', 't.id_kelas')
            ->join('kursus as ks', 'ks.id_kursus', '=', 'k.id_kursus')
            ->where('s.id_sertifikat', $idSertifikat)
            ->where('s.file_sertifikat', '')
            ->select(
                's.*',
                'u.nama as nama_siswa',
                'ks.nama_kursus',
                // nilai projek TERBARU (tentor bisa saja sudah mengoreksinya setelah sertifikat dicabut)
                DB::raw('(select n.nilai from nilai n where n.id_pengumpulan = s.id_pengumpulan order by n.id_nilai desc limit 1) as nilai_terakhir')
            )
            ->first();

        abort_if(!$d, 404, 'Sertifikat tidak ditemukan, belum dicabut, atau tidak bisa dibuat ulang (bukan sertifikat otomatis).');

        // Syarat yang sama seperti penerbitan pertama: nilai projek terbaru harus >= batas lulus
        abort_if(
            $d->nilai_terakhir === null || $d->nilai_terakhir < self::NILAI_MINIMAL,
            422,
            'Tidak bisa diterbitkan ulang: nilai projek saat ini ' . ($d->nilai_terakhir ?? 'belum ada') . ' (minimal ' . self::NILAI_MINIMAL . ').'
        );

        $nomor    = $this->nomor($d);
        $namaFile = time() . '_' . $nomor . '.pdf';

        Storage::disk('public')->put('sertifikat/' . $namaFile, $this->buatPdf($d->nama_siswa, $d->nama_kursus, $nomor));

        try {
            DB::table('sertifikat')->where('id_sertifikat', $idSertifikat)->update([
                'file_sertifikat' => $namaFile,
                'tanggal_upload'  => now(),
            ]);
        } catch (Throwable $e) {
            Storage::disk('public')->delete('sertifikat/' . $namaFile);
            throw $e;
        }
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
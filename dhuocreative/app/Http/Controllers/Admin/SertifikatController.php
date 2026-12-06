<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SertifikatController extends Controller
{
    public function index()
    {
        $data = DB::table('sertifikat as s')
            ->join('users as u', 's.id_siswa', '=', 'u.id_user')
            ->leftJoin('users as t', 's.id_tentor', '=', 't.id_user')
            // sertifikat yang dicabut punya file_sertifikat kosong -> jangan ditampilkan
            ->where('s.file_sertifikat', '<>', '')
            ->select(
                's.id_sertifikat',
                's.id_siswa',
                'u.nama as nama_siswa',
                't.nama as nama_tentor',
                's.nama_projek',
                's.tanggal_pengumpulan',
                's.file_sertifikat',
                's.tanggal_upload'
            )
            ->orderBy('s.tanggal_upload', 'desc')
            ->get();

        $sertifikat = $data->map(function ($s) {
            $pengumpulan = Carbon::parse($s->tanggal_pengumpulan);
            $upload = Carbon::parse($s->tanggal_upload);
            $fileName = basename($s->file_sertifikat);
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $fileType = match ($ext) {
                'pdf'         => 'application/pdf',
                'jpg', 'jpeg' => 'image/jpeg',
                'png'         => 'image/png',
                default       => 'application/pdf',
            };

            return [
                'id'         => $s->id_sertifikat,
                'studentId'  => (string) $s->id_siswa,
                'student'    => $s->nama_siswa,
                'tentor'     => $s->nama_tentor ?? 'Tentor',
                'exam'       => $s->nama_projek,
                'examDate'   => $pengumpulan->format('d/m/Y'),
                'dateISO'    => $pengumpulan->format('Y-m-d'),
                'uploadDate' => $upload->format('d/m/Y H:i'),
                'year'       => (string) $pengumpulan->year,
                'fileName'   => $fileName,
                'fileUrl'    => route('admin.sertifikat.file', ['sertifikat' => $s->id_sertifikat]),
                'fileType'   => $fileType,
            ];
        });

        $years = $sertifikat->pluck('year')->unique()->sortDesc()->values();

        return view('admin.nilaiSertifikat', compact('sertifikat', 'years'));
    }

    public function file(Request $request, $id)
    {
        $sertifikat = DB::table('sertifikat')->where('id_sertifikat', $id)->first();
        abort_if(!$sertifikat, 404);

        // [SERTIFIKAT OTOMATIS] sertifikat yang dicabut: file dikosongkan -> tidak ada yang bisa dibuka
        abort_if($sertifikat->file_sertifikat === '', 404, 'Sertifikat ini sudah dicabut.');

        $rawPath = $sertifikat->file_sertifikat;
        $normalized = str_starts_with($rawPath, 'sertifikat/') ? $rawPath : 'sertifikat/' . $rawPath;
        $filePath = storage_path('app/public/' . $normalized);

        // [SERTIFIKAT OTOMATIS] Blok lama yang membuat PDF kosong palsu kalau file tidak ada DIHAPUS:
        // sertifikat yang hilang akan tampil seperti sertifikat valid yang kosong, itu menyesatkan.
        abort_unless(file_exists($filePath), 404, 'File sertifikat tidak ditemukan.');

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'pdf'         => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            default       => 'application/pdf',
        };

        if ($request->has('download')) {
            return response()->download($filePath, basename($filePath));
        }

        return response()->file($filePath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . basename($filePath) . '"',
        ]);
    }
}
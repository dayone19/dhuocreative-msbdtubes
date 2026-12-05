@php
    // Variabel yang dibutuhkan: $namaSiswa, $namaKursus, $nomor
    // Opsional: $bgSrc (URL gambar untuk preview di browser), $preview (true = mode preview browser)
    $nama   = mb_strtoupper($namaSiswa);
    $kursus = mb_strtoupper($namaKursus);
    $bg     = $bgSrc ?? public_path('img/sertifikat-bg.png');

    // Kecilkan font otomatis kalau teks panjang, supaya tidak keluar dari garis (lebar area 200 mm)
    $fit = function (string $teks, int $max, int $min, float $lebarMm = 200, float $faktor = 0.72) {
        $ukuran = floor(($lebarMm * 2.835) / (max(mb_strlen($teks), 1) * $faktor));
        return max($min, min($max, $ukuran));
    };

    $fontNama   = $fit($nama, 40, 20);
    $fontKursus = $fit($kursus, 50, 30);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Sertifikat {{ $nomor }}</title>
    <style>
        @page { margin: 0; size: 297mm 210mm; }
        html, body { margin: 0; padding: 0; width: 297mm; height: 210mm; overflow: hidden; }
        body { font-family: 'Helvetica', sans-serif; font-weight: normal; }

        .bg { position: absolute; top: 0; left: 0; width: 297mm; height: 209.8mm; }

        .teks { position: absolute; left: 0; width: 297mm; text-align: center; font-weight: normal; }

        /* Nama siswa */
        .nama   { top: 81mm;  height: 22mm; line-height: 22mm; color: #0b6150; font-weight: 600; letter-spacing: 1pt; text-transform: uppercase; }

        /* Nomor sertifikat */
        .nomor  { top: 111mm; height: 15mm;  line-height: 15mm;  color: #000000; font-size: 20pt; letter-spacing: 1pt; }

        /* Nama kursus */
        .kursus { top: 121mm; height: 22mm; line-height: 22mm; color: #b5174a; font-weight: 600; letter-spacing: 1pt; text-transform: uppercase; }
    </style>
    @if (!empty($preview))
    <style>
        /* Hanya untuk tampilan di browser (bukan PDF) */
        html, body { overflow: auto; height: auto; background: #e5e7eb; }
        body { zoom: .55; }
    </style>
    @endif
</head>
<body>
    <img class="bg" src="{{ $bg }}" alt="">

    <div class="teks nama"   style="font-size: {{ $fontNama }}pt;">{{ $nama }}</div>
    <div class="teks nomor">{{ $nomor }}</div>
    <div class="teks kursus" style="font-size: {{ $fontKursus }}pt;">{{ $kursus }}</div>

    {{-- Area tanda tangan sengaja dikosongkan --}}
</body>
</html>

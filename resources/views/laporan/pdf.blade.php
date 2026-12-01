{{--
    PBI 14 — isi file PDF laporan bulanan (DomPDF). HTML + CSS sederhana di file ini saja:
    DomPDF tidak menjalankan JavaScript/Vite/Tailwind, jadi tanpa komponen x-* dan tanpa grafik.
    Angka sama dengan pratinjau (laporan/index) karena keduanya memakai HasilLaporan yang sama.
--}}
@php
    $perbandingan = match ($hasil->statusPerubahan) {
        'turun' => 'Turun '.angka(abs($hasil->persenPerubahan), 1).'%',
        'naik' => 'Naik '.angka($hasil->persenPerubahan, 1).'%',
        'sama' => 'Sama (0%)',
        default => '— (belum ada data bulan lalu)',
    };
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Laporan Pemakaian Listrik — {{ $hasil->periode }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1d2b33; }
        h1 { font-size: 18px; margin: 0 0 4px; color: #0b6b5d; }
        h2 { font-size: 13px; margin: 22px 0 8px; color: #0b6b5d; }
        .identitas { color: #5b6b73; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 7px 8px; border-bottom: 1px solid #d9e2e5; text-align: left; }
        th { background: #e9f7f4; font-weight: bold; }
        td.angka, th.angka { text-align: right; }
        .ringkasan td:first-child { width: 45%; color: #5b6b73; }
        .catatan { margin-top: 20px; color: #5b6b73; font-size: 10px; }
        .garis { border-top: 3px solid #25c6ac; margin: 12px 0 0; }
    </style>
</head>

<body>
    <h1>Laporan Pemakaian Listrik — {{ $hasil->periode }}</h1>
    <p class="identitas">Penghuni: {{ $namaPenghuni }}</p>
    <p class="identitas">Kost: {{ $namaKost ?? '—' }}</p>
    <div class="garis"></div>

    <h2>Ringkasan Bulanan</h2>
    <table class="ringkasan">
        <tr><td>Total kWh</td><td class="angka">{{ kwh($hasil->totalKwh) }}</td></tr>
        <tr>
            <td>Total biaya</td>
            <td class="angka">{{ $hasil->totalBiaya === null ? '—' : rupiah($hasil->totalBiaya) }}</td>
        </tr>
        <tr><td>Bulan sebelumnya</td><td class="angka">{{ kwh($hasil->kwhBulanLalu) }}</td></tr>
        <tr><td>Perbandingan</td><td class="angka">{{ $perbandingan }}</td></tr>
        <tr><td>Jejak karbon</td><td class="angka">{{ angka($hasil->kgCo2, 2) }} kg CO₂</td></tr>
        <tr>
            <td>Total pembelian token</td>
            <td class="angka">
                {{ $hasil->pembelianToken->jumlahTransaksi > 0
                    ? rupiah($hasil->pembelianToken->totalPengeluaran).' ('.$hasil->pembelianToken->jumlahTransaksi.' transaksi)'
                    : 'Belum ada' }}
            </td>
        </tr>
    </table>
    @if ($hasil->totalBiaya === null)
        <p class="catatan">Biaya belum bisa dihitung. Isi tarif di Profil Kost.</p>
    @endif

    <h2>3 Alat Terboros</h2>
    <table>
        <tr><th>No</th><th>Alat</th><th class="angka">kWh/bulan</th><th class="angka">Porsi</th></tr>
        @foreach ($hasil->alatTerboros as $i => $alat)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $alat['namaAlat'] }}</td>
                <td class="angka">{{ kwh($alat['kwhPerBulan']) }}</td>
                <td class="angka">{{ angka($alat['persentase'], 1) }}%</td>
            </tr>
        @endforeach
    </table>

    <p class="catatan">
        Angka ini perkiraan berdasarkan data yang kamu isi di WattKost.<br>
        Dibuat pada {{ $dibuatPada->translatedFormat('d M Y H:i') }}.
    </p>
</body>

</html>

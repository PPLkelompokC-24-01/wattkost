{{-- Satu baris tabel leaderboard. $b = array dari HasilLeaderboard (peringkat, nama, poin, jumlahBerhasil, adalahSaya). --}}
<tr @if ($b['adalahSaya']) data-sorot data-saya @endif @class(['font-bold' => $b['adalahSaya']])>
    <td>{{ $b['peringkat'] }}</td>
    <td>{{ $b['nama'] }}</td>
    <td class="text-right">{{ $b['jumlahBerhasil'] }}</td>
    <td class="text-right">{{ angka($b['poin'], 0) }}</td>
</tr>

<?php

namespace App\Policies;

use App\Models\AnggotaPatungan;
use App\Models\User;

/** Teman patungan hanya boleh diubah/dihapus pemilik daftarnya (didaftarkan otomatis oleh Laravel lewat nama kelas). */
class AnggotaPatunganPolicy
{
    public function update(User $user, AnggotaPatungan $anggota): bool
    {
        return $anggota->user_id === $user->id;
    }

    public function delete(User $user, AnggotaPatungan $anggota): bool
    {
        return $anggota->user_id === $user->id;
    }
}

<?php

namespace App\Policies;

use App\Models\JadwalAlat;
use App\Models\User;

/** Jadwal hanya boleh diubah/dihapus pemiliknya (didaftarkan otomatis oleh Laravel lewat nama kelas). */
class JadwalAlatPolicy
{
    public function update(User $user, JadwalAlat $jadwal): bool
    {
        return $jadwal->user_id === $user->id;
    }

    public function delete(User $user, JadwalAlat $jadwal): bool
    {
        return $jadwal->user_id === $user->id;
    }
}

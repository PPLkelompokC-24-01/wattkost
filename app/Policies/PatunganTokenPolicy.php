<?php

namespace App\Policies;

use App\Models\PatunganToken;
use App\Models\User;

/**
 * Patungan hanya boleh diubah, dihapus, atau ditandai lunas oleh pembelinya
 * (didaftarkan otomatis oleh Laravel lewat nama kelas).
 */
class PatunganTokenPolicy
{
    public function update(User $user, PatunganToken $patungan): bool
    {
        return $patungan->user_id === $user->id;
    }

    public function delete(User $user, PatunganToken $patungan): bool
    {
        return $patungan->user_id === $user->id;
    }

    /** Tandai/batalkan lunas satu bagian di patungan ini. */
    public function tandaiLunas(User $user, PatunganToken $patungan): bool
    {
        return $patungan->user_id === $user->id;
    }
}

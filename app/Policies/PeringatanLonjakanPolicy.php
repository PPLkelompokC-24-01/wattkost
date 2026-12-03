<?php

namespace App\Policies;

use App\Models\PeringatanLonjakan;
use App\Models\User;

/** PBI 22: peringatan lonjakan hanya boleh ditandai oleh pemiliknya (selain itu 403). */
class PeringatanLonjakanPolicy
{
    public function update(User $user, PeringatanLonjakan $peringatan): bool
    {
        return $peringatan->user_id === $user->id;
    }
}

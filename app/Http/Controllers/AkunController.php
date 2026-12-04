<?php

namespace App\Http\Controllers;

use App\Http\Requests\Akun\HapusAkunRequest;
use App\Http\Requests\Akun\UpdateAkunRequest;
use App\Http\Requests\Akun\UpdateSandiRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * PBI-32 Kelola Akun Saya (penghuni & admin). Semua aksi memakai $request->user(), tidak ada {id} di URL,
 * jadi akun orang lain tidak mungkin tersentuh.
 */
class AkunController extends Controller
{
    public function edit(Request $request): View
    {
        return view('akun.edit', ['user' => $request->user()]);
    }

    public function update(UpdateAkunRequest $request): RedirectResponse
    {
        // validated() hanya berisi name & email: role yang ikut dikirim dari form diabaikan
        $request->user()->update($request->validated());

        return redirect()->route('akun.edit')->with('sukses', 'Profil akun diperbarui.');
    }

    public function sandi(UpdateSandiRequest $request): RedirectResponse
    {
        // Cast 'hashed' di model User meng-hash sandi baru otomatis
        $request->user()->update(['password' => $request->validated('password')]);

        return redirect()->route('akun.edit')->with('sukses', 'Kata sandi diganti.');
    }

    public function destroy(HapusAkunRequest $request): RedirectResponse
    {
        $user = $request->user();

        // UC-32 A4: harus selalu ada minimal satu admin
        if ($user->isAdmin() && User::query()->where('role', User::ROLE_ADMIN)->count() <= 1) {
            return redirect()->route('akun.edit')->with('gagal', 'Admin terakhir tidak bisa dihapus.');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Data lain ikut terhapus lewat cascadeOnDelete; notifikasi (polymorphic, tanpa FK) dihapus manual
        DB::transaction(function () use ($user) {
            $user->notifications()->delete();
            $user->delete();
        });

        return redirect()->route('login')->with('sukses', 'Akunmu sudah dihapus.');
    }
}

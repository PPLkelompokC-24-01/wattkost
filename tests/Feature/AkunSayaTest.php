<?php

namespace Tests\Feature;

use App\Models\AlatListrik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\Support\NotifikasiUji;
use Tests\TestCase;

/** PBI 32 Kelola Akun Saya (penghuni & admin). Sandi factory = "password". */
class AkunSayaTest extends TestCase
{
    use RefreshDatabase;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->penghuni = User::factory()->create(['name' => 'Rina', 'email' => 'rina@contoh.com']);
    }

    // ---- Tamu & akses ----

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('akun.edit'))->assertRedirect(route('login'));
        $this->put(route('akun.update'), ['name' => 'X', 'email' => 'x@contoh.com'])->assertRedirect(route('login'));
        $this->put(route('akun.sandi'))->assertRedirect(route('login'));
        $this->delete(route('akun.destroy'))->assertRedirect(route('login'));
    }

    // ---- Halaman ----

    public function test_halaman_tampil_untuk_penghuni(): void
    {
        $this->actingAs($this->penghuni)
            ->get(route('akun.edit'))
            ->assertOk()
            ->assertViewIs('akun.edit')
            ->assertSee('Profil Akun')
            ->assertSee('Ganti Kata Sandi')
            ->assertSee('Hapus Akun')
            ->assertSee('value="Rina"', false)
            ->assertSee('value="rina@contoh.com"', false)
            ->assertSee('Penghuni')
            ->assertSee($this->penghuni->created_at->translatedFormat('d M Y'))
            ->assertDontSee('name="role"', false); // peran hanya tampil, tidak bisa diisi
    }

    public function test_halaman_tampil_untuk_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('akun.edit'))
            ->assertOk()
            ->assertSee('Admin');
    }

    public function test_sandi_tidak_ditulis_ulang_setelah_gagal_validasi(): void
    {
        $this->actingAs($this->penghuni)
            ->from(route('akun.edit'))
            ->put(route('akun.sandi'), ['sandi_lama' => 'RahasiaLama-xyz', 'password' => 'pendek', 'password_confirmation' => 'x'])
            ->assertSessionHasErrors(['sandi_lama', 'password'])
            ->assertSessionMissing('_old_input');

        $this->actingAs($this->penghuni)
            ->from(route('akun.edit'))
            ->delete(route('akun.destroy'), ['password_hapus' => 'RahasiaHapus-xyz'])
            ->assertSessionHasErrors('password_hapus')
            ->assertSessionMissing('_old_input');

        $this->actingAs($this->penghuni)
            ->get(route('akun.edit'))
            ->assertDontSee('RahasiaLama-xyz')
            ->assertDontSee('RahasiaHapus-xyz')
            ->assertSee('Kata sandi salah.');
    }

    // ---- Ubah profil ----

    public function test_simpan_data_valid(): void
    {
        $this->actingAs($this->penghuni)
            ->put(route('akun.update'), ['name' => 'Rina Baru', 'email' => 'rina.baru@contoh.com'])
            ->assertRedirect(route('akun.edit'))
            ->assertSessionHas('sukses', 'Profil akun diperbarui.');

        $this->assertDatabaseHas('users', ['id' => $this->penghuni->id, 'name' => 'Rina Baru', 'email' => 'rina.baru@contoh.com']);
    }

    public function test_email_sendiri_boleh_tetap_sama(): void
    {
        $this->actingAs($this->penghuni)
            ->put(route('akun.update'), ['name' => 'Rina Saja', 'email' => 'rina@contoh.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Rina Saja', $this->penghuni->fresh()->name);
    }

    public function test_simpan_data_tidak_valid_menampilkan_error(): void
    {
        User::factory()->create(['email' => 'dipakai@contoh.com']);

        // UC-32 A1: email dipakai akun lain + nama kosong
        $this->actingAs($this->penghuni)
            ->from(route('akun.edit'))
            ->put(route('akun.update'), ['name' => '', 'email' => 'dipakai@contoh.com'])
            ->assertRedirect(route('akun.edit'))
            ->assertSessionHasErrors(['name', 'email' => 'Email ini sudah dipakai akun lain.']);

        $this->assertDatabaseHas('users', ['id' => $this->penghuni->id, 'name' => 'Rina', 'email' => 'rina@contoh.com']);
    }

    public function test_tidak_bisa_mengakses_data_user_lain(): void
    {
        // Tidak ada {id} di URL: menyelipkan id user lain tetap hanya mengubah akun yang login
        $lain = User::factory()->create(['name' => 'Budi', 'email' => 'budi@contoh.com']);

        $this->actingAs($this->penghuni)
            ->put(route('akun.update'), ['id' => $lain->id, 'user_id' => $lain->id, 'name' => 'Diubah', 'email' => 'diubah@contoh.com'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $lain->id, 'name' => 'Budi', 'email' => 'budi@contoh.com']);
        $this->assertDatabaseHas('users', ['id' => $this->penghuni->id, 'name' => 'Diubah']);
    }

    public function test_role_tidak_bisa_diubah(): void
    {
        $this->actingAs($this->penghuni)
            ->put(route('akun.update'), ['name' => 'Rina', 'email' => 'rina@contoh.com', 'role' => User::ROLE_ADMIN])
            ->assertSessionHasNoErrors();

        $this->assertSame(User::ROLE_PENGHUNI, $this->penghuni->fresh()->role);
    }

    // ---- Ganti sandi ----

    public function test_ganti_sandi_lalu_login_dengan_sandi_baru(): void
    {
        $this->actingAs($this->penghuni)
            ->put(route('akun.sandi'), [
                'sandi_lama' => 'password',
                'password' => 'sandiBaru123',
                'password_confirmation' => 'sandiBaru123',
            ])
            ->assertRedirect(route('akun.edit'))
            ->assertSessionHas('sukses', 'Kata sandi diganti.');

        Auth::logout();

        $this->assertTrue(Auth::validate(['email' => 'rina@contoh.com', 'password' => 'sandiBaru123']));
        $this->assertFalse(Auth::validate(['email' => 'rina@contoh.com', 'password' => 'password']));
    }

    public function test_sandi_lama_salah_ditolak(): void
    {
        $this->actingAs($this->penghuni)
            ->from(route('akun.edit'))
            ->put(route('akun.sandi'), [
                'sandi_lama' => 'salah-sekali',
                'password' => 'sandiBaru123',
                'password_confirmation' => 'sandiBaru123',
            ])
            ->assertRedirect(route('akun.edit'))
            ->assertSessionHasErrors(['sandi_lama' => 'Kata sandi lama salah.']);

        $this->assertTrue(Auth::validate(['email' => 'rina@contoh.com', 'password' => 'password']));
    }

    public function test_sandi_baru_tidak_valid_ditolak(): void
    {
        // terlalu pendek + konfirmasi beda, lalu sama dengan sandi lama
        $this->actingAs($this->penghuni)
            ->put(route('akun.sandi'), ['sandi_lama' => 'password', 'password' => 'pendek', 'password_confirmation' => 'lain'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->penghuni)
            ->put(route('akun.sandi'), ['sandi_lama' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors(['password' => 'Kata sandi baru harus berbeda dari kata sandi lama.']);
    }

    // ---- Hapus akun ----

    public function test_hapus_akun_menghapus_data_dan_logout(): void
    {
        $alat = AlatListrik::factory()->for($this->penghuni)->create();
        $this->penghuni->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => NotifikasiUji::class,
            'data' => ['judul' => 'Uji'],
        ]);
        $lain = User::factory()->create();
        $alatLain = AlatListrik::factory()->for($lain)->create();

        $this->actingAs($this->penghuni)
            ->delete(route('akun.destroy'), ['password_hapus' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('sukses', 'Akunmu sudah dihapus.');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $this->penghuni->id]);
        $this->assertDatabaseMissing('alat_listrik', ['id' => $alat->id]);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $this->penghuni->id, 'notifiable_type' => User::class]);
        // data user lain tidak ikut terhapus
        $this->assertDatabaseHas('users', ['id' => $lain->id]);
        $this->assertDatabaseHas('alat_listrik', ['id' => $alatLain->id]);
    }

    public function test_hapus_akun_dengan_sandi_salah_ditolak(): void
    {
        $this->actingAs($this->penghuni)
            ->from(route('akun.edit'))
            ->delete(route('akun.destroy'), ['password_hapus' => 'salah-sekali'])
            ->assertRedirect(route('akun.edit'))
            ->assertSessionHasErrors(['password_hapus' => 'Kata sandi salah.']);

        $this->assertAuthenticatedAs($this->penghuni);
        $this->assertDatabaseHas('users', ['id' => $this->penghuni->id]);
    }

    public function test_admin_terakhir_tidak_bisa_hapus_akun(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('akun.destroy'), ['password_hapus' => 'password'])
            ->assertRedirect(route('akun.edit'))
            ->assertSessionHas('gagal', 'Admin terakhir tidak bisa dihapus.');

        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_bisa_hapus_akun_kalau_masih_ada_admin_lain(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('akun.destroy'), ['password_hapus' => 'password'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
    }
}

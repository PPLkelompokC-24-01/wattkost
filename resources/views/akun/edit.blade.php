{{-- PBI 32 Akun Saya: 3 kartu (gaya halaman Profil). Nama field tiap form berbeda supaya error tidak tercampur. --}}
<x-layouts.app title="Akun Saya">
    <x-page-header sub="Kelola nama, email, dan kata sandi akunmu" />

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-card title="Profil Akun" class="lg:col-span-2">
            <form id="form-akun" method="POST" action="{{ route('akun.update') }}">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input label="Nama" name="name" :value="$user->name" autocomplete="name" maxlength="100" required />
                    <x-input label="Email" name="email" type="email" :value="$user->email" autocomplete="email" required />
                </div>
                <div class="flex justify-end mt-4">
                    <x-button type="submit">Simpan</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Info Akun">
            <x-info-row label="Peran">
                <x-badge :tone="$user->isAdmin() ? 'warning' : 'good'">{{ $user->isAdmin() ? 'Admin' : 'Penghuni' }}</x-badge>
            </x-info-row>
            <x-info-row label="Terdaftar sejak">{{ $user->created_at?->translatedFormat('d M Y') ?? '—' }}</x-info-row>
            <p class="text-xs text-mute mt-4">Peran hanya bisa diubah admin lewat halaman Kelola Pengguna.</p>
        </x-card>

        <x-card title="Ganti Kata Sandi" class="lg:col-span-2">
            <form id="form-sandi" method="POST" action="{{ route('akun.sandi') }}">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-input label="Kata Sandi Lama" name="sandi_lama" type="password" autocomplete="current-password" required />
                    <x-input label="Kata Sandi Baru" name="password" type="password" placeholder="Minimal 8 karakter"
                        autocomplete="new-password" required />
                    <x-input label="Konfirmasi Kata Sandi Baru" name="password_confirmation" type="password"
                        autocomplete="new-password" required />
                </div>
                <div class="flex justify-end mt-4">
                    <x-button type="submit">Simpan Kata Sandi</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Hapus Akun">
            <x-alert tone="gagal">
                Semua datamu (alat listrik, pemakaian, token, patungan, notifikasi, dan lainnya) ikut terhapus permanen.
                Tindakan ini tidak bisa dibatalkan.
            </x-alert>
            <form id="form-hapus-akun" method="POST" action="{{ route('akun.destroy') }}" class="mt-4 flex flex-col gap-4"
                onsubmit="return confirm(@js('Yakin hapus akunmu? Semua data ikut terhapus.'))">
                @csrf
                @method('DELETE')
                <x-input label="Kata Sandi" name="password_hapus" type="password" autocomplete="current-password" required />
                <x-button type="submit" variant="danger">Hapus Akun</x-button>
            </form>
        </x-card>
    </div>
</x-layouts.app>

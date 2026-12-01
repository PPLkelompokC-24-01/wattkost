<?php

namespace App\Http\Requests\Admin\Pengumuman;

/** Validasi ubah pengumuman (PBI 29): aturan sama dengan tambah. `dibuat_oleh` tidak ikut diubah. */
class UpdatePengumumanRequest extends StorePengumumanRequest {}

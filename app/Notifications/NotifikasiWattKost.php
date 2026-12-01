<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * PBI 31 Kelas dasar semua notifikasi WattKost (kontrak di docs/pbi/PBI-31-notifikasi.md).
 *
 * Turunan cukup mengisi jenis(), judul(), pesan(), dan kalau perlu url() & kirimEmail().
 * Selalu disimpan ke tabel notifications (lonceng); email hanya kalau kirimEmail() true.
 * Sengaja TIDAK memakai ShouldQueue: proyek tanpa queue worker, semua dikirim sinkron.
 *
 * Contoh pemakaian (PBI 09): $user->notify(new PengingatTokenNotification(...));
 */
abstract class NotifikasiWattKost extends Notification
{
    /** Kode jenis, mis. 'pengingat_token' atau 'lonjakan'. Dipakai untuk memfilter di halaman modul. */
    abstract public function jenis(): string;

    /** Judul singkat, mis. "Token hampir habis". */
    abstract public function judul(): string;

    /** Isi 1–2 kalimat. */
    abstract public function pesan(): string;

    /** Halaman tujuan saat notifikasi dibuka; null = kembali ke daftar notifikasi. */
    public function url(): ?string
    {
        return null;
    }

    public function kirimEmail(object $notifiable): bool
    {
        return false;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->kirimEmail($notifiable) ? ['database', 'mail'] : ['database'];
    }

    /** Isi kolom data (JSON) di tabel notifications. */
    public function toArray(object $notifiable): array
    {
        return [
            'jenis' => $this->jenis(),
            'judul' => $this->judul(),
            'pesan' => $this->pesan(),
            'url' => $this->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = (new MailMessage)
            ->subject($this->judul())
            ->line($this->pesan());

        if ($this->url() !== null) {
            $email->action('Buka WattKost', $this->url());
        }

        return $email;
    }
}

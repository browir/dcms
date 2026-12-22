# Panduan Surat Masuk DCMS

Panduan ini untuk pengirim surat dari luar (pihak eksternal), sekretariat, direktur, dan PIC.
Panduan yang sama juga ada di dalam aplikasi:

- Pengirim eksternal: menu **Panduan** di portal (`/portal/panduan`)
- Pegawai internal: menu **Dokumen → Panduan Surat Masuk** (`/admin/panduan-surat-masuk`)

---

## 1. Gambaran alur

```
Pengirim upload ─▶ Sekretariat verifikasi ─▶ Disposisi ke Direktur ─▶ Direktur tunjuk PIC ─▶ PIC tindak lanjut ─▶ Selesai
                         │
                         ├─ Dikembalikan (pengirim memperbaiki lalu mengajukan ulang)
                         └─ Ditolak
```

| Status | Arti |
|---|---|
| Diajukan | Surat sudah diupload pengirim dan menunggu verifikasi sekretariat |
| Dikembalikan | Ada yang perlu diperbaiki pengirim (lihat catatan sekretariat) |
| Diterima | Sekretariat menerima surat, nomor agenda terbit |
| Disposisi Direktur | Surat sedang ditelaah Direktur |
| PIC ditunjuk | Direktur sudah menunjuk penanggung jawab |
| Diproses PIC | PIC sudah mencatat progres |
| Selesai | Tindak lanjut selesai, hasilnya bisa dibaca pengirim |
| Ditolak | Surat tidak diproses (alasan tercantum) |

Setiap langkah tercatat di **Timeline**. Pengirim bisa melihat posisi suratnya dan tindak lanjutnya.

---

## 2. Pengirim surat (pihak luar)

1. **Hubungi sekretariat** untuk dibuatkan akun. Anda akan menerima alamat portal, nama pengguna, dan kata sandi.
   Satu akun bisa dipakai mengirim ke **beberapa perusahaan** (induk maupun anak perusahaan) yang diizinkan sekretariat.
2. Buka alamat portal (`https://<alamat-dcms>/portal`), lalu masuk dengan nama pengguna atau email dan kata sandi.
   Ganti kata sandi lewat menu profil di pojok kanan atas.
3. Buka **Surat Saya**, klik **Kirim Surat**, lalu isi:
   - **Ditujukan ke**: perusahaan tujuan surat. Surat langsung masuk ke sekretariat perusahaan itu.
   - Nomor surat, tanggal surat, perihal, sifat
   - Ringkasan isi (opsional)
   - File surat: PDF, JPG, atau PNG, maksimal 10 MB
4. Setelah terkirim, Anda mendapat **Kode Lacak** (contoh `SM-8F3K2Q`). Simpan kode ini.
5. Pantau status di halaman detail surat, bagian **Riwayat & Tindak Lanjut**.
   Anda juga menerima notifikasi email/WhatsApp setiap ada perkembangan.
6. Jika status **Dikembalikan**: baca catatan sekretariat, klik **Perbaiki & Ajukan Ulang**, perbaiki data atau file, lalu kirim lagi.
7. Jika status **Selesai**: hasil tindak lanjut tampil di bagian **Hasil Tindak Lanjut**.

> Akun pengirim hanya bisa login di `/portal`, tidak bisa di halaman admin.

---

## 3. Sekretariat

Hanya untuk pegawai yang punya izin mencatat surat masuk (`Create:IncomingLetter`).

### A. Membuat akun pengirim
1. Buka menu **Dokumen → Pengirim Eksternal**, klik **Buat Akun**.
2. Isi nama kontak, instansi, email (untuk notifikasi), No. WhatsApp, dan nama pengguna.
   Kata sandi terisi otomatis dan bisa diubah.
3. Di **Boleh mengirim ke**, pilih perusahaan yang boleh dituju pengirim (induk/anak perusahaan).
   Kosongkan jika pengirim boleh mengirim ke semua perusahaan.
   **Dikelola oleh** otomatis diisi perusahaan Anda: sekretariat perusahaan ini yang mengurus akun tersebut.
4. Setelah disimpan, muncul kotak berisi alamat portal, nama pengguna, dan kata sandi.
   **Salin dan kirimkan ke pengirim.** Kata sandi hanya ditampilkan sekali.
5. Untuk memblokir akun, klik **Nonaktifkan**. Untuk mengganti kata sandi, klik **Edit**.

### B. Memverifikasi surat dari portal
1. Buka **Surat Masuk**, tab **Perlu Verifikasi**. Anda juga mendapat notifikasi setiap ada surat baru.
2. Buka surat, klik **Buka Scan Surat** untuk memeriksa file.
3. Jika sudah sesuai, klik **Terima Surat**. Nomor agenda terbit otomatis.
4. Jika ada yang kurang, klik **Kembalikan** dan tulis apa yang harus diperbaiki.
   Untuk surat yang tidak relevan, gunakan **Lainnya → Tolak Surat**.

### C. Disposisi ke Direktur
1. Pada surat berstatus **Diterima** (atau surat yang dicatat sekretariat sendiri), klik **Disposisi ke Direktur**.
2. Pilih **Perusahaan**, lalu pilih **Direktur**. Daftar direktur menyesuaikan perusahaan yang dipilih.
3. Tambahkan catatan untuk direktur bila perlu. Catatan ini **internal** dan tidak terlihat oleh pengirim.

---

## 4. Direktur

1. Anda mendapat notifikasi saat ada disposisi. Buka **Surat Masuk**, tab **Disposisi untuk Saya**.
2. Buka surat, klik **Tanggapi & Tunjuk PIC**.
3. Tulis tanggapan. Aktifkan **Tampilkan tanggapan ke pengirim** hanya jika pengirim boleh membacanya.
4. Pilih satu atau beberapa **PIC**. Pilihan PIC hanya berisi pegawai di perusahaan Anda.
5. Isi instruksi dan tenggat (opsional). PIC **langsung mendapat notifikasi**.
6. Pantau progres PIC di **Timeline**. PIC bisa ditambah lewat **Tambah PIC**.
   Anda juga bisa menutup surat dengan **Tandai Selesai**.

---

## 5. PIC (penanggung jawab)

1. Anda mendapat notifikasi (lonceng, push, email/WhatsApp) saat ditunjuk.
   Buka **Surat Masuk**, tab **Disposisi untuk Saya**.
2. Baca instruksi dan tenggat di bagian **Disposisi**.
3. Catat perkembangan dengan **Catat Progres**.
   Matikan **Tampilkan ke pengirim** jika catatan bersifat internal.
4. Setelah selesai, klik **Tandai Selesai** dan isi **Hasil tindak lanjut**.
   Untuk surat dari portal, hasil ini wajib diisi dan akan dibaca pengirim.

---

## 6. Apa yang terlihat oleh pengirim?

| Terlihat | Tidak terlihat |
|---|---|
| Status dan langkah alur | Nama petugas internal (ditampilkan sebagai Sekretariat/Direktur/Penanggung jawab) |
| Catatan pengembalian/penolakan | Catatan sekretariat untuk direktur |
| Progres yang ditandai "tampilkan ke pengirim" | Daftar nama PIC dan instruksi direktur |
| Tanggapan direktur yang dipublikasikan | Tanggapan direktur yang tidak dipublikasikan |
| Hasil tindak lanjut akhir | Progres yang ditandai internal |

## 7. Pertanyaan umum

- **Kenapa nomor agenda belum ada?** Nomor agenda baru terbit setelah sekretariat menerima surat.
- **Lupa kata sandi?** Pengirim menghubungi sekretariat. Sekretariat mengganti kata sandi lewat **Pengirim Eksternal → Edit**.
- **Perusahaan yang dituju tidak ada di pilihan "Ditujukan ke"?** Sekretariat pengelola akun menambahkannya di **Pengirim Eksternal → Edit → Boleh mengirim ke**.

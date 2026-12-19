# Installer dan pembaruan

## Menerbitkan versi baru (pemilik)

1. Merge perubahan ke `main`.
2. Buat tag versi lalu push:

   ```
   git tag v1.2.0
   git push origin v1.2.0
   ```

3. Workflow **Release** menjalankan tes, lalu menerbitkan GitHub Release berisi:
   - `esekolah-web3-1.2.0.zip` + `.sha256`: paket aplikasi lengkap (kode, `vendor`, aset hasil build).
   - `esekolah-installer-1.2.0.zip`: installer mini (`install.php` + `CARA-INSTAL.txt`).

Website klien yang sudah terpasang akan melihat versi ini di menu **Pembaruan**.

## Instal di hosting klien

Isi `CARA-INSTAL.txt`:

1. cPanel → MySQL Databases: buat database, user, lalu tambahkan user ke database (ALL PRIVILEGES).
2. Upload dan extract installer mini di folder website (`public_html`).
3. Buka `https://domain/install.php`, isi database dan akun admin, klik **Instal**.

Installer mengunduh rilis terbaru dari GitHub, memeriksa checksum, lalu menyusun:

```
~/esekolah-public_html/          (di luar web root)
    .env                         dibuat installer, berisi koneksi DB dan APP_KEY
    storage/                     log, sesi, cache view
    releases/<versi>/            kode aplikasi
    active.php                   menunjuk rilis yang aktif
~/public_html/
    index.php                    jembatan ke rilis aktif
    esekolah-config.php          lokasi folder di atas
    build/, *.jpg, folder upload aset dan foto
```

Setelah selesai, installer membuat tabel, mengisi data demo (opsional) dan akun admin, lalu
menghapus dirinya sendiri. Kalau folder induk `public_html` tidak bisa ditulisi, aplikasi
disimpan di `public_html/.esekolah` yang diblokir lewat `.htaccess`.

## Pembaruan dari dashboard

Menu **Pembaruan** → **Cek pembaharuan** → **Update ke x.y.z**:

1. Unduh paket dan cocokkan checksum `.sha256`.
2. Extract ke `releases/<versi>`, dicicil sekitar 8 detik per request, lalu salin aset `public/`
   ke web root (folder upload tidak dihapus).
3. Ganti `active.php` ke rilis baru, lalu request berikutnya menjalankan `migrate --force`.

Installer dan updater memecah pekerjaan jadi request pendek karena hosting bersama sering
memutus request yang lama (tes di cPanel asli: pembuatan 36 tabel terputus di tabel ke-35).
Kalau instalasi terputus, buka lagi `install.php` dan klik Instal: prosesnya dilanjutkan.

Dua rilis terakhir disimpan. `.env`, `storage` dan foto upload tidak pernah disentuh.
Tombol update hanya muncul di website yang dipasang lewat installer; server projek1 tetap
memakai deploy otomatis (lihat `production-deploy.md`).

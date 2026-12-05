PERSONAL NOTEPAD - AUTHENTICATOR EDITION

FILES
- index.php: aplikasi utama
- .htaccess: hardening folder aplikasi (Apache)
- storage/notes.json: penyimpanan catatan JSON
- storage/auth.json: konfigurasi secret TOTP (dibuat otomatis saat pertama dibuka)
- storage/.htaccess: menolak akses HTTP langsung ke seluruh isi storage

INSTALLASI
1. Upload seluruh isi paket ke /public_html/notepad/.
2. Pastikan folder storage dapat ditulis oleh PHP (umumnya permission folder 0750/0755 dan file 0640/0644 sesuai konfigurasi hosting). Ekstensi PHP yang diperlukan: json, mbstring, dan hash (umumnya aktif di cPanel). PHP 7.4 atau lebih baru.
3. Buka https://domain-anda.com/notepad/ (ganti domain-anda.com dengan domain tujuan; file utama: /notepad/index.php).
4. Pada aktivasi pertama, halaman menampilkan secret key. Tambahkan ke Google Authenticator secara manual:
   - Account name: Personal Notepad
   - Key: secret yang ditampilkan
   - Type: Time based
   Secret TOTP dibuat otomatis saat pertama kali halaman dibuka. File auth.json tidak disertakan dalam paket master; file tersebut dibuat otomatis di storage/.
5. Masukkan OTP 6 digit dari Google Authenticator dan jawab math CAPTCHA untuk mengaktifkan.
6. Setelah aktif, setiap akses baru/sesi baru memerlukan OTP dan CAPTCHA.

KEAMANAN
- Tidak ada username/password. Akses memakai TOTP 6 digit + math CAPTCHA.
- TOTP memakai HMAC-SHA1, periode 30 detik, toleransi waktu +/- 1 periode.
- Math CAPTCHA divalidasi di server dan kedaluwarsa setelah 10 menit.
- Setelah 8 percobaan login gagal, sesi dibatasi selama 5 menit.
- Simpan backup secret TOTP di tempat aman. Jika auth.json hilang, secret baru akan dibuat dan Google Authenticator lama tidak berlaku.
- Jangan publikasikan secret key. Jika secret terlanjur diketahui orang lain, hapus/reset storage/auth.json ketika aplikasi tidak sedang digunakan; lakukan aktivasi ulang.
- .htaccess berlaku untuk Apache/LiteSpeed. Jika hosting menggunakan Nginx murni, aturan .htaccess tidak berlaku dan akses /storage harus diblokir pada konfigurasi Nginx.
- Gunakan HTTPS. Jangan menyimpan password, API key, atau data sangat rahasia di notepad ini.

AKSESIBILITAS EDITOR
- Ukuran huruf editor awal 20 px.
- Tombol A- dan A+ mengubah ukuran huruf dari 16 px sampai 36 px.
- Ukuran huruf disimpan di browser pada perangkat yang digunakan.
- Nomor baris mengikuti ukuran huruf dan jarak baris editor.
- Kontrol dibuat lebih besar untuk penggunaan mobile dan layar sentuh.

PAKET MASTER / INSTALASI BARU
- Paket ini sengaja TIDAK menyertakan storage/auth.json. Setiap instalasi baru akan membuat secret Google Authenticator sendiri saat pertama kali dibuka.
- Paket ini menyertakan storage/notes.json kosong ([]) sebagai file awal.
- Untuk memasang di domain/cPanel lain, upload isi paket ke public_html/notepad/. Jangan menyalin auth.json dari instalasi lain jika ingin secret Google Authenticator baru.
- Jika ingin mempertahankan akun Google Authenticator yang sudah ada pada suatu instalasi, pertahankan file storage/auth.json milik instalasi tersebut.

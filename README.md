# looking-glass

Looking glass sederhana berbasis PHP untuk operator jaringan: **ping**, **traceroute**,
**MTR**, dan **WHOIS** dari server Anda ke tujuan mana pun, dengan tampilan gelap tanpa
CDN/library luar.

Hasil MTR dan traceroute dikelompokkan **per ASN** dan digambar sebagai diagram jalur,
jadi terlihat jelas operator mana saja yang dilewati paket.

## Fitur

- MTR (10 paket per hop), traceroute, ping (10 paket + grafik latensi), WHOIS (IP, domain, AS).
- **Diagram jalur per ASN**: hop dikelompokkan per Autonomous System (data dari DNS Team Cymru,
  di-cache), hop publik tanpa ASN (mis. IX) dipisah, hop privat di awal dianggap jaringan sendiri.
- Reverse DNS untuk setiap hop, tabel detail hop (loss, rata-rata, terbaik/terburuk).
- Alamat rapi yang bisa dibagikan: `/mtr/1.1.1.1`, `/ping/google.com`, `/whois/AS13335`
  (tautan lama `?cmd=...&target=...` tetap didukung).
- Keamanan:
  - target IP privat/khusus ditolak, termasuk hostname yang resolve ke IP privat;
  - argumen dijalankan lewat `escapeshellarg` + `timeout`;
  - batas per pengunjung (default 20 permintaan / 10 menit, jeda 4 detik) dan
    maksimal 3 perintah berjalan bersamaan.
- IPv4 dan IPv6.

## Kebutuhan

- Linux dengan nginx + PHP-FPM 8.0 atau lebih baru.
- Paket: `mtr`, `traceroute`, `iputils` (ping), `whois`, `bind-utils`/`dnsutils` (dig).

Contoh AlmaLinux/Rocky 9:

```bash
dnf install -y nginx php-fpm mtr traceroute iputils whois bind-utils
```

Debian/Ubuntu:

```bash
apt install -y nginx php-fpm mtr-tiny traceroute iputils-ping whois dnsutils
```

## Instalasi

```bash
git clone https://github.com/fahry2708/looking-glass.git /var/www/lookingglass
cd /var/www/lookingglass
cp config.example.php config.php
vi config.php            # nama jaringan, ASN, lokasi, IP server, dst.

# folder data (cache ASN, rate limit) harus bisa ditulis user PHP-FPM
install -d -m 750 -o apache -g apache /var/lib/lookingglass   # Debian/Ubuntu: -o www-data -g www-data

cp deploy/nginx.conf.example /etc/nginx/conf.d/lg.example.com.conf
vi /etc/nginx/conf.d/lg.example.com.conf   # ganti server_name, root, socket php-fpm
nginx -t && systemctl enable --now php-fpm nginx && systemctl reload nginx
```

Lalu pasang HTTPS, misalnya `certbot --nginx -d lg.example.com`.

## Konfigurasi

Semua pengaturan ada di `config.php` (salinan dari `config.example.php`):

| Kunci | Keterangan |
|---|---|
| `nama_situs` | Judul situs, default `Looking Glass` |
| `nama_jaringan` | Nama jaringan/operator yang tampil di header dan diagram |
| `asn` | Nomor AS jaringan Anda |
| `lokasi` | Lokasi server, kosong = tidak ditampilkan |
| `host` | Nama host LG di diagram "Sumber", kosong = otomatis dari domain |
| `ip_server` | IP server untuk tes dari sisi pengunjung, kosong = kartu disembunyikan |
| `logo` | Path logo (mis. `/logo.png`), kosong = tanpa logo |
| `footer` | Teks/HTML tambahan di footer |
| `zona_waktu` | Zona waktu PHP |
| `data_dir` | Folder cache dan rate limit |
| `maks_slot`, `jeda_min`, `kuota` | Batas pemakaian |

`config.php` tidak ikut di-commit (ada di `.gitignore`).

## Catatan

- **PATH PHP-FPM**: PHP-FPM biasanya berjalan dengan PATH terbatas, padahal `ping` dan
  `mtr-packet` ada di `/usr/sbin`. `api.php` sudah menyetel `PATH` dan `MTR_PACKET` sendiri.
  Kalau `mtr-packet` Anda ada di lokasi lain, sesuaikan fungsi `jalankan()`.
- **SELinux** (RHEL/Alma/Rocky): dalam mode enforcing, PHP-FPM bisa diblokir saat menjalankan
  `mtr`/`ping`. Cek `ausearch -m avc -ts recent` kalau perintah gagal tanpa pesan jelas.
- **Packet loss di hop tengah** yang tidak berlanjut ke hop berikutnya biasanya karena router
  membatasi balasan ICMP, bukan gangguan nyata. Penjelasan ini juga tampil di halaman.
- Data ASN diambil lewat DNS `origin.asn.cymru.com` / `origin6.asn.cymru.com`, jadi server
  butuh resolver DNS yang berfungsi.

## Lisensi

MIT

<?php
// Salin file ini menjadi config.php lalu sesuaikan isinya.
// Selama config.php belum ada, nilai contoh di bawah yang dipakai.
return [
    'nama_situs'    => 'Looking Glass',
    'nama_jaringan' => 'Contoh Net',          // nama jaringan/operator
    'asn'           => 64500,                 // nomor AS jaringan Anda
    'lokasi'        => 'Jakarta, Indonesia',  // kosongkan untuk menyembunyikan
    'host'          => '',                    // nama host LG; kosong = otomatis dari domain yang diakses
    'ip_server'     => '',                    // IP server untuk tes dari sisi pengunjung; kosong = kartu disembunyikan
    'logo'          => '',                    // mis. '/logo.png'; kosong = tanpa logo
    'footer'        => '',                    // teks/HTML tambahan di footer (tidak di-escape)
    'zona_waktu'    => 'Asia/Jakarta',
    'base'          => '',                    // subfolder jika tidak di root domain, mis. '/lg'

    // pilihan server: looking glass lain yang bisa dipilih pengunjung dari halaman ini.
    // Server lain itu harus mencantumkan domain halaman ini di 'cors_izin' miliknya.
    'nama_server'   => '',                    // label server ini di pilihan; kosong = nama host
    'server_lain'   => [
        // ['id' => 'jkt', 'nama' => 'lg.contoh.net', 'jaringan' => 'Contoh Net', 'asn' => 64501,
        //  'lokasi' => 'Jakarta', 'api' => 'https://lg.contoh.net/api.php'],
    ],
    // domain lain yang boleh memakai API server ini, mis. ['https://contoh.id']
    'cors_izin'     => [],
    'mtr_packet'    => '',                    // path mtr-packet; kosong = dicari otomatis

    // batas pemakaian
    'data_dir'      => '/var/lib/lookingglass', // cache ASN, rate limit, lock
    'maks_slot'     => 3,   // perintah yang boleh jalan bersamaan
    'jeda_min'      => 4,   // detik minimal antar permintaan per pengunjung
    'kuota'         => 20,  // permintaan per 10 menit per pengunjung
];

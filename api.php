<?php
// Looking Glass - API (JSON)
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$CFG = require is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/config.example.php';
define('SELF_ASN',  (int) $CFG['asn']);
define('SELF_NAME', (string) $CFG['nama_jaringan']);
define('DATA_DIR',  (string) $CFG['data_dir']);
define('MAX_SLOT',  (int) $CFG['maks_slot']);   // perintah yang boleh jalan bersamaan
define('JEDA_MIN',  (int) $CFG['jeda_min']);    // detik antar permintaan per pengunjung
define('KUOTA',     (int) $CFG['kuota']);       // permintaan per 10 menit per pengunjung

// izinkan halaman looking glass di domain lain memakai server ini (pilihan server)
$asal = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($asal !== '' && in_array($asal, (array) ($CFG['cors_izin'] ?? []), true)) {
    header('Access-Control-Allow-Origin: ' . $asal);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function keluar(array $a, int $code = 200): void {
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function gagal(string $pesan, int $code = 400): void { keluar(['error' => $pesan], $code); }

function ip_publik($ip): bool {
    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

function mtr_packet(): string {
    global $CFG;
    if (!empty($CFG['mtr_packet'])) return (string) $CFG['mtr_packet'];
    foreach (['/usr/sbin/mtr-packet', '/usr/bin/mtr-packet', '/usr/local/sbin/mtr-packet', '/usr/local/bin/mtr-packet'] as $p) {
        if (is_file($p)) return $p;
    }
    return 'mtr-packet';
}
function jalankan(array $args, int $batas): string {
    // PHP-FPM berjalan dengan PATH terbatas; ping dan mtr-packet bisa ada di /usr/sbin
    $cmd = 'PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin MTR_PACKET=' . escapeshellarg(mtr_packet()) . ' timeout ' . $batas . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    return (string) shell_exec($cmd);
}

// ---------- cache kecil berbasis file ----------
function cache_baca(string $nama): array {
    $f = DATA_DIR . "/$nama.json";
    if (!is_file($f)) return [];
    $d = json_decode((string) @file_get_contents($f), true);
    return is_array($d) ? $d : [];
}
function cache_tulis(string $nama, array $d): void {
    @file_put_contents(DATA_DIR . "/$nama.json", json_encode($d), LOCK_EX);
}

// ---------- info ASN lewat DNS Team Cymru ----------
function txt(string $nama): ?string {
    $r = @dns_get_record($nama, DNS_TXT);
    if (!$r || empty($r[0]['txt'])) return null;
    return $r[0]['txt'];
}
function asn_dari_ip(?string $ip, array &$cache): ?int {
    if (!ip_publik($ip)) return null;
    $k = "ip:$ip";
    if (isset($cache[$k]) && $cache[$k]['t'] > time() - 86400) return $cache[$k]['v'];
    $asn = null;
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $q = implode('.', array_reverse(explode('.', $ip))) . '.origin.asn.cymru.com';
    } else {
        $hex = str_split(bin2hex((string) inet_pton($ip)));
        $q = implode('.', array_reverse($hex)) . '.origin6.asn.cymru.com';
    }
    $t = txt($q);
    if ($t && preg_match('/^\s*(\d+)/', $t, $m)) $asn = (int) $m[1];
    $cache[$k] = ['t' => time(), 'v' => $asn];
    return $asn;
}
function asn_info(int $asn, array &$cache): array {
    $k = "as:$asn";
    if (isset($cache[$k]) && $cache[$k]['t'] > time() - 7 * 86400) return $cache[$k]['v'];
    $info = ['name' => '', 'cc' => ''];
    $t = txt("AS$asn.asn.cymru.com");
    if ($t) {
        $p = array_map('trim', explode('|', $t));
        $info['cc'] = $p[1] ?? '';
        $nama = $p[4] ?? '';
        $nama = preg_replace('/,\s*[A-Z]{2}$/', '', $nama);     // buang ", US" di akhir
        $info['name'] = $nama;
    }
    $cache[$k] = ['t' => time(), 'v' => $info];
    return $info;
}

// ---------- reverse DNS (sekali jalan, batas waktu pendek) ----------
function ptr_banyak(array $ips): array {
    $ips = array_values(array_unique(array_filter($ips, 'ip_publik')));
    if (!$ips) return [];
    $args = ['dig', '+noall', '+answer', '+time=1', '+tries=1'];
    foreach ($ips as $ip) { $args[] = '-x'; $args[] = $ip; }
    $out = jalankan($args, 6);
    $peta = [];
    foreach (explode("\n", $out) as $l) {
        if (preg_match('/^(\S+)\.\s+\d+\s+IN\s+PTR\s+(\S+)\.$/', trim($l), $m)) {
            $peta[$m[1]] = $m[2];
        }
    }
    $hasil = [];
    foreach ($ips as $ip) {
        $arpa = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            ? implode('.', array_reverse(explode('.', $ip))) . '.in-addr.arpa'
            : implode('.', array_reverse(str_split(bin2hex((string) inet_pton($ip))))) . '.ip6.arpa';
        if (isset($peta[$arpa])) $hasil[$ip] = $peta[$arpa];
    }
    return $hasil;
}

// ---------- kelompokkan hop per ASN ----------
function jalur_asn(array &$hops, array &$cache): array {
    foreach ($hops as &$h) {
        if ($h['ip'] && $h['asn'] === null) $h['asn'] = asn_dari_ip($h['ip'], $cache);
        $h['privat'] = $h['ip'] !== null && !ip_publik($h['ip']);
    }
    unset($h);
    $seg = [];
    $cur = null;
    foreach ($hops as $i => $h) {
        $k = $h['asn'] ?? (($h['ip'] !== null && !$h['privat']) ? 0 : null);
        if ($k !== null && ($cur === null || $seg[$cur]['asn'] !== $k)) {
            $seg[] = ['asn' => $k, 'hops' => []];
            $cur = count($seg) - 1;
        } elseif ($cur === null) {
            // hop awal tanpa ASN (privat): milik jaringan sendiri
            $seg[] = ['asn' => SELF_ASN, 'hops' => []];
            $cur = 0;
        }
        $seg[$cur]['hops'][] = $i;
    }
    foreach ($seg as &$s) {
        $info = $s['asn'] === 0 ? ['name' => 'IX / alamat tanpa ASN', 'cc' => ''] : asn_info($s['asn'], $cache);
        if ($s['asn'] === SELF_ASN && $info['name'] === '') $info['name'] = SELF_NAME;
        $s += $info;
        $rtt = [];
        foreach ($s['hops'] as $i) if ($hops[$i]['rtt'] !== null) $rtt[] = $hops[$i]['rtt'];
        $s['rtt_min'] = $rtt ? min($rtt) : null;
        $s['rtt_max'] = $rtt ? max($rtt) : null;
        $s['hop_awal'] = $hops[$s['hops'][0]]['n'];
        $s['hop_akhir'] = $hops[end($s['hops'])]['n'];
    }
    unset($s);
    // hop tanpa jawaban di ujung jalur tidak dihitung sebagai milik AS terakhir
    return $seg;
}

// ================= mulai =================
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') gagal('Metode tidak diizinkan', 405);
if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0750, true);

$cmd = (string) ($_POST['cmd'] ?? '');
$target = strtolower(trim((string) ($_POST['target'] ?? '')));
if (!in_array($cmd, ['ping', 'traceroute', 'mtr', 'whois'], true)) gagal('Perintah tidak dikenal.');
if ($target === '' || strlen($target) > 253) gagal('Masukkan IP, hostname, atau nomor AS.');

$isIp   = filter_var($target, FILTER_VALIDATE_IP) !== false;
$isHost = (bool) preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/', $target);
$isAsn  = (bool) preg_match('/^as[0-9]{1,10}$/', $target);

$alamat = $target;
if ($cmd === 'whois') {
    if (!($isIp || $isHost || $isAsn)) gagal('WHOIS menerima IP, nama domain, atau nomor AS (contoh: AS' . SELF_ASN . ').');
    if ($isIp && !ip_publik($target)) gagal('IP privat atau khusus tidak bisa di-WHOIS.');
} else {
    if (!($isIp || $isHost)) gagal('Masukkan IP atau hostname yang valid.');
    if ($isIp) {
        if (!ip_publik($target)) gagal('IP privat atau khusus tidak diizinkan.');
    } else {
        $daftar = @gethostbynamel($target) ?: [];
        if (!$daftar) {
            $aaaa = @dns_get_record($target, DNS_AAAA) ?: [];
            foreach ($aaaa as $r) if (!empty($r['ipv6'])) $daftar[] = $r['ipv6'];
        }
        if (!$daftar) gagal('Hostname tidak bisa di-resolve.');
        foreach ($daftar as $ip) if (!ip_publik($ip)) gagal('Hostname mengarah ke IP privat atau khusus.');
        $alamat = $daftar[0];
    }
}

// ---------- batas permintaan per pengunjung ----------
$klien = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$rlf = fopen(DATA_DIR . '/rl-' . md5($klien), 'c+');
if ($rlf && flock($rlf, LOCK_EX)) {
    $isi = json_decode((string) stream_get_contents($rlf), true);
    $riwayat = array_values(array_filter(is_array($isi) ? $isi : [], fn($t) => is_int($t) && $t > time() - 600));
    if ($riwayat && time() - end($riwayat) < JEDA_MIN) { flock($rlf, LOCK_UN); gagal('Terlalu cepat, tunggu beberapa detik lalu coba lagi.', 429); }
    if (count($riwayat) >= KUOTA) { flock($rlf, LOCK_UN); gagal('Batas ' . KUOTA . ' permintaan per 10 menit tercapai. Coba lagi nanti.', 429); }
    $riwayat[] = time();
    ftruncate($rlf, 0); rewind($rlf); fwrite($rlf, json_encode($riwayat));
    flock($rlf, LOCK_UN);
}

// ---------- batas perintah bersamaan ----------
$slot = null;
for ($i = 0; $i < MAX_SLOT; $i++) {
    $f = fopen(DATA_DIR . "/slot-$i.lock", 'c');
    if ($f && flock($f, LOCK_EX | LOCK_NB)) { $slot = $f; break; }
}
if (!$slot) gagal('Server sedang sibuk, coba lagi sebentar.', 503);

$mulai = microtime(true);
$cache = cache_baca('asn');
$v6 = filter_var($alamat, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
$hasil = ['cmd' => $cmd, 'target' => $target, 'alamat' => $alamat,
          'sumber' => ['host' => (string) ($CFG['host'] ?: ($_SERVER['HTTP_HOST'] ?? '')), 'asn' => SELF_ASN, 'name' => SELF_NAME]];

switch ($cmd) {
    case 'ping':
        $raw = jalankan(array_merge(['ping'], $v6 ? ['-6'] : [], ['-c', '10', '-i', '0.3', '-W', '2', $alamat]), 20);
        $ping = ['kirim' => null, 'terima' => null, 'loss' => null, 'min' => null, 'avg' => null, 'max' => null, 'mdev' => null, 'seri' => []];
        foreach (explode("\n", $raw) as $l) {
            if (preg_match('/icmp_seq=(\d+).*time=([\d.]+)/', $l, $m)) $ping['seri'][(int) $m[1]] = (float) $m[2];
        }
        if (preg_match('/(\d+) packets transmitted, (\d+) received.*?([\d.]+)% packet loss/', $raw, $m)) {
            $ping['kirim'] = (int) $m[1]; $ping['terima'] = (int) $m[2]; $ping['loss'] = (float) $m[3];
            $s = [];
            for ($i = 1; $i <= $ping['kirim']; $i++) $s[] = $ping['seri'][$i] ?? null;
            $ping['seri'] = $s;
        }
        if (preg_match('#= ([\d.]+)/([\d.]+)/([\d.]+)/([\d.]+) ms#', $raw, $m)) {
            [$ping['min'], $ping['avg'], $ping['max'], $ping['mdev']] = [(float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4]];
        }
        $hasil['ping'] = $ping;
        $hasil['raw'] = $raw;
        break;

    case 'traceroute':
        $raw = jalankan(array_merge(['traceroute'], $v6 ? ['-6'] : [], ['-n', '-q', '1', '-w', '1', '-m', '30', $alamat]), 50);
        $hops = [];
        foreach (explode("\n", $raw) as $l) {
            if (!preg_match('/^\s*(\d+)\s+(.*)$/', $l, $m)) continue;
            $h = ['n' => (int) $m[1], 'ip' => null, 'asn' => null, 'rtt' => null, 'best' => null, 'worst' => null, 'loss' => null, 'ptr' => null];
            if (preg_match('/^([0-9a-f:.]+)\s+([\d.]+)\s*ms/i', trim($m[2]), $x)) {
                $h['ip'] = $x[1]; $h['rtt'] = (float) $x[2];
            }
            $hops[] = $h;
        }
        // buang deretan "*" di ujung (target tidak menjawab), sisakan satu sebagai penanda
        while (count($hops) > 1 && $hops[count($hops) - 1]['ip'] === null && $hops[count($hops) - 2]['ip'] === null) array_pop($hops);
        $ptr = ptr_banyak(array_column($hops, 'ip'));
        foreach ($hops as &$h) if ($h['ip'] && isset($ptr[$h['ip']])) $h['ptr'] = $ptr[$h['ip']];
        unset($h);
        $hasil['jalur'] = jalur_asn($hops, $cache);
        $hasil['hops'] = $hops;
        $hasil['sampai'] = (bool) array_filter($hops, fn($h) => $h['ip'] === $alamat);
        $hasil['raw'] = $raw;
        break;

    case 'mtr':
        $raw = jalankan(array_merge(['mtr'], $v6 ? ['-6'] : [], ['-r', '-c', '10', '-i', '0.5', '-z', '-n', '--json', $alamat]), 45);
        $j = json_decode($raw, true);
        if (!is_array($j) || empty($j['report']['hubs'])) {
            // -i < 1 detik bisa ditolak untuk non-root: ulangi dengan interval standar
            $raw = jalankan(array_merge(['mtr'], $v6 ? ['-6'] : [], ['-r', '-c', '10', '-z', '-n', '--json', $alamat]), 45);
            $j = json_decode($raw, true);
        }
        if (!is_array($j) || empty($j['report']['hubs'])) { flock($slot, LOCK_UN); gagal('MTR gagal dijalankan: ' . substr(trim($raw), 0, 200), 500); }
        $hops = [];
        foreach ($j['report']['hubs'] as $hb) {
            $ip = ($hb['host'] ?? '???') === '???' ? null : (string) $hb['host'];
            $asn = (isset($hb['ASN']) && preg_match('/AS(\d+)/', (string) $hb['ASN'], $a)) ? (int) $a[1] : null;
            $hops[] = ['n' => (int) $hb['count'], 'ip' => $ip, 'asn' => $asn,
                       'rtt' => $ip ? (float) $hb['Avg'] : null, 'best' => $ip ? (float) $hb['Best'] : null,
                       'worst' => $ip ? (float) $hb['Wrst'] : null, 'stdev' => $ip ? (float) $hb['StDev'] : null,
                       'loss' => (float) $hb['Loss%'], 'snt' => (int) $hb['Snt'], 'ptr' => null];
        }
        $ptr = ptr_banyak(array_column($hops, 'ip'));
        foreach ($hops as &$h) if ($h['ip'] && isset($ptr[$h['ip']])) $h['ptr'] = $ptr[$h['ip']];
        unset($h);
        $hasil['jalur'] = jalur_asn($hops, $cache);
        $hasil['hops'] = $hops;
        $hasil['sampai'] = (bool) array_filter($hops, fn($h) => $h['ip'] === $alamat);
        // teks laporan seperti mtr -r untuk tampilan mentah
        $t = sprintf("%-4s %-16s %-10s %6s %5s %7s %7s %7s %7s\n", 'Hop', 'Host', 'ASN', 'Loss%', 'Snt', 'Avg', 'Best', 'Wrst', 'StDev');
        foreach ($hops as $h) {
            $t .= sprintf("%-4s %-16s %-10s %6.1f %5d %7s %7s %7s %7s\n", $h['n'] . '.', $h['ip'] ?? '???',
                $h['asn'] ? 'AS' . $h['asn'] : '-', $h['loss'], $h['snt'],
                $h['rtt'] !== null ? number_format($h['rtt'], 1) : '-', $h['best'] !== null ? number_format($h['best'], 1) : '-',
                $h['worst'] !== null ? number_format($h['worst'], 1) : '-', $h['stdev'] !== null ? number_format($h['stdev'], 1) : '-');
        }
        $hasil['raw'] = $t;
        break;

    case 'whois':
        $raw = jalankan(['whois', $target], 20);
        $hasil['raw'] = mb_substr($raw, 0, 30000);
        break;
}

cache_tulis('asn', $cache);
flock($slot, LOCK_UN);
$hasil['durasi'] = round(microtime(true) - $mulai, 1);
keluar($hasil);

<?php
$CFG = require is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/config.example.php';
date_default_timezone_set((string) $CFG['zona_waktu']);
function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
$nama = (string) $CFG['nama_jaringan'];
$asn = (int) $CFG['asn'];
$hostLg = (string) ($CFG['host'] ?: ($_SERVER['HTTP_HOST'] ?? ''));
$base = rtrim((string) ($CFG['base'] ?? ''), '/');
// server pertama = server ini; server_lain = looking glass lain yang bisa dipilih
$servers = [['id' => 'lokal', 'nama' => (string) (($CFG['nama_server'] ?? '') ?: $hostLg), 'jaringan' => $nama, 'asn' => $asn,
             'lokasi' => (string) $CFG['lokasi'], 'api' => $base . '/api.php']];
foreach ((array) ($CFG['server_lain'] ?? []) as $sv) {
    if (empty($sv['id']) || empty($sv['api'])) continue;
    $servers[] = ['id' => (string) $sv['id'], 'nama' => (string) ($sv['nama'] ?? $sv['id']), 'jaringan' => (string) ($sv['jaringan'] ?? ''),
                  'asn' => (int) ($sv['asn'] ?? 0), 'lokasi' => (string) ($sv['lokasi'] ?? ''), 'api' => (string) $sv['api']];
}
$JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
$ipPengunjung = $_SERVER['REMOTE_ADDR'] ?? '';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($CFG['nama_situs']) ?> · <?= h($nama) ?> AS<?= $asn ?></title>
<meta name="description" content="<?= h($CFG['nama_situs']) ?> <?= h($nama) ?> (AS<?= $asn ?>): ping, traceroute, MTR, dan WHOIS dari jaringan <?= h($nama) ?>, lengkap dengan diagram jalur per ASN.">
<?php if ($CFG['logo']): ?><link rel="icon" href="<?= h($CFG['logo']) ?>"><?php endif; ?>
<style>
:root{
  --bg:#070b16; --bg2:#0c1324; --kartu:rgba(17,25,46,.72); --garis:rgba(148,163,184,.14);
  --teks:#e6ebf5; --redup:#8b97b0; --aksen:#38bdf8; --aksen2:#818cf8; --ok:#34d399; --warn:#fbbf24; --bahaya:#f87171;
  --mono:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;
}
*{box-sizing:border-box}
html,body{margin:0}
body{font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Ubuntu,sans-serif;color:var(--teks);background:var(--bg);min-height:100vh;
  background-image:radial-gradient(1200px 600px at 10% -10%,rgba(56,189,248,.16),transparent 60%),radial-gradient(900px 500px at 100% 0%,rgba(129,140,248,.18),transparent 60%),
  linear-gradient(rgba(148,163,184,.05) 1px,transparent 1px),linear-gradient(90deg,rgba(148,163,184,.05) 1px,transparent 1px);
  background-size:auto,auto,44px 44px,44px 44px}
a{color:var(--aksen);text-decoration:none} a:hover{text-decoration:underline}
.wadah{max-width:1180px;margin:0 auto;padding:28px 20px 40px}
header.atas{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:26px}
.merek{display:flex;align-items:center;gap:14px}
.merek img{height:46px;width:auto;filter:drop-shadow(0 4px 14px rgba(56,189,248,.35))}
.merek h1{margin:0;font-size:22px;letter-spacing:.2px}
.merek h1 span{background:linear-gradient(90deg,var(--aksen),var(--aksen2));-webkit-background-clip:text;background-clip:text;color:transparent}
.merek p{margin:2px 0 0;color:var(--redup);font-size:13px}
.lencana{display:flex;gap:8px;flex-wrap:wrap}
.lencana span{font-size:12px;padding:6px 10px;border:1px solid var(--garis);border-radius:999px;background:rgba(15,23,42,.6);color:var(--redup)}
.lencana b{color:var(--teks);font-weight:600}
.titik{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--ok);box-shadow:0 0 0 0 rgba(52,211,153,.6);animation:denyut 2s infinite;margin-right:6px;vertical-align:1px}
@keyframes denyut{70%{box-shadow:0 0 0 8px rgba(52,211,153,0)}100%{box-shadow:0 0 0 0 rgba(52,211,153,0)}}
.kartu{background:var(--kartu);border:1px solid var(--garis);border-radius:18px;padding:22px;backdrop-filter:blur(10px);box-shadow:0 20px 50px -20px rgba(0,0,0,.6)}
.server{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 14px;font-size:13px;color:var(--redup)}
.server button{all:unset;cursor:pointer;display:flex;flex-direction:column;gap:1px;padding:8px 14px;border-radius:12px;border:1px solid var(--garis);background:rgba(2,6,23,.5);color:var(--redup);transition:.15s}
.server button b{color:var(--teks);font-size:13.5px}
.server button small{font:11.5px var(--mono)}
.server button:hover{border-color:rgba(56,189,248,.5)}
.server button[aria-checked=true]{border-color:rgba(56,189,248,.8);background:linear-gradient(135deg,rgba(56,189,248,.16),rgba(129,140,248,.16));box-shadow:0 0 0 3px rgba(56,189,248,.1)}
.tab{display:flex;gap:6px;background:rgba(2,6,23,.55);padding:5px;border-radius:14px;border:1px solid var(--garis);width:max-content;max-width:100%;overflow-x:auto}
.tab button{all:unset;cursor:pointer;padding:9px 16px;border-radius:10px;color:var(--redup);font-weight:600;font-size:14px;white-space:nowrap;transition:.15s}
.tab button:hover{color:var(--teks)}
.tab button[aria-selected=true]{background:linear-gradient(135deg,rgba(56,189,248,.22),rgba(129,140,248,.22));color:#fff;box-shadow:inset 0 0 0 1px rgba(125,211,252,.35)}
form.cari{display:flex;gap:10px;margin-top:16px;flex-wrap:wrap}
.isian{flex:1 1 320px;position:relative}
.isian input{width:100%;padding:14px 16px;border-radius:12px;border:1px solid var(--garis);background:rgba(2,6,23,.7);color:var(--teks);font:15px var(--mono);outline:none;transition:.15s}
.isian input:focus{border-color:rgba(56,189,248,.6);box-shadow:0 0 0 4px rgba(56,189,248,.12)}
.tombol{all:unset;cursor:pointer;padding:14px 22px;border-radius:12px;font-weight:700;color:#04121f;background:linear-gradient(135deg,var(--aksen),var(--aksen2));box-shadow:0 10px 24px -10px rgba(56,189,248,.7);transition:.15s;text-align:center}
.tombol:hover{transform:translateY(-1px)} .tombol[disabled]{opacity:.55;cursor:wait;transform:none}
.saran{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;font-size:13px;color:var(--redup);align-items:center}
.saran button{all:unset;cursor:pointer;padding:5px 10px;border-radius:8px;border:1px dashed var(--garis);font-family:var(--mono);font-size:12.5px;color:#cbd5e1}
.saran button:hover{border-color:var(--aksen);color:#fff}
.ket{color:var(--redup);font-size:13px;margin-top:10px}
#hasil{margin-top:22px;display:none}
.judul-hasil{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.judul-hasil h2{margin:0;font-size:17px}
.judul-hasil h2 code{font-family:var(--mono);color:var(--aksen);font-size:15px}
.aksi{display:flex;gap:8px}
.aksi button{all:unset;cursor:pointer;font-size:12.5px;padding:7px 11px;border-radius:9px;border:1px solid var(--garis);color:var(--redup)}
.aksi button:hover{color:#fff;border-color:rgba(56,189,248,.5)}
.muat{display:flex;align-items:center;gap:14px;padding:26px;color:var(--redup)}
.putar{width:26px;height:26px;border-radius:50%;border:3px solid rgba(148,163,184,.2);border-top-color:var(--aksen);animation:putar .8s linear infinite}
@keyframes putar{to{transform:rotate(360deg)}}
.galat{padding:14px 16px;border-radius:12px;background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.35);color:#fecaca}
.statistik{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;margin-bottom:16px}
.stat{padding:14px;border-radius:14px;background:rgba(2,6,23,.55);border:1px solid var(--garis)}
.stat small{display:block;color:var(--redup);font-size:12px;text-transform:uppercase;letter-spacing:.6px}
.stat b{font-size:22px;font-family:var(--mono)} .stat i{font-style:normal;color:var(--redup);font-size:13px;margin-left:3px}
.blok{margin-top:18px}
.blok h3{font-size:13px;text-transform:uppercase;letter-spacing:.8px;color:var(--redup);margin:0 0 10px;font-weight:600}
/* diagram jalur AS */
.jalur{display:flex;align-items:stretch;gap:0;overflow-x:auto;padding:6px 2px 14px}
.simpul{flex:1 1 150px;min-width:140px;max-width:260px;border-radius:16px;padding:14px;background:rgba(2,6,23,.65);border:1px solid var(--warna,var(--garis));
  box-shadow:0 0 0 1px rgba(0,0,0,.2),0 12px 30px -16px var(--warna,transparent);position:relative;cursor:default;transition:.15s}
.simpul:hover,.simpul.sorot{transform:translateY(-2px);box-shadow:0 0 0 1px var(--warna),0 16px 36px -14px var(--warna)}
.simpul .as{font:700 16px var(--mono);color:var(--warna,var(--teks))}
.simpul .nama{font-size:13px;margin-top:2px;line-height:1.35;word-break:break-word}
.simpul .meta{font-size:12px;color:var(--redup);margin-top:8px;display:flex;flex-direction:column;gap:2px}
.simpul.ujung{--warna:#64748b;flex:0 1 150px;min-width:120px}
.simpul.ujung .as{font-size:13px;color:var(--redup);text-transform:uppercase;letter-spacing:.6px}
.simpul.ujung .nama{font:600 14px var(--mono);color:var(--teks)}
.panah{flex:0 0 62px;align-self:center;position:relative;height:2px;background:linear-gradient(90deg,var(--dari,#334155),var(--ke,#334155))}
.panah::after{content:"";position:absolute;right:-1px;top:-5px;border:6px solid transparent;border-left:8px solid var(--ke,#334155);border-right:0}
.panah span{position:absolute;top:-19px;left:50%;transform:translateX(-50%);font:11px var(--mono);color:var(--redup);white-space:nowrap}
/* tabel hop */
.tabel{width:100%;border-collapse:separate;border-spacing:0 4px;font-size:13.5px}
.tabel th{text-align:left;font-weight:600;color:var(--redup);font-size:12px;text-transform:uppercase;letter-spacing:.5px;padding:4px 10px}
.tabel td{padding:9px 10px;background:rgba(2,6,23,.5);font-family:var(--mono);vertical-align:middle}
.tabel tr td:first-child{border-radius:10px 0 0 10px;border-left:3px solid var(--warna,#334155)}
.tabel tr td:last-child{border-radius:0 10px 10px 0}
.tabel tr.sorot td{background:rgba(56,189,248,.08)}
.tabel .host{font-family:system-ui;font-size:13px} .tabel .host small{display:block;color:var(--redup);font-family:var(--mono);font-size:12px}
.tag{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11.5px;border:1px solid var(--warna,var(--garis));color:var(--warna,var(--redup));white-space:nowrap}
.bar{height:6px;border-radius:6px;background:rgba(148,163,184,.12);overflow:hidden;min-width:70px}
.bar i{display:block;height:100%;border-radius:6px;background:linear-gradient(90deg,var(--ok),var(--warn),var(--bahaya));background-size:400px 100%}
.loss0{color:var(--ok)} .loss1{color:var(--warn)} .loss2{color:var(--bahaya)}
.redup{color:var(--redup)}
pre.mentah{margin:0;background:#020617;border:1px solid var(--garis);border-radius:12px;padding:14px;font:12.5px/1.5 var(--mono);color:#cbd5e1;overflow:auto;max-height:420px;white-space:pre}
pre.mentah .k{color:var(--aksen)}
details summary{cursor:pointer;color:var(--redup);font-size:13px;margin:16px 0 8px}
.grafik{width:100%;height:90px;display:block}
.info{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin-top:22px}
.info .kartu{padding:18px}
.info h4{margin:0 0 6px;font-size:14px} .info p{margin:0;color:var(--redup);font-size:13.5px}
.info code{font-family:var(--mono);color:#e2e8f0;background:rgba(2,6,23,.6);padding:1px 6px;border-radius:6px}
footer{margin-top:28px;text-align:center;color:var(--redup);font-size:13px}
footer p{margin:4px 0}
@media (max-width:720px){
  .jalur{flex-direction:column;align-items:stretch}
  .simpul{max-width:none}
  .panah{flex:0 0 34px;width:2px;height:auto;align-self:center;background:linear-gradient(180deg,var(--dari,#334155),var(--ke,#334155))}
  .panah::after{right:auto;left:-5px;top:auto;bottom:-1px;border:6px solid transparent;border-top:8px solid var(--ke,#334155);border-bottom:0}
  .panah span{top:50%;left:14px;transform:translateY(-50%)}
  .tabel .sembunyi{display:none}
  .wadah{padding:18px 14px 30px}
  .kartu{padding:16px}
  .tab{width:100%} .tab button{flex:1;text-align:center;padding:9px 6px}
  .tombol{flex:1 1 100%}
  .lencana span{font-size:11.5px}
  .simpul,.simpul.ujung{flex:0 0 auto;min-width:0}
}
</style>
</head>
<body>
<div class="wadah">
  <header class="atas">
    <div class="merek">
      <?php if ($CFG['logo']): ?><img src="<?= h($CFG['logo']) ?>" alt="<?= h($nama) ?>"><?php endif; ?>
      <div>
        <h1><span><?= h($nama) ?></span> <?= h($CFG['nama_situs']) ?></h1>
        <p>Uji koneksi dari jaringan <?= h($nama) ?> ke tujuan mana pun</p>
      </div>
    </div>
    <div class="lencana">
      <span><i class="titik"></i><b id="lenAsn">AS<?= $asn ?></b> · <span id="lenNama" style="all:unset"><?= h($nama) ?></span></span>
      <span id="lenLok"<?= $CFG['lokasi'] ? '' : ' hidden' ?>>Lokasi <b><?= h($CFG['lokasi']) ?></b></span>
      <span>IP Anda <b id="ipku"><?= htmlspecialchars($ipPengunjung) ?></b></span>
    </div>
  </header>

  <main class="kartu">
    <?php if (count($servers) > 1): ?>
    <div class="server" role="radiogroup" aria-label="Pilih server">Server:
      <?php foreach ($servers as $i => $sv): ?>
      <button type="button" role="radio" data-id="<?= h($sv['id']) ?>" aria-checked="<?= $i === 0 ? 'true' : 'false' ?>"><b><?= h($sv['nama']) ?></b><small><?= $sv['asn'] ? 'AS' . $sv['asn'] : '' ?><?= $sv['jaringan'] ? ' · ' . h($sv['jaringan']) : '' ?></small></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="tab" role="tablist">
      <button role="tab" data-cmd="mtr" aria-selected="true">MTR</button>
      <button role="tab" data-cmd="traceroute" aria-selected="false">Traceroute</button>
      <button role="tab" data-cmd="ping" aria-selected="false">Ping</button>
      <button role="tab" data-cmd="whois" aria-selected="false">WHOIS</button>
    </div>
    <form class="cari" id="form" autocomplete="off">
      <div class="isian"><input id="target" name="target" maxlength="253" placeholder="IP atau hostname, contoh: 1.1.1.1 atau google.com" required spellcheck="false" autocapitalize="off"></div>
      <button class="tombol" id="kirim" type="submit">Jalankan</button>
    </form>
    <div class="saran">Coba:
      <button type="button" data-t="1.1.1.1">1.1.1.1</button>
      <button type="button" data-t="8.8.8.8">8.8.8.8</button>
      <button type="button" data-t="google.com">google.com</button>
      <?php if (filter_var($ipPengunjung, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)): ?>
      <button type="button" data-t="<?= htmlspecialchars($ipPengunjung) ?>">IP saya</button>
      <?php endif; ?>
    </div>
    <div class="ket" id="ket">MTR mengirim 10 paket ke setiap hop dan memetakan jalurnya per ASN. Butuh sekitar 10–20 detik.</div>

    <section id="hasil" aria-live="polite"></section>
  </main>

  <section class="info">
    <div class="kartu"><h4>Jalur per ASN</h4><p>Hasil MTR dan traceroute dikelompokkan per jaringan (Autonomous System), jadi terlihat jelas lewat operator mana saja paket berjalan.</p></div>
    <div class="kartu"><h4>Packet loss di tengah jalur</h4><p>Loss di hop tengah yang tidak berlanjut ke hop berikutnya biasanya karena router membatasi balasan ICMP, bukan gangguan nyata.</p></div>
    <?php if ($CFG['ip_server']): ?><div class="kartu"><h4>Tes ke server ini</h4><p>Untuk mengukur dari sisi Anda ke <?= h($nama) ?>, gunakan IP <code><?= h($CFG['ip_server']) ?></code><?= $hostLg ? ' (' . h($hostLg) . ')' : '' ?>.</p></div><?php endif; ?>
  </section>

  <footer>
    <p>Copyright © <?= date('Y') ?> <?= h($nama) ?></p>
    <?php if ($CFG['footer']): ?><p><?= $CFG['footer'] /* HTML dari config, tidak di-escape */ ?></p><?php endif; ?>
  </footer>
</div>

<script>
(() => {
  const $ = s => document.querySelector(s);
  const hasil = $('#hasil'), form = $('#form'), input = $('#target'), kirim = $('#kirim'), ket = $('#ket');
  const KET = {
    mtr: 'MTR mengirim 10 paket ke setiap hop dan memetakan jalurnya per ASN. Butuh sekitar 10–20 detik.',
    traceroute: 'Traceroute menelusuri hop demi hop sampai tujuan, lengkap dengan ASN. Bisa sampai 60 detik kalau banyak hop tidak menjawab.',
    ping: 'Ping mengirim 10 paket untuk mengukur latensi dan packet loss.',
    whois: 'WHOIS menerima IP, nama domain, atau nomor AS (contoh: AS<?= $asn ?>).'
  };
  let cmd = 'mtr', sibuk = false, dataTerakhir = null;
  const BASE = <?= json_encode($base, $JSON) ?>, SERVERS = <?= json_encode($servers, $JSON) ?>;
  let srv = SERVERS[0];
  function pilihServer(id) {
    srv = SERVERS.find(x => x.id === id) || SERVERS[0];
    document.querySelectorAll('.server button').forEach(b => b.setAttribute('aria-checked', b.dataset.id === srv.id));
    $('#lenAsn').textContent = srv.asn ? 'AS' + srv.asn : '';
    $('#lenNama').textContent = srv.jaringan || srv.nama;
    const lok = $('#lenLok'); lok.hidden = !srv.lokasi; lok.querySelector('b').textContent = srv.lokasi;
  }
  document.querySelectorAll('.server button').forEach(b => b.addEventListener('click', () => { pilihServer(b.dataset.id); if (!sibuk && input.value.trim()) form.requestSubmit(); }));
  const alamatHasil = (c, t) => `${BASE}/${c}/${encodeURIComponent(t)}` + (srv !== SERVERS[0] ? `?s=${encodeURIComponent(srv.id)}` : '');

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const bendera = cc => /^[A-Z]{2}$/.test(cc || '') ? String.fromCodePoint(...[...cc].map(c => 127397 + c.charCodeAt(0))) : '';
  const warna = asn => { if (!asn) return '#64748b'; const h = (asn * 137.508) % 360; return `hsl(${h.toFixed(0)} 85% 62%)`; };
  const ms = v => v == null ? '–' : (v >= 100 ? v.toFixed(0) : v.toFixed(1));

  function pilihTab(c) {
    cmd = c;
    document.querySelectorAll('.tab button').forEach(b => b.setAttribute('aria-selected', b.dataset.cmd === c));
    ket.textContent = KET[c];
    input.placeholder = c === 'whois' ? 'IP, domain, atau AS, contoh: AS<?= $asn ?>' : 'IP atau hostname, contoh: 1.1.1.1 atau google.com';
  }
  document.querySelectorAll('.tab button').forEach(b => b.addEventListener('click', () => pilihTab(b.dataset.cmd)));
  document.querySelectorAll('.saran button').forEach(b => b.addEventListener('click', () => { input.value = b.dataset.t; form.requestSubmit(); }));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (sibuk) return;
    const target = input.value.trim();
    if (!target) return;
    sibuk = true; kirim.disabled = true;
    history.replaceState(null, '', alamatHasil(cmd, target));
    hasil.style.display = 'block';
    const t0 = Date.now();
    hasil.innerHTML = `<div class="muat"><div class="putar"></div><div>Menjalankan <b>${esc(cmd.toUpperCase())}</b> ke <code>${esc(target)}</code>… <span id="detik">0</span> dtk</div></div>`;
    const jam = setInterval(() => { const d = $('#detik'); if (d) d.textContent = Math.floor((Date.now() - t0) / 1000); }, 500);
    try {
      const fd = new FormData(); fd.append('cmd', cmd); fd.append('target', target);
      const r = await fetch(srv.api, { method: 'POST', body: fd });
      const d = await r.json().catch(() => ({ error: srv === SERVERS[0] ? 'Respons server tidak valid.' : 'Server ' + srv.nama + ' tidak memberi respons yang valid.' }));
      if (d.error) throw new Error(d.error);
      dataTerakhir = d; tampil(d);
    } catch (err) {
      const pesan = err instanceof TypeError ? `Gagal menghubungi server ${srv.nama}.` : (err.message || 'Gagal menghubungi server.');
      hasil.innerHTML = `<div class="galat">⚠️ ${esc(pesan)}</div>`;
    } finally { clearInterval(jam); sibuk = false; kirim.disabled = false; }
  });

  function kepala(d) {
    const tujuan = d.alamat && d.alamat !== d.target ? `${esc(d.target)} <span class="redup">(${esc(d.alamat)})</span>` : esc(d.target);
    return `<div class="judul-hasil"><h2>${esc(d.cmd.toUpperCase())} ke <code>${tujuan}</code> <span class="redup" style="font-size:13px;font-weight:400">· ${d.durasi} dtk</span></h2>
      <div class="aksi"><button data-a="salin">Salin teks</button><button data-a="tautan">Salin tautan</button></div></div>`;
  }
  function mentah(d, buka) {
    let t = esc(d.raw || '');
    if (d.cmd === 'whois') t = t.replace(/^([A-Za-z][\w -]{1,30}:)/gm, '<span class="k">$1</span>');
    return `<details ${buka ? 'open' : ''}><summary>Keluaran mentah</summary><pre class="mentah">${t}</pre></details>`;
  }

  function diagram(d) {
    const j = d.jalur || [];
    if (!j.length) return '';
    let h = `<div class="jalur">`;
    h += `<div class="simpul ujung"><div class="as">Sumber</div><div class="nama">${esc(d.sumber.host)}</div><div class="meta"><span>AS${d.sumber.asn} · ${esc(d.sumber.name)}</span></div></div>`;
    let sebelum = '#64748b';
    j.forEach((s, i) => {
      const w = warna(s.asn);
      const lat = s.rtt_max != null ? `${ms(s.rtt_min)}–${ms(s.rtt_max)} ms` : 'tidak menjawab';
      const jumlah = s.hops.length;
      h += `<div class="panah" style="--dari:${sebelum};--ke:${w}">${s.rtt_min != null ? `<span>${ms(s.rtt_min)} ms</span>` : ''}</div>`;
      h += `<div class="simpul" data-seg="${i}" style="--warna:${w}">
        <div class="as">${s.asn ? 'AS' + s.asn : 'Tanpa ASN'} ${bendera(s.cc)}</div>
        <div class="nama">${esc(s.name || 'Tidak diketahui')}</div>
        <div class="meta"><span>Hop ${s.hop_awal}${s.hop_akhir !== s.hop_awal ? '–' + s.hop_akhir : ''} · ${jumlah} hop</span><span>${lat}</span></div></div>`;
      sebelum = w;
    });
    const sampai = d.sampai;
    h += `<div class="panah" style="--dari:${sebelum};--ke:${sampai ? '#34d399' : '#f87171'}"></div>`;
    h += `<div class="simpul ujung" style="--warna:${sampai ? '#34d399' : '#f87171'}"><div class="as">Tujuan</div><div class="nama">${esc(d.alamat)}</div>
      <div class="meta"><span class="${sampai ? 'loss0' : 'loss2'}">${sampai ? '✔ terjangkau' : '✖ tidak menjawab'}</span></div></div>`;
    return h + `</div>`;
  }

  function tabelHop(d) {
    const segDari = {};
    (d.jalur || []).forEach((s, i) => s.hops.forEach(x => segDari[x] = i));
    const maks = Math.max(1, ...d.hops.map(h => h.worst ?? h.rtt ?? 0));
    const mtr = d.cmd === 'mtr';
    let h = `<table class="tabel"><thead><tr><th>#</th><th>Host</th><th>ASN</th>${mtr ? '<th>Loss</th>' : ''}<th>${mtr ? 'Rata-rata' : 'Latensi'}</th>${mtr ? '<th class="sembunyi">Terbaik / Terburuk</th>' : ''}<th class="sembunyi"></th></tr></thead><tbody>`;
    d.hops.forEach((x, i) => {
      const s = d.jalur[segDari[i]] || {};
      const w = warna(x.asn ?? (x.ip ? null : null) ?? s.asn);
      const host = x.ip ? `${esc(x.ptr || x.ip)}${x.ptr ? `<small>${esc(x.ip)}</small>` : ''}${x.privat ? '<small>jaringan privat</small>' : ''}` : '<span class="redup">tidak menjawab</span>';
      const asn = x.asn ? `<span class="tag" style="--warna:${warna(x.asn)}">AS${x.asn}</span>` : '<span class="redup">–</span>';
      const loss = x.loss == null ? '' : `<td class="${x.loss === 0 ? 'loss0' : x.loss < 20 ? 'loss1' : 'loss2'}">${x.loss.toFixed(0)}%</td>`;
      const lebar = x.rtt == null ? 0 : Math.max(3, (x.rtt / maks) * 100);
      h += `<tr data-seg="${segDari[i]}" style="--warna:${warna(s.asn)}"><td>${x.n}</td><td class="host">${host}</td><td>${asn}</td>${mtr ? loss : ''}
        <td>${x.rtt == null ? '–' : ms(x.rtt) + ' ms'}</td>${mtr ? `<td class="sembunyi">${ms(x.best)} / ${ms(x.worst)}</td>` : ''}
        <td class="sembunyi" style="width:22%"><div class="bar"><i style="width:${lebar}%;background-position:${-lebar * 3}px 0"></i></div></td></tr>`;
    });
    return h + `</tbody></table>`;
  }

  function grafikPing(seri) {
    const n = seri.length; if (!n) return '';
    const ada = seri.filter(v => v != null); const maks = Math.max(1, ...ada) * 1.15;
    const W = 600, H = 90, lx = i => (n === 1 ? W / 2 : (i / (n - 1)) * (W - 20) + 10), ly = v => H - 8 - (v / maks) * (H - 20);
    let garis = '', titik = '';
    seri.forEach((v, i) => {
      if (v == null) { titik += `<circle cx="${lx(i)}" cy="${H - 8}" r="4" fill="#f87171"/>`; return; }
      garis += (garis ? 'L' : 'M') + lx(i).toFixed(1) + ' ' + ly(v).toFixed(1);
      titik += `<circle cx="${lx(i)}" cy="${ly(v)}" r="3.5" fill="#38bdf8"><title>#${i + 1}: ${v} ms</title></circle>`;
    });
    return `<svg class="grafik" viewBox="0 0 ${W} ${H}" preserveAspectRatio="none"><defs><linearGradient id="g" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#38bdf8" stop-opacity=".35"/><stop offset="1" stop-color="#38bdf8" stop-opacity="0"/></linearGradient></defs>
      ${garis ? `<path d="${garis}L${lx(n - 1)} ${H}L${lx(0)} ${H}Z" fill="url(#g)"/><path d="${garis}" fill="none" stroke="#38bdf8" stroke-width="2"/>` : ''}${titik}</svg>`;
  }

  function tampil(d) {
    let h = kepala(d);
    if (d.cmd === 'ping') {
      const p = d.ping || {};
      const lossKls = p.loss === 0 ? 'loss0' : p.loss < 20 ? 'loss1' : 'loss2';
      h += `<div class="statistik">
        <div class="stat"><small>Terkirim / diterima</small><b>${p.kirim ?? '–'}</b><i>/ ${p.terima ?? '–'}</i></div>
        <div class="stat"><small>Packet loss</small><b class="${lossKls}">${p.loss ?? '–'}</b><i>%</i></div>
        <div class="stat"><small>Minimum</small><b>${ms(p.min)}</b><i>ms</i></div>
        <div class="stat"><small>Rata-rata</small><b>${ms(p.avg)}</b><i>ms</i></div>
        <div class="stat"><small>Maksimum</small><b>${ms(p.max)}</b><i>ms</i></div>
        <div class="stat"><small>Jitter</small><b>${ms(p.mdev)}</b><i>ms</i></div></div>`;
      h += `<div class="blok"><h3>Latensi per paket</h3>${grafikPing(p.seri || [])}</div>` + mentah(d, false);
    } else if (d.cmd === 'whois') {
      h += mentah(d, true);
    } else {
      const jumlahAs = new Set((d.jalur || []).map(s => s.asn)).size;
      h += `<div class="blok"><h3>Jalur per ASN · ${jumlahAs} jaringan · ${d.hops.length} hop</h3>${diagram(d)}</div>`;
      h += `<div class="blok"><h3>Detail hop</h3>${tabelHop(d)}</div>` + mentah(d, false);
    }
    hasil.innerHTML = h;
    hasil.querySelectorAll('.aksi button').forEach(b => b.addEventListener('click', () => {
      const teks = b.dataset.a === 'salin' ? (dataTerakhir.raw || '') : location.href;
      navigator.clipboard?.writeText(teks).then(() => { const a = b.textContent; b.textContent = 'Tersalin ✓'; setTimeout(() => b.textContent = a, 1500); });
    }));
    // sorot hop saat simpul AS disentuh
    hasil.querySelectorAll('.simpul[data-seg]').forEach(n => {
      const seg = n.dataset.seg, baris = hasil.querySelectorAll(`tr[data-seg="${seg}"]`);
      n.addEventListener('mouseenter', () => baris.forEach(r => r.classList.add('sorot')));
      n.addEventListener('mouseleave', () => baris.forEach(r => r.classList.remove('sorot')));
    });
    hasil.querySelectorAll('tr[data-seg]').forEach(r => {
      const n = hasil.querySelector(`.simpul[data-seg="${r.dataset.seg}"]`);
      if (!n) return;
      r.addEventListener('mouseenter', () => n.classList.add('sorot'));
      r.addEventListener('mouseleave', () => n.classList.remove('sorot'));
    });
  }

  // jalankan otomatis dari tautan ?cmd=...&target=...
  // alamat rapi: /mtr/google.com ; tautan lama ?cmd=..&target=.. tetap didukung
  const CMD = ['mtr', 'traceroute', 'ping', 'whois'];
  const jalurIni = location.pathname.startsWith(BASE + '/') ? location.pathname.slice(BASE.length) : location.pathname;
  const m = jalurIni.match(/^\/(mtr|traceroute|ping|whois)(?:\/([^\/]+))?\/?$/);
  const q = new URLSearchParams(location.search);
  if (q.get('s')) pilihServer(q.get('s'));
  const c = m ? m[1] : q.get('cmd'), t = m ? (m[2] ? decodeURIComponent(m[2]) : '') : (q.get('target') || '');
  if (CMD.includes(c)) pilihTab(c);
  if (t) { input.value = t; form.requestSubmit(); }
  else if (q.toString() || (jalurIni !== '/' && !m)) history.replaceState(null, '', BASE + '/');
})();
</script>
</body>
</html>

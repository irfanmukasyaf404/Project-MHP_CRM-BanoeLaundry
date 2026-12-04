<?php
// Prototipe CRM Banoe Laundry Express Jogja (Tahap 1 P11 + Tahap 2 P12).
// Sesuai Worksheet Pertemuan 12 & PRD Mata Kuliah CRM.
defined('SLA_JAM') || define('SLA_JAM', 8);
defined('TARGET_MENIT') || define('TARGET_MENIT', 15);
defined('PASIF_HARI') || define('PASIF_HARI', 30);

$db = new PDO('sqlite:' . __DIR__ . '/crm.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Inisialisasi struktur database
$db->exec("CREATE TABLE IF NOT EXISTS pelanggan(
  customer_id TEXT PRIMARY KEY,
  nama_panggilan TEXT,
  no_wa TEXT,
  segmen TEXT,
  sumber_kanal TEXT,
  setuju_data TEXT,
  tgl_daftar TEXT
);
CREATE TABLE IF NOT EXISTS keluhan(
  ticket_id TEXT PRIMARY KEY,
  customer_id TEXT,
  kanal TEXT,
  kategori TEXT,
  isi TEXT,
  pic TEXT,
  status TEXT,
  waktu_masuk TEXT,
  waktu_selesai TEXT,
  kompensasi TEXT DEFAULT '-'
);
CREATE TABLE IF NOT EXISTS pesanan(
  order_id TEXT PRIMARY KEY,
  customer_id TEXT,
  layanan TEXT,
  berat REAL,
  tgl_masuk TEXT,
  status TEXT,
  tgl_selesai TEXT,
  kompensasi TEXT DEFAULT '-'
);
CREATE TABLE IF NOT EXISTS respons(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kanal TEXT,
  customer_id TEXT,
  jam_masuk TEXT,
  jam_dibalas TEXT
);
CREATE TABLE IF NOT EXISTS kampanye(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id TEXT,
  tgl_kontak TEXT,
  kanal TEXT,
  status TEXT,
  kembali_transaksi TEXT,
  catatan TEXT
);
CREATE TABLE IF NOT EXISTS pengingat_sla(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id TEXT,
  waktu_cek TEXT,
  status_sla TEXT,
  penerima TEXT,
  email_tujuan TEXT,
  catatan TEXT
);
CREATE TABLE IF NOT EXISTS kompensasi(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ref_type TEXT,
  ref_id TEXT,
  customer_id TEXT,
  jenis_kompensasi TEXT,
  kode_voucher TEXT,
  status_klaim TEXT,
  waktu_diberikan TEXT,
  catatan TEXT
);");

// Migrasi kolom jika database sudah ada sebelumnya
try {
  $colsK = array_column($db->query("PRAGMA table_info(keluhan)")->fetchAll(PDO::FETCH_ASSOC), 'name');
  if (!in_array('kompensasi', $colsK)) $db->exec("ALTER TABLE keluhan ADD COLUMN kompensasi TEXT DEFAULT '-'");
} catch (Exception $e) {}
try {
  $colsP = array_column($db->query("PRAGMA table_info(pesanan)")->fetchAll(PDO::FETCH_ASSOC), 'name');
  if (!in_array('kompensasi', $colsP)) $db->exec("ALTER TABLE pesanan ADD COLUMN kompensasi TEXT DEFAULT '-'");
} catch (Exception $e) {}

if (!function_exists('e')) {
  function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('now')) {
  function now() { return date('Y-m-d H:i:s'); }
}
if (!function_exists('clean_wa')) {
  function clean_wa($w) {
    $num = preg_replace('/[^0-9]/', '', (string)$w);
    if (strpos($num, '0') === 0) {
      $num = '62' . substr($num, 1);
    } elseif (strpos($num, '8') === 0) {
      $num = '62' . $num;
    }
    return $num;
  }
}
if (!function_exists('is_wa_valid')) {
  function is_wa_valid($w) {
    $num = clean_wa($w);
    return strlen($num) >= 10 && strlen($num) <= 16 && strpos($num, '62') === 0;
  }
}
if (!function_exists('wa_link')) {
  function wa_link($phone, $message = '') {
    $num = clean_wa($phone);
    if (empty($num)) return '#';
    $url = "https://wa.me/{$num}";
    if ($message !== '') {
      $url .= "?text=" . rawurlencode($message);
    }
    return $url;
  }
}
if (!function_exists('nid')) {
  function nid($t, $pre, $n) {
    global $db;
    $count = (int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    $next = $count + 1;
    $col = ($t == 'pelanggan') ? 'customer_id' : (($t == 'keluhan') ? 'ticket_id' : 'order_id');
    while (true) {
      $cand = $pre . str_pad($next, $n, '0', STR_PAD_LEFT);
      $exist = $db->query("SELECT 1 FROM $t WHERE $col = '$cand'")->fetchColumn();
      if (!$exist) return $cand;
      $next++;
    }
  }
}
if (!function_exists('mask')) {
  function mask($w) { return strlen($w) > 9 ? substr($w, 0, 5) . '****' . substr($w, -4) : $w; }
}
if (!function_exists('q')) {
  function q($sql, $p = []) {
    global $db;
    $s = $db->prepare($sql);
    $s->execute($p);
    return $s->fetchAll(PDO::FETCH_ASSOC);
  }
}
if (!function_exists('opt')) {
  function opt($a, $sel = '') {
    $o = '';
    foreach ($a as $v) {
      $o .= '<option' . ($v == $sel ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $o;
  }
}
if (!function_exists('pic_email')) {
  function pic_email($pic) {
    $p = strtolower(trim($pic));
    return ($p ?: 'admin') . '@banoelaundry.com';
  }
}
if (!function_exists('cek_dan_kirim_pengingat_sla')) {
  function cek_dan_kirim_pengingat_sla() {
    $tickets = q("SELECT * FROM keluhan WHERE status IN ('OPEN', 'IN PROGRESS')");
    $sent = 0;
    foreach ($tickets as $t) {
      $age = time() - strtotime($t['waktu_masuk']);
      if ($age > (SLA_JAM * 3600)) {
        $recent = q("SELECT id FROM pengingat_sla WHERE ticket_id = ? AND waktu_cek >= ?", 
          [$t['ticket_id'], date('Y-m-d H:i:s', strtotime('-24 hours'))]);
        if (empty($recent)) {
          $email = pic_email($t['pic']);
          $jam = round($age / 3600, 1);
          $catatan = "SIMULASI / LOG PENGINGAT: Tiket {$t['ticket_id']} untuk pelanggan {$t['customer_id']} telah berjalan {$jam} jam (melewati batas SLA 8 jam). Segera hubungi pelanggan dan selesaikan keluhan. Email belum dikirim oleh aplikasi.";
          q("INSERT INTO pengingat_sla(ticket_id, waktu_cek, status_sla, penerima, email_tujuan, catatan) VALUES (?, ?, 'TERCATAT (SIMULASI)', ?, ?, ?)",
            [$t['ticket_id'], now(), $t['pic'], $email, $catatan]);
          $sent++;
        }
      }
    }
    return $sent;
  }
}

$KANAL = ['WhatsApp', 'Instagram', 'Outlet', 'Google Maps'];
$STK   = ['OPEN', 'IN PROGRESS', 'RESOLVED', 'CLOSED'];
$STP   = ['Diterima', 'Dicuci', 'Siap diambil', 'Diambil'];
$KAT   = ['Keterlambatan', 'Kualitas cucian', 'Status pesanan', 'Harga', 'Lainnya'];
$PIC   = ['Irfan', 'Embun', 'Shalahuddin'];
$KOMP_OPTIONS = [
  'Voucher Diskon 20% Cucian Berikutnya' => '🎁 Voucher Diskon 20% (Keterlambatan Ringan)',
  'Voucher Diskon 30% Cucian Berikutnya' => '🎁 Voucher Diskon 30% (Keterlambatan Sedang)',
  'Gratis Cuci 2 Kg Cucian Berikutnya' => '🧺 Gratis Cuci 2 Kg (Kompensasi Kiloan)',
  'Gratis Antar-Jemput (Free Delivery)' => '🚚 Gratis Antar-Jemput 1x',
  'Refund / Penurunan Tarif ke Reguler' => '💰 Refund Selisih / Penurunan Tarif',
  'Ganti Rugi Kerusakan Pakaian' => '🛡️ Ganti Rugi Kerusakan Pakaian'
];

// ---- Seeding Data Baseline (Sesuai Persis Gambar 12.3, 12.4, 12.5 Worksheet P12)
if (!$db->query("SELECT COUNT(*) FROM pelanggan")->fetchColumn()) {
  $nm = ['Raka', 'Nadia', 'Bima', 'Sekar', 'Fajar', 'Laras', 'Dimas', 'Ayu', 'Citra', 'Galih', 'Rani', 'Yoga', 'Tari', 'Wawan', 'Indah', 'Hafiz', 'Melati', 'Bagas', 'Putri', 'Satria'];
  foreach ($nm as $i => $n) {
    $id = sprintf('BL-%03d', $i + 1);
    // BL-005 dan BL-010 menolak promosi untuk uji privasi UU PDP (PRD TC-06)
    $setuju = ($i == 4 || $i == 9) ? 'Tidak' : 'Ya';
    q("INSERT INTO pelanggan VALUES(?,?,?,?,?,?,?)", [
      $id, $n, sprintf('62812%04d%04d', 1100 + $i, 2000 + $i * 7),
      $i % 3 == 1 ? 'Pekerja muda' : 'Mahasiswa',
      $KANAL[$i % 4], $setuju, date('Y-m-d', strtotime('-' . (40 + $i) . ' days'))
    ]);
    if ($i < 15) {
      q("INSERT INTO pesanan(order_id,customer_id,layanan,berat,tgl_masuk,status,tgl_selesai,kompensasi) VALUES(?,?,?,?,?,?,?,'-')", [
        sprintf('ORD-%04d', $i + 1), $id, $i % 2 ? 'Express' : 'Reguler', 2 + $i % 4,
        date('Y-m-d', strtotime('-' . ($i < 3 ? 35 + $i : 2 + $i * 2) . ' days')),
        'Diambil',
        date('Y-m-d', strtotime('-' . ($i < 3 ? 33 + $i : 1 + $i * 2) . ' days'))
      ]);
    }
  }
  q("INSERT INTO pesanan(order_id,customer_id,layanan,berat,tgl_masuk,status,tgl_selesai,kompensasi) VALUES('ORD-0016','BL-002','Reguler',3,?,'Dicuci',NULL,'-')", [date('Y-m-d', strtotime('-3 days'))]);
  q("INSERT INTO keluhan(ticket_id,customer_id,kanal,kategori,isi,pic,status,waktu_masuk,waktu_selesai,kompensasi) VALUES('BLT-0001','BL-004','WhatsApp','Keterlambatan','Cucian belum selesai','Irfan','CLOSED',?,?,'Voucher Diskon 25% Cucian Berikutnya')", [
    date('Y-m-d 09:00:00', strtotime('-5 days')), date('Y-m-d 13:00:00', strtotime('-5 days'))
  ]);
  q("INSERT INTO keluhan(ticket_id,customer_id,kanal,kategori,isi,pic,status,waktu_masuk,waktu_selesai,kompensasi) VALUES('BLT-0002','BL-007','Instagram','Status pesanan','Menanyakan status','Embun','IN PROGRESS',?,NULL,'-')", [
    date('Y-m-d H:i:s', strtotime('-10 hours'))
  ]);
  // 6 log respons terstandar menghasilkan: Avg = 26.2 menit, <=15m = 50% (3/6)
  foreach ([5, 12, 48, 9, 63, 20] as $m) {
    $t = strtotime('-' . rand(1, 5) . ' days');
    q("INSERT INTO respons(kanal,customer_id,jam_masuk,jam_dibalas) VALUES('WhatsApp',?,?,?)", [
      'BL-0' . rand(10, 20), date('Y-m-d H:i:s', $t), date('Y-m-d H:i:s', $t + $m * 60)
    ]);
  }
}

// Seed riwayat kompensasi (Service Recovery)
if (!$db->query("SELECT COUNT(*) FROM kompensasi")->fetchColumn()) {
  q("INSERT INTO kompensasi(ref_type,ref_id,customer_id,jenis_kompensasi,kode_voucher,status_klaim,waktu_diberikan,catatan) VALUES(?,?,?,?,?,?,?,?)", [
    'Keluhan', 'BLT-0001', 'BL-004', 'Voucher Diskon 25% Cucian Berikutnya', 'KOMP-BLT0001', 'Diberikan (Aktif)', date('Y-m-d 13:05:00', strtotime('-5 days')), 'Kompensasi atas keluhan keterlambatan pengerjaan cucian kiloan.'
  ]);
}

// Seed riwayat kampanye reaktivasi pasif (Target SO1 >= 25%)
if (!$db->query("SELECT COUNT(*) FROM kampanye")->fetchColumn()) {
  q("INSERT INTO kampanye(customer_id,tgl_kontak,kanal,status,kembali_transaksi,catatan) VALUES(?,?,?,?,?,?)", [
    'BL-001', date('Y-m-d', strtotime('-5 days')), 'WhatsApp', 'Dibalas - Tertarik', 'Ya', 'Pelanggan minta antar jemput cucian kiloan 5kg'
  ]);
  q("INSERT INTO kampanye(customer_id,tgl_kontak,kanal,status,kembali_transaksi,catatan) VALUES(?,?,?,?,?,?)", [
    'BL-002', date('Y-m-d', strtotime('-4 days')), 'WhatsApp', 'Terkirim', 'Belum', 'Voucher diskon 20% reaktivasi terkirim via WA'
  ]);
  q("INSERT INTO kampanye(customer_id,tgl_kontak,kanal,status,kembali_transaksi,catatan) VALUES(?,?,?,?,?,?)", [
    'BL-003', date('Y-m-d', strtotime('-3 days')), 'WhatsApp', 'Dibalas - Menolak', 'Belum', 'Pelanggan sedang dinas di luar kota'
  ]);
  q("INSERT INTO kampanye(customer_id,tgl_kontak,kanal,status,kembali_transaksi,catatan) VALUES(?,?,?,?,?,?)", [
    'BL-004', date('Y-m-d', strtotime('-2 days')), 'WhatsApp', 'Terkirim', 'Belum', 'Pesan terkirim, menunggu balasan'
  ]);
}

// Seed riwayat pengingat SLA (Target WT2: 100%)
if (!$db->query("SELECT COUNT(*) FROM pengingat_sla")->fetchColumn()) {
  q("INSERT INTO pengingat_sla(ticket_id,waktu_cek,status_sla,penerima,email_tujuan,catatan) VALUES(?,?,?,?,?,?)", [
    'BLT-0002', date('Y-m-d H:i:s', strtotime('-1 hour')), 'LEWAT SLA', 'Embun', 'embun@banoelaundry.com',
    'Pengingat Otomatis: Tiket BLT-0002 berumur > 8 jam. Segera hubungi pelanggan.'
  ]);
}

// ---- Aksi Form (POST)
$p = $_GET['p'] ?? 'kpi';
$a = $_POST['a'] ?? '';
$msg = $_GET['msg'] ?? '';

if ($a == 'add_pel') {
  $rawWa = clean_wa($_POST['wa']);
  $nama = trim($_POST['nama']);
  $newId = nid('pelanggan', 'BL-', 3);
  q("INSERT INTO pelanggan VALUES(?,?,?,?,?,?,?)", [
    $newId, $nama, $rawWa, $_POST['segmen'],
    $_POST['kanal'], isset($_POST['setuju']) ? 'Ya' : 'Tidak', date('Y-m-d')
  ]);
  $openWa = !empty($_POST['open_wa']) ? '&open_wa=1' : '';
  header("Location: ?p=pelanggan&msg=pel_added&cid=" . urlencode($newId) . $openWa);
  exit;
}

if ($a == 'add_kel') {
  $tid = nid('keluhan', 'BLT-', 4);
  q("INSERT INTO keluhan(ticket_id,customer_id,kanal,kategori,isi,pic,status,waktu_masuk,waktu_selesai,kompensasi) VALUES(?,?,?,?,?,?,'OPEN',?,NULL,'-')", [
    $tid, $_POST['cid'], $_POST['kanal'], $_POST['kat'], $_POST['isi'], $_POST['pic'], now()
  ]);
  header("Location: ?p=keluhan&msg=kel_added");
  exit;
}

if ($a == 'set_kel') {
  $st = $_POST['status'];
  $tid = $_POST['id'];
  $pic = $_POST['pic'];
  $komp = trim($_POST['kompensasi'] ?? '-');
  if ($komp === '') $komp = '-';

  q("UPDATE keluhan SET status=?, pic=?, kompensasi=?, waktu_selesai=CASE WHEN ? IN('RESOLVED','CLOSED') AND waktu_selesai IS NULL THEN ? ELSE waktu_selesai END WHERE ticket_id=?", [
    $st, $pic, $komp, $st, now(), $tid
  ]);

  $kompParam = '';
  if ($komp !== '-' && strpos($komp, 'Tidak ada') === false) {
    $tRow = q("SELECT customer_id FROM keluhan WHERE ticket_id = ?", [$tid]);
    $cid = $tRow[0]['customer_id'] ?? '';
    $kVoucher = 'KOMP-' . preg_replace('/[^A-Za-z0-9]/', '', $tid);
    $existKomp = q("SELECT id FROM kompensasi WHERE ref_type = 'Keluhan' AND ref_id = ?", [$tid]);
    if (empty($existKomp)) {
      q("INSERT INTO kompensasi(ref_type,ref_id,customer_id,jenis_kompensasi,kode_voucher,status_klaim,waktu_diberikan,catatan) VALUES(?,?,?,?,?,'Diberikan (Aktif)',?,?)", [
        'Keluhan', $tid, $cid, $komp, $kVoucher, now(), "Kompensasi penanganan tiket keluhan {$tid} ({$st}) oleh PIC {$pic}"
      ]);
    } else {
      q("UPDATE kompensasi SET jenis_kompensasi=?, catatan=? WHERE id=?", [
        $komp, "Kompensasi diperbarui untuk tiket {$tid} oleh PIC {$pic}", $existKomp[0]['id']
      ]);
    }
    $kompParam = '&komp_tid=' . urlencode($tid);
  }

  header("Location: ?p=keluhan&msg=kel_updated" . $kompParam);
  exit;
}

if ($a == 'add_pes') {
  q("INSERT INTO pesanan(order_id,customer_id,layanan,berat,tgl_masuk,status,tgl_selesai,kompensasi) VALUES(?,?,?,?,?,'Diterima',NULL,'-')", [
    nid('pesanan', 'ORD-', 4), $_POST['cid'], $_POST['layanan'], $_POST['berat'], date('Y-m-d')
  ]);
  header("Location: ?p=pesanan&msg=pes_added");
  exit;
}

if ($a == 'set_pes') {
  $st = $_POST['status'];
  q("UPDATE pesanan SET status=?, tgl_selesai=CASE WHEN ? IN('Siap diambil','Diambil') AND tgl_selesai IS NULL THEN ? ELSE tgl_selesai END WHERE order_id=?", [
    $st, $st, date('Y-m-d'), $_POST['id']
  ]);
  header("Location: ?p=pesanan&msg=pes_updated");
  exit;
}

if ($a == 'beri_kompensasi_pesanan') {
  $oid = $_POST['order_id'];
  $cid = $_POST['customer_id'];
  $komp = trim($_POST['jenis_kompensasi']);
  $catatan = trim($_POST['catatan'] ?? '');
  $kVoucher = 'KOMP-' . preg_replace('/[^A-Za-z0-9]/', '', $oid);

  q("UPDATE pesanan SET kompensasi=? WHERE order_id=?", [$komp, $oid]);

  $existKomp = q("SELECT id FROM kompensasi WHERE ref_type = 'Pesanan' AND ref_id = ?", [$oid]);
  if (empty($existKomp)) {
    q("INSERT INTO kompensasi(ref_type,ref_id,customer_id,jenis_kompensasi,kode_voucher,status_klaim,waktu_diberikan,catatan) VALUES(?,?,?,?,?,'Diberikan (Aktif)',?,?)", [
      'Pesanan', $oid, $cid, $komp, $kVoucher, now(), $catatan ?: "Kompensasi atas keterlambatan pengerjaan pesanan laundry {$oid}"
    ]);
  } else {
    q("UPDATE kompensasi SET jenis_kompensasi=?, catatan=? WHERE id=?", [
      $komp, $catatan ?: "Kompensasi diperbarui untuk pesanan {$oid}", $existKomp[0]['id']
    ]);
  }
  header("Location: ?p=pesanan&msg=pes_komp_added&oid=" . urlencode($oid));
  exit;
}

if ($a == 'add_log') {
  $jamMasukInput = trim($_POST['jam_masuk'] ?? '');
  $jamMasuk = $jamMasukInput !== '' ? date('Y-m-d H:i:s', strtotime($jamMasukInput)) : now();
  q("INSERT INTO respons(kanal,customer_id,jam_masuk) VALUES(?,?,?)", [
    $_POST['kanal'], $_POST['cid'], $jamMasuk
  ]);
  header("Location: ?p=respons&msg=log_added");
  exit;
}

if ($a == 'reply_log') {
  $jamBalasInput = trim($_POST['jam_dibalas'] ?? '');
  $jamDibalas = $jamBalasInput !== '' ? date('Y-m-d H:i:s', strtotime($jamBalasInput)) : now();
  q("UPDATE respons SET jam_dibalas=? WHERE id=? AND jam_dibalas IS NULL AND jam_masuk <= ?", [
    $jamDibalas, $_POST['id'], $jamDibalas
  ]);
  header("Location: ?p=respons&msg=log_replied");
  exit;
}

if ($a == 'add_kampanye') {
  q("INSERT INTO kampanye(customer_id, tgl_kontak, kanal, status, kembali_transaksi, catatan) VALUES (?, ?, ?, ?, ?, ?)", [
    $_POST['cid'], $_POST['tgl_kontak'] ?: date('Y-m-d'), $_POST['kanal'], $_POST['status'], $_POST['kembali_transaksi'], $_POST['catatan']
  ]);
  header("Location: ?p=kampanye&msg=kam_added");
  exit;
}

if ($a == 'set_kampanye') {
  q("UPDATE kampanye SET kembali_transaksi=?, status=?, catatan=? WHERE id=?", [
    $_POST['kembali_transaksi'], $_POST['status'], $_POST['catatan'], $_POST['id']
  ]);
  header("Location: ?p=kampanye&msg=kam_updated");
  exit;
}

if ($a == 'cek_sla') {
  $sent = cek_dan_kirim_pengingat_sla();
  header("Location: ?p=keluhan&msg=" . ($sent > 0 ? "sla_sent_$sent" : "sla_nosent"));
  exit;
}

if ($a == 'reset_baseline') {
  $db->exec("DROP TABLE IF EXISTS pelanggan;
  DROP TABLE IF EXISTS keluhan;
  DROP TABLE IF EXISTS pesanan;
  DROP TABLE IF EXISTS respons;
  DROP TABLE IF EXISTS kampanye;
  DROP TABLE IF EXISTS pengingat_sla;
  DROP TABLE IF EXISTS kompensasi;");
  header("Location: ?p=kpi&msg=db_reset");
  exit;
}

$cust = array_column(q("SELECT customer_id FROM pelanggan ORDER BY 1"), 'customer_id');
$all_pelanggan = q("SELECT customer_id, nama_panggilan, no_wa FROM pelanggan");
$pelanggan_map = [];
foreach ($all_pelanggan as $plg) {
  $pelanggan_map[$plg['customer_id']] = $plg;
}
$total_kompensasi = (int)$db->query("SELECT COUNT(*) FROM kompensasi")->fetchColumn();
$komp_keluhan = (int)$db->query("SELECT COUNT(*) FROM kompensasi WHERE ref_type = 'Keluhan'")->fetchColumn();
$komp_pesanan = (int)$db->query("SELECT COUNT(*) FROM kompensasi WHERE ref_type = 'Pesanan'")->fetchColumn();

// ---- Perhitungan KPI Layanan (Tahap 2 PRD 5.2.A & Worksheet Gambar 12.3)
$res_valid = q("SELECT * FROM respons WHERE jam_dibalas IS NOT NULL");
$total_res_valid = count($res_valid);
$durasi_arr = [];
$res_le15 = 0;
foreach ($res_valid as $r) {
  $dur = round((strtotime($r['jam_dibalas']) - strtotime($r['jam_masuk'])) / 60, 1);
  $durasi_arr[] = $dur;
  if ($dur <= TARGET_MENIT) $res_le15++;
}
$avg_respons = $total_res_valid > 0 ? round(array_sum($durasi_arr) / $total_res_valid, 1) : 0;
$pct_respons_le15 = $total_res_valid > 0 ? round(($res_le15 / $total_res_valid) * 100, 1) : 0;

$kel_selesai = q("SELECT * FROM keluhan WHERE status IN ('RESOLVED','CLOSED') AND waktu_selesai IS NOT NULL");
$total_kel_selesai = count($kel_selesai);
$kel_tepat_sla = 0;
foreach ($kel_selesai as $k) {
  $jam = (strtotime($k['waktu_selesai']) - strtotime($k['waktu_masuk'])) / 3600;
  if ($jam <= SLA_JAM) $kel_tepat_sla++;
}
$pct_kel_sla = $total_kel_selesai > 0 ? round(($kel_tepat_sla / $total_kel_selesai) * 100, 1) : 0;

$pes_selesai = q("SELECT * FROM pesanan WHERE status IN ('Siap diambil','Diambil') AND tgl_selesai IS NOT NULL");
$total_pes_selesai = count($pes_selesai);
$pes_tepat_waktu = 0;
foreach ($pes_selesai as $po) {
  $est = date('Y-m-d', strtotime($po['tgl_masuk'] . ' +' . ($po['layanan'] == 'Express' ? 1 : 2) . ' days'));
  if ($po['tgl_selesai'] <= $est) $pes_tepat_waktu++;
}
$pct_pesanan_tepat = $total_pes_selesai > 0 ? round(($pes_tepat_waktu / $total_pes_selesai) * 100, 1) : 0;

$kam_valid = q("SELECT * FROM kampanye WHERE status != 'Nomor Tidak Aktif'");
$total_kam_dihubungi = count($kam_valid);
$total_kam_kembali = count(q("SELECT * FROM kampanye WHERE kembali_transaksi = 'Ya'"));
$pct_reaktivasi = $total_kam_dihubungi > 0 ? round(($total_kam_kembali / $total_kam_dihubungi) * 100, 1) : 0;

$all_kel = q("SELECT * FROM keluhan");
$total_tiket_lewat_sla = 0;
$total_tiket_lewat_teringat = 0;
$active_lewat_sla_list = [];
foreach ($all_kel as $k_item) {
  $batas = strtotime($k_item['waktu_masuk']) + SLA_JAM * 3600;
  $end = $k_item['waktu_selesai'] ? strtotime($k_item['waktu_selesai']) : time();
  if ($end > $batas) {
    $total_tiket_lewat_sla++;
    $has_rem = q("SELECT COUNT(*) as c FROM pengingat_sla WHERE ticket_id = ?", [$k_item['ticket_id']])[0]['c'] ?? 0;
    if ($has_rem > 0) $total_tiket_lewat_teringat++;
    if (in_array($k_item['status'], ['OPEN', 'IN PROGRESS'])) {
      $active_lewat_sla_list[] = $k_item;
    }
  }
}
$pct_pengingat_sla = $total_tiket_lewat_sla > 0 ? round(($total_tiket_lewat_teringat / $total_tiket_lewat_sla) * 100, 1) : 100;
$total_pelanggan = (int)$db->query("SELECT COUNT(*) FROM pelanggan")->fetchColumn();

// Filter pelanggan pasif layak reaktivasi (>30 hari & setuju promosi)
$all_eligible = q("SELECT p.*, (SELECT MAX(tgl_masuk) FROM pesanan o WHERE o.customer_id = p.customer_id) AS last FROM pelanggan p WHERE p.setuju_data = 'Ya'");
$pasif_eligible = [];
foreach ($all_eligible as $pel) {
  if ($pel['last']) {
    $diff_days = floor((time() - strtotime($pel['last'])) / 86400);
    if ($diff_days > PASIF_HARI) {
      $pasif_eligible[] = $pel;
    }
  }
}
$count_eligible = count($pasif_eligible);

// Daftar Tab Aplikasi
$TABS = [
  'kpi'       => ['title' => 'Dashboard KPI', 'strat' => 'WO1', 'icon' => '📊'],
  'pelanggan' => ['title' => 'Data Pelanggan', 'strat' => 'WO2', 'icon' => '👤'],
  'kampanye'  => ['title' => 'Reaktivasi Pasif', 'strat' => 'SO1', 'icon' => '📣'],
  'keluhan'   => ['title' => 'Ticketing & SLA', 'strat' => 'WT2', 'icon' => '🎫'],
  'respons'   => ['title' => 'Template & Respons', 'strat' => 'WO1', 'icon' => '⚡'],
  'pesanan'   => ['title' => 'Status Pesanan', 'strat' => 'WT1', 'icon' => '📦']
];
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Banoe Laundry CRM Express Jogja - Tahap 1 & 2</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background-color: #f8fafc;
      color: #1e293b;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
    }
    .header {
      background: linear-gradient(135deg, #1e1b4b 0%, #312e81 45%, #4338ca 100%);
      color: #fff;
      padding: 0 24px;
      box-shadow: 0 4px 20px rgba(30, 27, 75, 0.15);
      position: sticky;
      top: 0;
      z-index: 100;
    }
    .header-inner {
      max-width: 1260px;
      margin: 0 auto;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 12px 0;
      flex-wrap: wrap;
      gap: 12px;
    }
    .brand {
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: #fff;
    }
    .brand-icon {
      width: 40px;
      height: 40px;
      background: rgba(255, 255, 255, 0.16);
      backdrop-filter: blur(8px);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      border: 1px solid rgba(255, 255, 255, 0.25);
      box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .brand-name {
      font-size: 16px;
      font-weight: 700;
      letter-spacing: -0.01em;
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .brand-tag {
      font-size: 10.5px;
      background: rgba(99, 102, 241, 0.35);
      border: 1px solid rgba(165, 180, 252, 0.3);
      padding: 2px 8px;
      border-radius: 20px;
      font-weight: 600;
      color: #e0e7ff;
    }
    .nav-tabs {
      display: flex;
      gap: 4px;
      background: rgba(15, 23, 42, 0.4);
      padding: 4px;
      border-radius: 14px;
      border: 1px solid rgba(255, 255, 255, 0.08);
      overflow-x: auto;
    }
    .nav-link {
      color: #cbd5e1;
      text-decoration: none;
      padding: 7px 11px;
      border-radius: 10px;
      font-size: 13px;
      font-weight: 500;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.2s ease;
      white-space: nowrap;
    }
    .nav-link:hover {
      color: #fff;
      background: rgba(255, 255, 255, 0.08);
    }
    .nav-link.on {
      color: #1e1b4b;
      background: #ffffff;
      font-weight: 600;
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15);
    }
    .nav-link.on .strategy-tag {
      background: #e0e7ff;
      color: #4338ca;
    }
    .strategy-tag {
      font-size: 10px;
      padding: 2px 5px;
      border-radius: 6px;
      background: rgba(255, 255, 255, 0.14);
      color: #cbd5e1;
      font-weight: 600;
    }
    main {
      max-width: 1260px;
      margin: 24px auto;
      padding: 0 20px;
    }
    .page-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 22px;
      flex-wrap: wrap;
      gap: 14px;
    }
    .page-title {
      font-size: 22px;
      font-weight: 700;
      color: #0f172a;
      display: flex;
      align-items: center;
      gap: 10px;
      letter-spacing: -0.01em;
    }
    .page-badge {
      font-size: 12px;
      font-weight: 600;
      padding: 3px 10px;
      background: #e0e7ff;
      color: #4338ca;
      border-radius: 20px;
    }
    .page-desc {
      font-size: 13px;
      color: #64748b;
      margin-top: 3px;
    }
    .card {
      background: #ffffff;
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.04), 0 2px 6px -1px rgba(0, 0, 0, 0.02);
      margin-bottom: 24px;
      overflow: hidden;
      transition: box-shadow 0.2s ease;
    }
    .card-header {
      padding: 14px 20px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #fafbfd;
      flex-wrap: wrap;
      gap: 10px;
    }
    .card-title {
      font-size: 14.5px;
      font-weight: 600;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .form-card {
      background: #ffffff;
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      padding: 20px;
      margin-bottom: 22px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
    }
    .form-title {
      font-size: 14px;
      font-weight: 600;
      color: #334155;
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .form-row {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: center;
    }
    .input-control, .select-control {
      padding: 9px 13px;
      border: 1.5px solid #cbd5e1;
      border-radius: 10px;
      font-size: 13.5px;
      color: #1e293b;
      background-color: #fff;
      transition: all 0.2s ease;
      outline: none;
      font-family: inherit;
    }
    .input-control:focus, .select-control:focus {
      border-color: #4f46e5;
      box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .checkbox-label {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      color: #475569;
      cursor: pointer;
      user-select: none;
      padding: 7px 10px;
      background: #f8fafc;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 9px 16px;
      border-radius: 10px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      border: none;
      transition: all 0.2s ease;
      font-family: inherit;
      text-decoration: none;
      white-space: nowrap;
    }
    .btn-primary {
      background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);
    }
    .btn-primary:hover {
      background: linear-gradient(135deg, #4338ca 0%, #3730a3 100%);
      box-shadow: 0 6px 16px rgba(79, 70, 229, 0.35);
      transform: translateY(-1px);
    }
    .btn-secondary {
      background: #f1f5f9;
      color: #334155;
      border: 1px solid #cbd5e1;
    }
    .btn-secondary:hover {
      background: #e2e8f0;
      color: #0f172a;
    }
    .btn-success {
      background: #10b981;
      color: #fff;
    }
    .btn-success:hover {
      background: #059669;
    }
    .btn-danger {
      background: #ef4444;
      color: #fff;
    }
    .btn-danger:hover {
      background: #dc2626;
    }
    .btn-sm {
      padding: 6px 11px;
      font-size: 12px;
      border-radius: 8px;
    }
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 16px;
      margin-bottom: 24px;
    }
    .stat-card {
      background: #fff;
      border-radius: 16px;
      padding: 18px 20px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 2px 8px rgba(0,0,0,0.03);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 12px;
    }
    .stat-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .stat-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
      flex-shrink: 0;
    }
    .stat-title {
      font-size: 12px;
      font-weight: 600;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }
    .stat-value {
      font-size: 28px;
      font-weight: 700;
      color: #0f172a;
      line-height: 1.1;
    }
    .stat-meta {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .progress-bar-bg {
      background: #e2e8f0;
      height: 7px;
      border-radius: 10px;
      overflow: hidden;
      margin-top: 6px;
    }
    .progress-bar-fill {
      height: 100%;
      border-radius: 10px;
      transition: width 0.3s ease;
    }
    .badge {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 4px 10px;
      border-radius: 9999px;
      font-size: 11.5px;
      font-weight: 600;
      line-height: 1;
      white-space: nowrap;
    }
    .badge-danger {
      background: #fef2f2;
      color: #dc2626;
      border: 1px solid #fecaca;
    }
    .badge-warning {
      background: #fffbeb;
      color: #d97706;
      border: 1px solid #fde68a;
    }
    .badge-info {
      background: #eff6ff;
      color: #2563eb;
      border: 1px solid #bfdbfe;
    }
    .badge-success {
      background: #ecfdf5;
      color: #059669;
      border: 1px solid #a7f3d0;
    }
    .badge-neutral {
      background: #f1f5f9;
      color: #475569;
      border: 1px solid #e2e8f0;
    }
    .table-responsive {
      overflow-x: auto;
      border-radius: 16px;
    }
    table.modern-table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
      background: #fff;
    }
    table.modern-table th {
      background: #f8fafc;
      color: #475569;
      font-weight: 600;
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      padding: 13px 16px;
      border-bottom: 1.5px solid #e2e8f0;
      text-align: left;
      white-space: nowrap;
    }
    table.modern-table td {
      padding: 13px 16px;
      border-bottom: 1px solid #f1f5f9;
      color: #334155;
      font-size: 13.5px;
      vertical-align: middle;
    }
    table.modern-table tbody tr:hover {
      background-color: #f8fafc;
    }
    table.modern-table tbody tr:last-child td {
      border-bottom: none;
    }
    .row-warning {
      background-color: #fffdf5 !important;
    }
    .info-banner {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      border-radius: 12px;
      padding: 12px 16px;
      display: flex;
      align-items: center;
      gap: 12px;
      font-size: 13px;
      color: #166534;
      margin-bottom: 20px;
    }
    .info-banner-warning {
      background: #fffbeb;
      border: 1px solid #fde68a;
      color: #92400e;
    }
    .info-banner-danger {
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: #991b1b;
    }
    .code-pill {
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      background: #f1f5f9;
      padding: 3px 8px;
      border-radius: 6px;
      color: #4338ca;
      font-size: 12px;
      font-weight: 600;
      border: 1px solid #e2e8f0;
    }
    .search-box {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    /* Modal / Popover Styles */
    .modal-overlay {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(15, 23, 42, 0.6);
      backdrop-filter: blur(4px);
      z-index: 1000;
      align-items: center;
      justify-content: center;
      padding: 16px;
    }
    .modal-overlay.active {
      display: flex;
    }
    .modal-box {
      background: #ffffff;
      border-radius: 20px;
      max-width: 650px;
      width: 100%;
      max-height: 90vh;
      overflow-y: auto;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
      border: 1px solid #e2e8f0;
    }
    .modal-header {
      padding: 16px 22px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .modal-body {
      padding: 22px;
    }
  </style>
</head>
<body>

<header class="header">
  <div class="header-inner">
    <a href="?p=kpi" class="brand">
      <div class="brand-icon">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="4" y="2" width="16" height="20" rx="2"></rect>
          <circle cx="12" cy="13" r="5"></circle>
          <path d="M12 10a3 3 0 0 1 3 3"></path>
          <circle cx="8" cy="5" r="1"></circle>
        </svg>
      </div>
      <div>
        <div class="brand-name">Banoe Laundry <span class="brand-tag">CRM Express Jogja</span></div>
      </div>
    </a>
    <nav class="nav-tabs">
      <?php foreach ($TABS as $k => $tab): ?>
        <a class="nav-link <?= ($p == $k ? 'on' : '') ?>" href="?p=<?= $k ?>">
          <span><?= $tab['icon'] ?></span>
          <span><?= $tab['title'] ?></span>
          <span class="strategy-tag"><?= $tab['strat'] ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>

<main>

<?php if ($msg): ?>
  <div class="info-banner" style="background:#eff6ff; border-color:#bfdbfe; color:#1e40af;">
    <span>ℹ️</span>
    <span>
      <?php
      if ($msg == 'pel_added') echo "Data pelanggan baru berhasil ditambahkan.";
      elseif ($msg == 'kel_added') echo "Tiket keluhan berhasil dibuat dan masuk ke antrean PIC.";
      elseif ($msg == 'kel_updated') echo "Status tiket keluhan berhasil diperbarui.";
      elseif ($msg == 'pes_added') echo "Pesanan laundry berhasil ditambahkan.";
      elseif ($msg == 'pes_updated') echo "Status pesanan laundry berhasil diperbarui.";
      elseif ($msg == 'pes_komp_added') echo "Kompensasi keterlambatan pesanan berhasil diterbitkan dan dicatat.";
      elseif ($msg == 'log_added') echo "Waktu pesan masuk berhasil dicatat secara real-time.";
      elseif ($msg == 'log_replied') echo "Pesan berhasil ditandai telah dibalas.";
      elseif ($msg == 'kam_added') echo "Catatan interaksi kampanye reaktivasi berhasil disimpan.";
      elseif ($msg == 'kam_updated') echo "Status respon kampanye berhasil diperbarui.";
      elseif ($msg == 'db_reset') echo "Database berhasil di-reset ke kondisi baseline Worksheet P12 (Persis Gambar 12.3, 12.4, 12.5).";
      elseif (strpos($msg, 'sla_sent_') === 0) {
        $jml = substr($msg, 9);
        echo "Pemeriksaan SLA selesai! <b>$jml pengingat simulasi</b> berhasil dicatat. Aplikasi belum mengirim email sungguhan.";
      } elseif ($msg == 'sla_nosent') echo "Pemeriksaan SLA selesai. Tidak ada tiket aktif baru yang melewati SLA atau pengingat sudah dikirimkan hari ini.";
      else echo "Operasi berhasil disimpan.";
      ?>
    </span>
  </div>
<?php endif; ?>

<!-- ==========================================
     TAB 1: DASHBOARD KPI LAYANAN (WO1 - PRD 5.2.A)
     ========================================== -->
<?php if ($p == 'kpi'): ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <span>Dashboard KPI Layanan</span>
        <span class="page-badge">Strategi WO1 &bull; Peran: Pemilik</span>
      </h1>
      <p class="page-desc">Pemantauan kinerja operasional utama secara real-time sesuai Worksheet P12 & PRD Tahap 2.</p>
    </div>
    <div style="display:flex; gap:8px;">
      <form method="post" onsubmit="return confirm('Kembalikan semua data ke baseline Worksheet P12 (Gambar 12.3 - 12.5)?');">
        <input type="hidden" name="a" value="reset_baseline">
        <button class="btn btn-secondary">
          <span>🔄 Reset Data Baseline</span>
        </button>
      </form>
    </div>
  </div>

  <!-- 4 KPI Utama PRD Tahap 2 (5.2.A & Gambar 12.3) -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Rata-rata Waktu Respons</span>
        <div class="stat-icon" style="background:#eff6ff; color:#3b82f6;">⏱</div>
      </div>
      <div>
        <div class="stat-value"><?= $avg_respons ?> <span style="font-size:16px; font-weight:500; color:#64748b;">menit</span></div>
        <div class="stat-meta" style="margin-top:6px;">
          <span class="badge <?= $avg_respons <= TARGET_MENIT ? 'badge-success' : 'badge-danger' ?>">
            Target: &le; <?= TARGET_MENIT ?> menit
          </span>
          <span>(Total <?= $total_res_valid ?> data respons)</span>
        </div>
      </div>
      <div class="progress-bar-bg">
        <?php $p1_bar = min(100, max(10, round((TARGET_MENIT / max(1, $avg_respons)) * 100))); ?>
        <div class="progress-bar-fill" style="width: <?= $p1_bar ?>%; background: <?= $avg_respons <= TARGET_MENIT ? '#10b981' : '#ef4444' ?>;"></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Respons Pertama &le; 15 Menit</span>
        <div class="stat-icon" style="background:#ecfdf5; color:#10b981;">⚡</div>
      </div>
      <div>
        <div class="stat-value"><?= $pct_respons_le15 ?>%</div>
        <div class="stat-meta" style="margin-top:6px;">
          <span class="badge <?= $pct_respons_le15 >= 90 ? 'badge-success' : 'badge-warning' ?>">
            Target: &ge; 90%
          </span>
          <span>(<?= $res_le15 ?> dari <?= $total_res_valid ?> respons)</span>
        </div>
      </div>
      <div class="progress-bar-bg">
        <div class="progress-bar-fill" style="width: <?= $pct_respons_le15 ?>%; background: <?= $pct_respons_le15 >= 90 ? '#10b981' : '#f59e0b' ?>;"></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Tiket Selesai Sesuai SLA</span>
        <div class="stat-icon" style="background:#fef2f2; color:#ef4444;">🎫</div>
      </div>
      <div>
        <div class="stat-value"><?= $pct_kel_sla ?>%</div>
        <div class="stat-meta" style="margin-top:6px;">
          <span class="badge <?= $pct_kel_sla >= 90 ? 'badge-success' : 'badge-danger' ?>">
            Target: &ge; 90% SLA &le; 8j
          </span>
          <span>(<?= $kel_tepat_sla ?> dari <?= $total_kel_selesai ?> selesai)</span>
        </div>
      </div>
      <div class="progress-bar-bg">
        <div class="progress-bar-fill" style="width: <?= $pct_kel_sla ?>%; background: <?= $pct_kel_sla >= 90 ? '#10b981' : '#ef4444' ?>;"></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Pesanan Tepat Waktu</span>
        <div class="stat-icon" style="background:#fffbeb; color:#d97706;">📦</div>
      </div>
      <div>
        <div class="stat-value"><?= $pct_pesanan_tepat ?>%</div>
        <div class="stat-meta" style="margin-top:6px;">
          <span class="badge <?= $pct_pesanan_tepat >= 90 ? 'badge-success' : 'badge-warning' ?>">
            Target: &ge; 90%
          </span>
          <span>(<?= $pes_tepat_waktu ?> dari <?= $total_pes_selesai ?> selesai)</span>
        </div>
      </div>
      <div class="progress-bar-bg">
        <div class="progress-bar-fill" style="width: <?= $pct_pesanan_tepat ?>%; background: <?= $pct_pesanan_tepat >= 90 ? '#10b981' : '#f59e0b' ?>;"></div>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Kompensasi & Recovery</span>
        <div class="stat-icon" style="background:#ecfdf5; color:#059669;">🎁</div>
      </div>
      <div>
        <div class="stat-value"><?= $total_kompensasi ?> <span style="font-size:15px; font-weight:500; color:#64748b;">voucher</span></div>
        <div class="stat-meta" style="margin-top:6px;">
          <span class="badge badge-success">✓ Service Recovery</span>
          <span>(<?= $komp_keluhan ?> keluhan &bull; <?= $komp_pesanan ?> pesanan)</span>
        </div>
      </div>
      <div class="progress-bar-bg">
        <div class="progress-bar-fill" style="width: 100%; background: #059669;"></div>
      </div>
    </div>
  </div>

  <!-- Evaluasi 7 Metrik Keberhasilan CRM (Worksheet P12 & PRD Bagian 9) -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <span>📋 Tabel Evaluasi Metrik Keberhasilan CRM (Worksheet P12 & PRD Bagian 9)</span>
      </div>
      <span class="badge badge-info">7 Indikator Strategi TOWS</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Indikator Sasaran CRM</th>
            <th>Target PRD</th>
            <th>Realisasi Sistem</th>
            <th>Numerator / Denominator</th>
            <th>Status Capaian</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><span class="code-pill">WO2</span></td>
            <td><b>Data Pelanggan Tersimpan</b><br><small style="color:#64748b;">Penyimpanan & pencarian data pelanggan</small></td>
            <td>&ge; 20 data</td>
            <td><b><?= $total_pelanggan ?> data</b></td>
            <td><?= $total_pelanggan ?> / 20 pelanggan</td>
            <td>
              <span class="badge <?= $total_pelanggan >= 20 ? 'badge-success' : 'badge-danger' ?>">
                <?= $total_pelanggan >= 20 ? '✓ Tercapai' : '✕ Belum' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">WO1</span></td>
            <td><b>Rata-rata Respons Pertama</b><br><small style="color:#64748b;">Standar kecepatan balasan chat awal</small></td>
            <td>&le; 15 menit</td>
            <td><b><?= $avg_respons ?> menit</b></td>
            <td>Total <?= round(array_sum($durasi_arr), 1) ?>m / <?= $total_res_valid ?> respon</td>
            <td>
              <span class="badge <?= $avg_respons <= TARGET_MENIT ? 'badge-success' : 'badge-danger' ?>">
                <?= $avg_respons <= TARGET_MENIT ? '✓ Sesuai Target' : '✕ Melebihi Target' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">WO1</span></td>
            <td><b>Respons Pertama &le; 15 Menit</b><br><small style="color:#64748b;">Konsistensi pelayanan cepat</small></td>
            <td>&ge; 90%</td>
            <td><b><?= $pct_respons_le15 ?>%</b></td>
            <td><?= $res_le15 ?> / <?= $total_res_valid ?> interaksi valid</td>
            <td>
              <span class="badge <?= $pct_respons_le15 >= 90 ? 'badge-success' : 'badge-warning' ?>">
                <?= $pct_respons_le15 >= 90 ? '✓ Tercapai' : '✕ Belum Tercapai' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">WT2</span></td>
            <td><b>Keluhan Selesai Sesuai SLA &le; 8 Jam</b><br><small style="color:#64748b;">Ketepatan eskalasi tiket komplain</small></td>
            <td>&ge; 90%</td>
            <td><b><?= $pct_kel_sla ?>%</b></td>
            <td><?= $kel_tepat_sla ?> / <?= $total_kel_selesai ?> tiket selesai</td>
            <td>
              <span class="badge <?= $pct_kel_sla >= 90 ? 'badge-success' : 'badge-danger' ?>">
                <?= $pct_kel_sla >= 90 ? '✓ Tercapai' : '✕ Belum Tercapai' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">WT2</span></td>
            <td><b>Tiket Lewat SLA Mendapat Pengingat</b><br><small style="color:#64748b;">Log pengingat simulasi; email belum dikirim</small></td>
            <td>100%</td>
            <td><b><?= $pct_pengingat_sla ?>%</b></td>
            <td><?= $total_tiket_lewat_teringat ?> / <?= $total_tiket_lewat_sla ?> tiket lewat SLA</td>
            <td>
              <span class="badge <?= $pct_pengingat_sla >= 100 ? 'badge-success' : 'badge-warning' ?>">
                <?= $pct_pengingat_sla >= 100 ? '✓ 100% Tercatat' : '✕ Belum 100%' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">WT1</span></td>
            <td><b>Pesanan Selesai Sesuai Estimasi</b><br><small style="color:#64748b;">Reguler 2 hari, Express 1 hari</small></td>
            <td>&ge; 90%</td>
            <td><b><?= $pct_pesanan_tepat ?>%</b></td>
            <td><?= $pes_tepat_waktu ?> / <?= $total_pes_selesai ?> pesanan selesai</td>
            <td>
              <span class="badge <?= $pct_pesanan_tepat >= 90 ? 'badge-success' : 'badge-warning' ?>">
                <?= $pct_pesanan_tepat >= 90 ? '✓ Tercapai' : '✕ Belum Tercapai' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">SO1</span></td>
            <td><b>Reaktivasi Pelanggan Pasif (&gt; 30 Hari)</b><br><small style="color:#64748b;">Pelanggan kembali transaksi via WhatsApp promo</small></td>
            <td>&ge; 25%</td>
            <td><b><?= $pct_reaktivasi ?>%</b></td>
            <td><?= $total_kam_kembali ?> / <?= $total_kam_dihubungi ?> kontak valid</td>
            <td>
              <span class="badge <?= $pct_reaktivasi >= 25 ? 'badge-success' : 'badge-warning' ?>">
                <?= $pct_reaktivasi >= 25 ? '✓ Tercapai' : '✕ Belum Tercapai' ?>
              </span>
            </td>
          </tr>
          <tr>
            <td><span class="code-pill">WT2/WT1</span></td>
            <td><b>Service Recovery & Kompensasi Keterlambatan</b><br><small style="color:#64748b;">Pemulihan layanan saat terjadi kendala/keterlambatan</small></td>
            <td>100% kasus</td>
            <td><b><?= $total_kompensasi ?> kasus terkompensasi</b></td>
            <td><?= $total_kompensasi ?> voucher diterbitkan</td>
            <td>
              <span class="badge badge-success">✓ Aktif & Terintegrasi</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card" style="background:#fafbfd;">
    <div class="card-header">
      <div class="card-title">📖 Aturan & Penjelasan Rumus KPI (PRD Bagian 5.2.A)</div>
    </div>
    <div style="padding:18px 20px; font-size:13px; color:#475569; line-height:1.7;">
      <ul style="padding-left:20px;">
        <li><b>Rata-rata Waktu Respons:</b> Total durasi dari pesan masuk hingga respons pertama dibagi jumlah interaksi valid berstatus selesai balas.</li>
        <li><b>Persentase Respons &le; 15 Menit:</b> (Jumlah interaksi dengan respon awal &le; 15 menit / Total interaksi berbalas) &times; 100%.</li>
        <li><b>Persentase Tiket Sesuai SLA:</b> (Jumlah tiket berstatus RESOLVED/CLOSED dengan durasi &le; 8 jam / Total tiket selesai) &times; 100%.</li>
        <li><b>Persentase Pesanan Tepat Waktu:</b> (Pesanan selesai pada/sebelum tanggal estimasi / Total pesanan selesai) &times; 100%.</li>
        <li><b>Tingkat Reaktivasi SO1:</b> (Pelanggan pasif yang kembali bertransaksi / Pelanggan pasif berhasil dihubungi) &times; 100%.</li>
        <li><b>Service Recovery & Kompensasi:</b> Pemberian voucher diskon, gratis antar-jemput, atau ganti rugi secara otomatis atas keterlambatan pengerjaan maupun keluhan layanan pelanggan (Service Recovery Paradox).</li>
      </ul>
    </div>
  </div>

<!-- ==========================================
     TAB 2: DATA PELANGGAN (WO2 - PRD 5.1)
     ========================================== -->
<?php elseif ($p == 'pelanggan'): 
  $s = $_GET['s'] ?? '';
  $newCid = $_GET['cid'] ?? '';
  $newCust = null;
  if ($newCid) {
    $rCust = q("SELECT * FROM pelanggan WHERE customer_id = ?", [$newCid]);
    if (!empty($rCust)) $newCust = $rCust[0];
  }
?>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <span>Data Pelanggan</span>
        <span class="page-badge">Strategi WO2</span>
      </h1>
      <p class="page-desc">Pengelolaan direktori pelanggan, segmentasi, preferensi privasi, dan retensi transaksi.</p>
    </div>
    <form method="get" class="search-box">
      <input type="hidden" name="p" value="pelanggan">
      <input name="s" class="input-control" placeholder="Cari nama / Customer ID..." value="<?= e($s) ?>">
      <button class="btn btn-secondary">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        Cari
      </button>
      <?php if ($s): ?><a href="?p=pelanggan" class="btn btn-sm btn-secondary">Reset</a><?php endif; ?>
    </form>
  </div>

  <?php if ($msg == 'pel_added' && $newCust): 
    $ncWa = clean_wa($newCust['no_wa']);
    $ncValid = is_wa_valid($ncWa);
    $ncNama = $newCust['nama_panggilan'];
    $ncMsg = "Halo Kak {$ncNama}, salam dari Banoe Laundry Express Jogja! Terima kasih telah mendaftar sebagai pelanggan kami. Kami siap melayani kebutuhan cucian Anda (Reguler & Express). Ada pesanan cucian yang ingin kami proses atau antar-jemput hari ini?";
    $ncLink = $ncValid ? wa_link($ncWa, $ncMsg) : '';
    $autoOpen = !empty($_GET['open_wa']) && $ncValid;
  ?>
    <div class="card" style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 2px solid #22c55e; margin-bottom: 24px; padding: 20px; box-shadow: 0 4px 14px rgba(34, 197, 94, 0.15); border-radius: 16px;">
      <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;">
        <div style="display:flex; align-items:center; gap:14px;">
          <div style="width:48px; height:48px; border-radius:50%; background:#16a34a; color:#fff; display:flex; align-items:center; justify-content:center; font-size:24px; flex-shrink:0; box-shadow:0 2px 8px rgba(22,163,74,0.3);">
            📲
          </div>
          <div>
            <div style="font-weight:700; font-size:16px; color:#14532d; display:flex; align-items:center; gap:8px;">
              <span>Pelanggan Baru Berhasil Disimpan!</span>
              <span class="code-pill" style="background:#bbf7d0; color:#166534; font-weight:700;"><?= e($newCust['customer_id']) ?></span>
            </div>
            <div style="font-size:13.5px; color:#166534; margin-top:4px;">
              Nama: <b><?= e($ncNama) ?></b> &bull; No. WhatsApp: <b><?= e($ncWa) ?></b> &bull; Segmen: <b><?= e($newCust['segmen']) ?></b>
            </div>
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <?php if ($ncValid): ?>
            <a id="btnBukaWaBaru" href="<?= e($ncLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success" style="background:#16a34a; border-color:#16a34a; font-weight:600; padding:9px 18px; font-size:13.5px; display:inline-flex; align-items:center; gap:6px; box-shadow:0 2px 6px rgba(22,163,74,0.25);">
              <span>📲 Masuk ke WhatsApp (wa.me)</span>
            </a>
            <button type="button" class="btn btn-secondary" onclick="bukaModalWA('<?= e($ncNama) ?>', '<?= e($ncWa) ?>', '<?= e(addslashes($ncMsg)) ?>', '<?= e($ncWa) ?>')">
              <span>💬 Tinjau Pesan Sambutan</span>
            </button>
          <?php else: ?>
            <span class="badge badge-warning">Nomor WhatsApp belum valid (Gunakan format 08... atau 628...)</span>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if ($autoOpen): ?>
    <script>
      window.addEventListener('DOMContentLoaded', function() {
        var waUrl = <?= json_encode($ncLink) ?>;
        var win = window.open(waUrl, '_blank');
        if (!win) {
          console.log('Popup WhatsApp otomatis terblokir oleh browser. Silakan klik tombol "Masuk ke WhatsApp".');
        }
      });
    </script>
    <?php endif; ?>
  <?php endif; ?>

  <div class="card form-card">
    <div class="form-title">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
      <span>Tambah Pelanggan Baru</span>
    </div>
    <form method="post" class="form-row">
      <input type="hidden" name="a" value="add_pel">
      <input name="nama" class="input-control" placeholder="Nama Panggilan" required style="flex: 1; min-width: 150px;">
      <input name="wa" class="input-control" placeholder="No. WhatsApp (contoh: 08123456789)" required style="flex: 1; min-width: 170px;">
      <select name="segmen" class="select-control"><?= opt(['Mahasiswa', 'Pekerja muda']) ?></select>
      <select name="kanal" class="select-control"><?= opt($KANAL) ?></select>
      <label class="checkbox-label">
        <input type="checkbox" name="setuju" checked>
        <span>Setuju Penyimpanan Data & Promosi</span>
      </label>
      <label class="checkbox-label" title="Otomatis buka chat WhatsApp setelah pelanggan disimpan">
        <input type="checkbox" name="open_wa" value="1" checked>
        <span>Langsung Hubungi & Buka WhatsApp</span>
      </label>
      <button class="btn btn-primary">+ Tambah Pelanggan</button>
    </form>
  </div>

  <div class="info-banner info-banner-warning">
    <span style="font-size: 18px;">💡</span>
    <span>Baris dengan latar kuning menandai <b>pelanggan pasif</b> (&gt; <?= PASIF_HARI ?> hari tanpa transaksi cucian). Gunakan tombol <b>Reaktivasi WA</b> untuk menghubungi via WhatsApp.</span>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>ID Pelanggan</th>
            <th>Nama Panggilan</th>
            <th>No. WhatsApp</th>
            <th>Segmen</th>
            <th>Kanal</th>
            <th>Izin Promosi</th>
            <th>Tgl Daftar</th>
            <th>Transaksi Terakhir</th>
            <th>Aktivitas</th>
            <th>Aksi Kontak & Reaktivasi</th>
          </tr>
        </thead>
        <tbody>
          <?php 
          $list = q("SELECT p.*, (SELECT MAX(tgl_masuk) FROM pesanan o WHERE o.customer_id = p.customer_id) AS last FROM pelanggan p WHERE nama_panggilan LIKE ? OR customer_id LIKE ? ORDER BY customer_id", ["%$s%", "%$s%"]);
          if (empty($list)): ?>
            <tr><td colspan="10" style="text-align:center; padding:32px; color:#94a3b8;">Tidak ada data pelanggan ditemukan.</td></tr>
          <?php else:
            foreach ($list as $r) {
              $h = $r['last'] ? floor((time() - strtotime($r['last'])) / 86400) : '';
              $isPasif = ($h !== '' && $h > PASIF_HARI);
              $cWa = clean_wa($r['no_wa']);
              $cValid = is_wa_valid($cWa);
              $cMsg = "Halo Kak {$r['nama_panggilan']}, salam dari Banoe Laundry Express Jogja. Ada yang bisa kami bantu untuk pesanan cucian Kakak?";
              ?>
              <tr class="<?= $isPasif ? 'row-warning' : '' ?>">
                <td><span class="code-pill"><?= $r['customer_id'] ?></span></td>
                <td><b><?= e($r['nama_panggilan']) ?></b></td>
                <td style="white-space: nowrap;">
                  <span style="font-family:monospace; color:#334155; font-weight:600;"><?= e(mask($r['no_wa'])) ?></span>
                  <?php if ($cValid): ?>
                    <a href="<?= e(wa_link($cWa, $cMsg)) ?>" target="_blank" rel="noopener noreferrer" title="Buka WhatsApp Pelanggan" style="text-decoration:none; margin-left:6px;">
                      <span class="badge badge-success" style="font-size:11px; padding:2px 6px; cursor:pointer;">📲 WA</span>
                    </a>
                  <?php endif; ?>
                </td>
                <td><span class="badge badge-neutral"><?= $r['segmen'] ?></span></td>
                <td><span class="badge badge-info"><?= $r['sumber_kanal'] ?></span></td>
                <td>
                  <?php if ($r['setuju_data'] == 'Ya'): ?>
                    <span class="badge badge-success">✓ Setuju</span>
                  <?php else: ?>
                    <span class="badge badge-danger">✕ Menolak</span>
                  <?php endif; ?>
                </td>
                <td style="color:#64748b;"><?= $r['tgl_daftar'] ?></td>
                <td><?= $r['last'] ? e($r['last']) : '<span style="color:#94a3b8;">Belum ada</span>' ?></td>
                <td>
                  <?php if ($h !== ''): ?>
                    <?php if ($isPasif): ?>
                      <span class="badge badge-warning">⚠️ <?= $h ?> hari (Pasif)</span>
                    <?php else: ?>
                      <span class="badge badge-success"><?= $h ?> hari lalu</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span style="color:#94a3b8;">-</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($isPasif && $r['setuju_data'] == 'Ya'): ?>
                    <a href="?p=kampanye&cid=<?= $r['customer_id'] ?>" class="btn btn-sm btn-primary" title="Reaktivasi Pelanggan Pasif">
                      📣 Reaktivasi WA
                    </a>
                  <?php elseif ($isPasif && $r['setuju_data'] != 'Ya'): ?>
                    <span class="badge badge-neutral" title="Pelanggan menolak promosi">🚫 Tidak Disetujui</span>
                  <?php else: ?>
                    <div style="display:flex; align-items:center; gap:6px;">
                      <?php if ($cValid): ?>
                        <a href="<?= e(wa_link($cWa, $cMsg)) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success" title="Hubungi Pelanggan via WhatsApp">
                          📲 Hubungi WA
                        </a>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="bukaModalWA('<?= e($r['nama_panggilan']) ?>', '<?= e(mask($cWa)) ?>', '<?= e(addslashes($cMsg)) ?>', '<?= e($cWa) ?>')" title="Tinjau template pesan WA">
                          💬 Tinjau
                        </button>
                      <?php else: ?>
                        <span style="color:#94a3b8; font-size:12px;">Aktif</span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<!-- ==========================================
     TAB 3: KAMPANYE REAKTIVASI PASIF (SO1 - PRD 5.2.B & Gambar 12.4)
     ========================================== -->
<?php elseif ($p == 'kampanye'): $filter_cid = $_GET['cid'] ?? ''; ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <span>Kampanye Reaktivasi Pelanggan Pasif</span>
        <span class="page-badge">Strategi SO1 &bull; Target &ge; 25%</span>
      </h1>
      <p class="page-desc">Identifikasi pelanggan &gt; 30 hari tanpa transaksi cucian dan kirimkan penawaran voucher melalui tautan WhatsApp terisi otomatis.</p>
    </div>
  </div>

  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Target Reaktivasi SO1</span>
        <div class="stat-icon" style="background:#ecfdf5; color:#059669;">🎯</div>
      </div>
      <div>
        <div class="stat-value"><?= $pct_reaktivasi ?>%</div>
        <div class="stat-meta" style="margin-top:6px;">
          <span class="badge <?= $pct_reaktivasi >= 25 ? 'badge-success' : 'badge-warning' ?>">
            Target: &ge; 25%
          </span>
          <span>(<?= $total_kam_kembali ?> dari <?= $total_kam_dihubungi ?> kontak kembali bertransaksi)</span>
        </div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Pelanggan Pasif Layak Kampanye</span>
        <div class="stat-icon" style="background:#fffbeb; color:#d97706;">👥</div>
      </div>
      <div>
        <div class="stat-value"><?= $count_eligible ?> <span style="font-size:16px; font-weight:500; color:#64748b;">orang</span></div>
        <div class="stat-meta" style="margin-top:6px;">
          <span>Pelanggan pasif yang menyetujui promosi data (Sesuai Aturan Bisnis #2)</span>
        </div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-header">
        <span class="stat-title">Total Interaksi Tercatat</span>
        <div class="stat-icon" style="background:#eff6ff; color:#2563eb;">💬</div>
      </div>
      <div>
        <div class="stat-value"><?= count($kam_valid) ?> <span style="font-size:16px; font-weight:500; color:#64748b;">kampanye</span></div>
        <div class="stat-meta" style="margin-top:6px;">
          <span>Riwayat follow-up WhatsApp dan kanal lainnya</span>
        </div>
      </div>
    </div>
  </div>

  <div class="card form-card">
    <div class="form-title">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
      <span>Pencatatan Hasil Kontak Kampanye Reaktivasi</span>
    </div>
    <form method="post" class="form-row">
      <input type="hidden" name="a" value="add_kampanye">
      <select name="cid" class="select-control" required style="flex:1; min-width:180px;">
        <option value="">-- Pilih Pelanggan Pasif --</option>
        <?php foreach ($cust as $c_id): ?>
          <option value="<?= $c_id ?>" <?= $c_id == $filter_cid ? 'selected' : '' ?>><?= $c_id ?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="tgl_kontak" class="input-control" value="<?= date('Y-m-d') ?>" required>
      <select name="kanal" class="select-control"><?= opt(['WhatsApp', 'Instagram', 'SMS', 'Telepon']) ?></select>
      <select name="status" class="select-control">
        <?= opt(['Terkirim', 'Dibalas - Tertarik', 'Dibalas - Menolak', 'Nomor Tidak Aktif']) ?>
      </select>
      <select name="kembali_transaksi" class="select-control">
        <option value="Belum">Kembali Transaksi: Belum</option>
        <option value="Ya">Kembali Transaksi: Ya</option>
      </select>
      <input name="catatan" class="input-control" placeholder="Catatan respons (misal: minta pickup 3kg)" style="flex:2; min-width:200px;">
      <button class="btn btn-primary">+ Simpan Riwayat Kampanye</button>
    </form>
  </div>

  <!-- Daftar Pelanggan Pasif Layak Reaktivasi -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <span>🎯 Daftar Pelanggan Pasif Layak Reaktivasi (&gt; 30 Hari & Setuju Promosi)</span>
      </div>
      <span class="badge badge-success">Sesuai UU PDP & Aturan Bisnis #2</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>Customer ID</th>
            <th>Nama Panggilan</th>
            <th>No. WhatsApp</th>
            <th>Segmen</th>
            <th>Transaksi Terakhir</th>
            <th>Hari Pasif</th>
            <th>Aksi Pengiriman Pesan WhatsApp</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($pasif_eligible)): ?>
            <tr><td colspan="7" style="text-align:center; padding:32px; color:#94a3b8;">Tidak ada pelanggan pasif yang memenuhi syarat saat ini.</td></tr>
          <?php else:
            foreach ($pasif_eligible as $pe) {
              $hari = floor((time() - strtotime($pe['last'])) / 86400);
              $waNum = preg_replace('/[^0-9]/', '', $pe['no_wa']);
              $waValid = strlen($waNum) >= 9 && strlen($waNum) <= 15;
              $msgTpl = "Halo Kak {$pe['nama_panggilan']}, terima kasih sudah menjadi pelanggan setia Banoe Laundry Express Jogja. Ada voucher diskon 20% khusus untuk Kak {$pe['nama_panggilan']} minggu ini untuk cuci Reguler & Express! Yuk bawa cucianmu kembali atau balas pesan ini jika ingin layanan antar-jemput ya Kak.";
              $waLink = $waValid ? "https://wa.me/{$waNum}?text=" . rawurlencode($msgTpl) : '';
              ?>
              <tr>
                <td><span class="code-pill"><?= $pe['customer_id'] ?></span></td>
                <td><b><?= e($pe['nama_panggilan']) ?></b></td>
                <td><span style="font-family:monospace; color:#64748b;"><?= e(mask($pe['no_wa'])) ?></span></td>
                <td><span class="badge badge-neutral"><?= $pe['segmen'] ?></span></td>
                <td><?= $pe['last'] ?></td>
                <td><span class="badge badge-warning"><?= $hari ?> hari</span></td>
                <td>
                  <div style="display:flex; align-items:center; gap:6px;">
                    <?php if ($waValid): ?>
                      <a href="<?= e($waLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success">
                        <span>📲 Buka wa.me</span>
                      </a>
                    <?php else: ?>
                      <span class="badge badge-warning">Nomor WA belum valid</span>
                    <?php endif; ?>
                    <button class="btn btn-sm btn-secondary" onclick="bukaModalWA('<?= e($pe['nama_panggilan']) ?>', '<?= e(mask($pe['no_wa'])) ?>', '<?= e(addslashes($msgTpl)) ?>', '<?= e($waNum) ?>')">
                      <span>💬 Tinjau Chat WA</span>
                    </button>
                    <a href="?p=kampanye&cid=<?= $pe['customer_id'] ?>" class="btn btn-sm btn-secondary">
                      Catat
                    </a>
                  </div>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Riwayat Log Kontak Kampanye -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <span>📜 Riwayat Log Kampanye Reaktivasi & Status Transaksi Kembali</span>
      </div>
      <span class="badge badge-info"><?= count($kam_valid) ?> Log Kontak</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>#ID</th>
            <th>Customer ID</th>
            <th>Tanggal Kontak</th>
            <th>Kanal</th>
            <th>Status Respons</th>
            <th>Kembali Bertransaksi?</th>
            <th>Catatan Admin</th>
            <th>Perbarui Status</th>
          </tr>
        </thead>
        <tbody>
          <?php 
          $kam_rows = q("SELECT * FROM kampanye ORDER BY id DESC");
          if (empty($kam_rows)): ?>
            <tr><td colspan="8" style="text-align:center; padding:32px; color:#94a3b8;">Belum ada riwayat kampanye dicatat.</td></tr>
          <?php else:
            foreach ($kam_rows as $kr) { ?>
              <tr>
                <td><span class="code-pill">#<?= $kr['id'] ?></span></td>
                <td><span class="badge badge-neutral"><?= $kr['customer_id'] ?></span></td>
                <td><?= $kr['tgl_kontak'] ?></td>
                <td><span class="badge badge-info"><?= $kr['kanal'] ?></span></td>
                <td>
                  <span class="badge <?= strpos($kr['status'], 'Tertarik') !== false ? 'badge-success' : (strpos($kr['status'], 'Menolak') !== false ? 'badge-danger' : 'badge-neutral') ?>">
                    <?= $kr['status'] ?>
                  </span>
                </td>
                <td>
                  <?php if ($kr['kembali_transaksi'] == 'Ya'): ?>
                    <span class="badge badge-success">✓ Ya (Reaktivasi Berhasil)</span>
                  <?php else: ?>
                    <span class="badge badge-warning">Belum</span>
                  <?php endif; ?>
                </td>
                <td><small><?= e($kr['catatan']) ?></small></td>
                <td>
                  <form method="post" style="display:flex; align-items:center; gap:6px;">
                    <input type="hidden" name="a" value="set_kampanye">
                    <input type="hidden" name="id" value="<?= $kr['id'] ?>">
                    <select name="kembali_transaksi" class="select-control btn-sm">
                      <option value="Belum" <?= $kr['kembali_transaksi'] == 'Belum' ? 'selected' : '' ?>>Belum</option>
                      <option value="Ya" <?= $kr['kembali_transaksi'] == 'Ya' ? 'selected' : '' ?>>Ya (Bertransaksi)</option>
                    </select>
                    <input type="hidden" name="status" value="<?= e($kr['status']) ?>">
                    <input type="hidden" name="catatan" value="<?= e($kr['catatan']) ?>">
                    <button class="btn btn-sm btn-secondary">Simpan</button>
                  </form>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<!-- ==========================================
     TAB 4: TICKETING KELUHAN & PENGINGAT SLA (WT2 - PRD 5.1 & 5.2.C)
     ========================================== -->
<?php elseif ($p == 'keluhan'): ?>
  <?php 
  $rows = q("SELECT * FROM keluhan ORDER BY waktu_masuk DESC"); 
  $c = array_count_values(array_column($rows, 'status'));
  $nOpen = $c['OPEN'] ?? 0;
  $nProgress = $c['IN PROGRESS'] ?? 0;
  $nDone = ($c['RESOLVED'] ?? 0) + ($c['CLOSED'] ?? 0);
  ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <span>Ticketing Keluhan & Pengingat SLA</span>
        <span class="page-badge">Strategi WT2 &bull; SLA <?= SLA_JAM ?> Jam</span>
      </h1>
      <p class="page-desc">Penanganan komplain, pemantauan SLA 8 jam, dan pencatatan simulasi pengingat untuk PIC (belum mengirim email sungguhan).</p>
    </div>
    <div>
      <form method="post" style="display:inline;">
        <input type="hidden" name="a" value="cek_sla">
        <button class="btn btn-primary">
          <span>⚡ Periksa SLA & Catat Pengingat</span>
        </button>
      </form>
    </div>
  </div>

  <?php 
  $kompTid = $_GET['komp_tid'] ?? '';
  $kompRow = null;
  if ($kompTid) {
    $rK = q("SELECT * FROM keluhan WHERE ticket_id = ?", [$kompTid]);
    if (!empty($rK)) $kompRow = $rK[0];
  }
  if ($msg == 'kel_updated' && $kompRow && ($kompRow['kompensasi'] ?? '-') !== '-'):
    $kCust = $pelanggan_map[$kompRow['customer_id']] ?? null;
    $kWaClean = $kCust ? clean_wa($kCust['no_wa']) : '';
    $kWaValid = is_wa_valid($kWaClean);
    $kCode = 'KOMP-' . preg_replace('/[^A-Za-z0-9]/', '', $kompTid);
    $kMsg = "Halo Kak " . ($kCust['nama_panggilan'] ?? 'Pelanggan') . ", salam dari Banoe Laundry Express Jogja. Terkait penanganan keluhan tiket {$kompRow['ticket_id']} ({$kompRow['kategori']}), kami memohon maaf atas kendala yang dialami. Sebagai bentuk pemulihan layanan (Service Recovery), kami berikan: 🎁 {$kompRow['kompensasi']} (Kode Voucher: {$kCode}) untuk cucian Kakak selanjutnya. Terima kasih atas pengertiannya Kak 🙏";
    $kWaLink = $kWaValid ? wa_link($kWaClean, $kMsg) : '';
  ?>
    <div class="card" style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 2px solid #22c55e; margin-bottom: 24px; padding: 20px; box-shadow: 0 4px 14px rgba(34, 197, 94, 0.15); border-radius: 16px;">
      <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;">
        <div style="display:flex; align-items:center; gap:14px;">
          <div style="width:48px; height:48px; border-radius:50%; background:#16a34a; color:#fff; display:flex; align-items:center; justify-content:center; font-size:24px; flex-shrink:0; box-shadow:0 2px 8px rgba(22,163,74,0.3);">
            🎁
          </div>
          <div>
            <div style="font-weight:700; font-size:16px; color:#14532d; display:flex; align-items:center; gap:8px;">
              <span>Kompensasi Berhasil Diterbitkan untuk Tiket <?= e($kompTid) ?>!</span>
              <span class="badge badge-success"><?= e($kCode) ?></span>
            </div>
            <div style="font-size:13.5px; color:#166534; margin-top:4px;">
              Pelanggan: <b><?= e($kCust['nama_panggilan'] ?? $kompRow['customer_id']) ?></b> &bull; Bentuk: <b><?= e($kompRow['kompensasi']) ?></b>
            </div>
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <?php if ($kWaValid): ?>
            <a href="<?= e($kWaLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success" style="background:#16a34a; border-color:#16a34a; font-weight:600; padding:9px 18px; font-size:13.5px; display:inline-flex; align-items:center; gap:6px;">
              <span>📲 Kirim Kompensasi via WhatsApp</span>
            </a>
            <button type="button" class="btn btn-secondary" onclick="bukaModalWA('<?= e($kCust['nama_panggilan']) ?>', '<?= e(mask($kWaClean)) ?>', '<?= e(addslashes($kMsg)) ?>', '<?= e($kWaClean) ?>')">
              <span>💬 Tinjau Pesan</span>
            </button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!empty($active_lewat_sla_list)): ?>
    <div class="info-banner info-banner-danger">
      <span style="font-size: 20px;">⚠️</span>
      <div>
        <b>Peringatan Batas SLA:</b> Terdapat <b><?= count($active_lewat_sla_list) ?> tiket keluhan aktif</b> yang telah melewati batas SLA 8 jam dan belum diselesaikan! Sistem telah mencatat dan mengirimkan pengingat kepada PIC terkait.
      </div>
    </div>
  <?php endif; ?>

  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon" style="background:#fef2f2; color:#ef4444;">🚨</div>
      <div class="stat-info">
        <h4>Tiket Baru (Open)</h4>
        <div class="stat-value" style="color:#ef4444;"><?= $nOpen ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#fffbeb; color:#d97706;">⏱</div>
      <div class="stat-info">
        <h4>Sedang Diproses</h4>
        <div class="stat-value" style="color:#d97706;"><?= $nProgress ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#ecfdf5; color:#059669;">✓</div>
      <div class="stat-info">
        <h4>Selesai Diselesaikan</h4>
        <div class="stat-value" style="color:#059669;"><?= $nDone ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:#eff6ff; color:#2563eb;">📧</div>
      <div class="stat-info">
        <h4>Pengingat SLA Tercatat</h4>
        <div class="stat-value" style="color:#2563eb;"><?= $total_tiket_lewat_teringat ?></div>
      </div>
    </div>
  </div>

  <div class="card form-card">
    <div class="form-title">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>
      <span>Buat Tiket Keluhan Baru</span>
    </div>
    <form method="post" class="form-row">
      <input type="hidden" name="a" value="add_kel">
      <select name="cid" class="select-control"><?= opt($cust) ?></select>
      <select name="kanal" class="select-control"><?= opt($KANAL) ?></select>
      <select name="kat" class="select-control"><?= opt($KAT) ?></select>
      <input name="isi" class="input-control" placeholder="Rincian keluhan pelanggan" style="flex: 1; min-width: 220px;" required>
      <select name="pic" class="select-control"><?= opt($PIC) ?></select>
      <button class="btn btn-primary">+ Buat Tiket</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <span>🎫 Antrean Tiket Keluhan Pelanggan</span>
      </div>
      <span class="badge badge-neutral"><?= count($rows) ?> Tiket</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>Ticket ID</th>
            <th>ID Pelanggan</th>
            <th>Kanal</th>
            <th>Kategori</th>
            <th>Rincian Keluhan</th>
            <th>Waktu Masuk</th>
            <th>Status SLA & Pengingat</th>
            <th>Kompensasi / Recovery</th>
            <th>Update Status & Kompensasi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="9" style="text-align:center; padding:32px; color:#94a3b8;">Belum ada tiket keluhan.</td></tr>
          <?php else:
            foreach ($rows as $r) {
              $batas = strtotime($r['waktu_masuk']) + SLA_JAM * 3600;
              $end = $r['waktu_selesai'] ? strtotime($r['waktu_selesai']) : time();
              $sla = $end > $batas ? 'LEWAT SLA' : ($r['waktu_selesai'] ? 'Sesuai SLA' : 'Berjalan');
              $badgeSla = $sla == 'LEWAT SLA' ? 'badge-danger' : ($sla == 'Sesuai SLA' ? 'badge-success' : 'badge-info');
              $rem_count = q("SELECT COUNT(*) as c FROM pengingat_sla WHERE ticket_id = ?", [$r['ticket_id']])[0]['c'] ?? 0;
              ?>
              <tr>
                <td><span class="code-pill"><?= $r['ticket_id'] ?></span></td>
                <td><span class="badge badge-neutral"><?= $r['customer_id'] ?></span></td>
                <td><?= $r['kanal'] ?></td>
                <td><span class="badge badge-warning"><?= $r['kategori'] ?></span></td>
                <td><b><?= e($r['isi']) ?></b></td>
                <td style="color:#64748b; font-size:12.5px;"><?= date('d M Y, H:i', strtotime($r['waktu_masuk'])) ?></td>
                <td>
                  <span class="badge <?= $badgeSla ?>"><?= $sla ?></span>
                  <?php if ($rem_count > 0): ?>
                    <div style="margin-top:4px;"><span class="badge badge-success" style="font-size:10.5px;">📝 Ingat (<?= $rem_count ?>x)</span></div>
                  <?php elseif ($sla == 'LEWAT SLA' && !in_array($r['status'], ['RESOLVED', 'CLOSED'])): ?>
                    <div style="margin-top:4px;"><span class="badge badge-danger" style="font-size:10.5px;">⚠️ Perlu Pengingat</span></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php 
                  $kVal = $r['kompensasi'] ?? '-';
                  $hasKomp = ($kVal !== '-' && $kVal !== '' && strpos($kVal, 'Tidak ada') === false);
                  $cCust = $pelanggan_map[$r['customer_id']] ?? null;
                  $cWaClean = $cCust ? clean_wa($cCust['no_wa']) : '';
                  $cWaValid = is_wa_valid($cWaClean);
                  $kVoucherCode = 'KOMP-' . preg_replace('/[^A-Za-z0-9]/', '', $r['ticket_id']);
                  $waMsgKomp = "Halo Kak " . ($cCust['nama_panggilan'] ?? 'Pelanggan') . ", salam dari Banoe Laundry Express Jogja. Terkait penanganan keluhan tiket {$r['ticket_id']} ({$r['kategori']}), kami memohon maaf atas ketidaknyamanan yang dialami. Sebagai bentuk pemulihan layanan (Service Recovery), kami memberikan: 🎁 {$kVal} (Kode Voucher: {$kVoucherCode}) untuk cucian Kakak selanjutnya. Terima kasih atas pengertiannya Kak 🙏";
                  ?>
                  <?php if ($hasKomp): ?>
                    <span class="badge badge-success" style="font-weight:600;"><?= e($kVal) ?></span>
                    <div style="font-size:11px; color:#64748b; font-family:monospace; margin-top:2px;">Kode: <b><?= $kVoucherCode ?></b></div>
                    <?php if ($cWaValid): ?>
                      <div style="display:flex; gap:4px; margin-top:4px;">
                        <a href="<?= e(wa_link($cWaClean, $waMsgKomp)) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success" style="font-size:11px; padding:2px 8px;">
                          📲 Kirim WA
                        </a>
                        <button type="button" class="btn btn-sm btn-secondary" style="font-size:11px; padding:2px 8px;" onclick="bukaModalWA('<?= e($cCust['nama_panggilan']) ?>', '<?= e(mask($cWaClean)) ?>', '<?= e(addslashes($waMsgKomp)) ?>', '<?= e($cWaClean) ?>')">
                          💬 Tinjau
                        </button>
                      </div>
                    <?php endif; ?>
                  <?php else: ?>
                    <?php if (in_array($r['status'], ['RESOLVED', 'CLOSED'])): ?>
                      <span style="color:#94a3b8; font-size:12px;">Tanpa Kompensasi</span>
                    <?php else: ?>
                      <span class="badge badge-neutral" style="font-size:11px;">Dalam Proses</span>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" style="display:flex; flex-direction:column; gap:5px; min-width:180px;">
                    <input type="hidden" name="a" value="set_kel">
                    <input type="hidden" name="id" value="<?= $r['ticket_id'] ?>">
                    <div style="display:flex; gap:4px;">
                      <select name="pic" class="select-control btn-sm" style="flex:1;" title="Pilih PIC"><?= opt($PIC, $r['pic']) ?></select>
                      <select name="status" class="select-control btn-sm" style="flex:1;" title="Pilih Status"><?= opt($STK, $r['status']) ?></select>
                    </div>
                    <select name="kompensasi" class="select-control btn-sm" style="font-size:11.5px; width:100%;" title="Pilih Kompensasi Service Recovery">
                      <option value="-">-- Kompensasi Service Recovery --</option>
                      <?php foreach ($KOMP_OPTIONS as $optKey => $optLabel): ?>
                        <option value="<?= e($optKey) ?>" <?= ($r['kompensasi'] ?? '') == $optKey ? 'selected' : '' ?>><?= e($optLabel) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-secondary" style="width:100%;">Simpan Perubahan</button>
                  </form>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Log Pengingat Email SLA & Tombol Preview Email Masuk PIC -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <span>📧 Log Pengingat SLA (Simulasi Notifikasi PIC)</span>
      </div>
      <span class="badge badge-info"><?= $total_tiket_lewat_teringat ?> Pengingat Tercatat</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>Waktu Pemeriksaan</th>
            <th>Ticket ID</th>
            <th>Penerima (PIC)</th>
            <th>Email Tujuan</th>
            <th>Status SLA</th>
            <th>Isi Pesan Notifikasi</th>
            <th>Aksi Bukti</th>
          </tr>
        </thead>
        <tbody>
          <?php 
          $sla_logs = q("SELECT * FROM pengingat_sla ORDER BY id DESC");
          if (empty($sla_logs)): ?>
            <tr><td colspan="7" style="text-align:center; padding:32px; color:#94a3b8;">Belum ada log pengingat SLA yang dicatat.</td></tr>
          <?php else:
            foreach ($sla_logs as $sl) { ?>
              <tr>
                <td style="color:#64748b; font-size:12.5px;"><?= $sl['waktu_cek'] ?></td>
                <td><span class="code-pill"><?= $sl['ticket_id'] ?></span></td>
                <td><b><?= $sl['penerima'] ?></b></td>
                <td><span style="font-family:monospace; color:#4338ca;"><?= $sl['email_tujuan'] ?></span></td>
                <td><span class="badge badge-danger"><?= $sl['status_sla'] ?></span></td>
                <td><small style="color:#334155;"><?= e($sl['catatan']) ?></small></td>
                <td>
                  <button class="btn btn-sm btn-secondary" onclick="bukaModalEmail('<?= e($sl['ticket_id']) ?>', '<?= e($sl['penerima']) ?>', '<?= e($sl['email_tujuan']) ?>', '<?= e($sl['waktu_cek']) ?>', '<?= e(addslashes($sl['catatan'])) ?>')">
                    ✉️ Buka Email PIC
                  </button>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Log Rekapitulasi Kompensasi & Service Recovery -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <span>🎁 Log Rekapitulasi Kompensasi & Service Recovery (Kepatuhan Layanan)</span>
      </div>
      <span class="badge badge-success"><?= $total_kompensasi ?> Kompensasi Diterbitkan</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>Waktu Diberikan</th>
            <th>Tipe Sumber</th>
            <th>ID Referensi</th>
            <th>Pelanggan</th>
            <th>Bentuk Kompensasi</th>
            <th>Kode Voucher</th>
            <th>Status Klaim</th>
            <th>Aksi Kontak WA</th>
          </tr>
        </thead>
        <tbody>
          <?php 
          $all_komp = q("SELECT * FROM kompensasi ORDER BY id DESC");
          if (empty($all_komp)): ?>
            <tr><td colspan="8" style="text-align:center; padding:32px; color:#94a3b8;">Belum ada data kompensasi yang diterbitkan.</td></tr>
          <?php else:
            foreach ($all_komp as $km) {
              $kPlg = $pelanggan_map[$km['customer_id']] ?? null;
              $kWa = $kPlg ? clean_wa($kPlg['no_wa']) : '';
              $kValid = is_wa_valid($kWa);
              $kChat = "Halo Kak " . ($kPlg['nama_panggilan'] ?? 'Pelanggan') . ", salam dari Banoe Laundry Express Jogja. Kami ingin menginfokan bahwa Kakak memiliki kompensasi voucher pemulihan layanan: 🎁 {$km['jenis_kompensasi']} (Kode: {$km['kode_voucher']}). Silakan tunjukkan/sebutkan kode ini pada pesanan berikutnya ya Kak 🙏";
              ?>
              <tr>
                <td style="color:#64748b; font-size:12.5px;"><?= $km['waktu_diberikan'] ?></td>
                <td><span class="badge <?= $km['ref_type'] == 'Keluhan' ? 'badge-warning' : 'badge-info' ?>"><?= $km['ref_type'] ?></span></td>
                <td><span class="code-pill"><?= $km['ref_id'] ?></span></td>
                <td><b><?= e($kPlg['nama_panggilan'] ?? $km['customer_id']) ?></b> <small style="color:#64748b;">(<?= $km['customer_id'] ?>)</small></td>
                <td><span class="badge badge-success" style="font-weight:600;"><?= e($km['jenis_kompensasi']) ?></span></td>
                <td><span class="code-pill" style="font-weight:700; color:#047857; background:#dcfce7;"><?= e($km['kode_voucher']) ?></span></td>
                <td><span class="badge badge-neutral"><?= e($km['status_klaim']) ?></span></td>
                <td>
                  <?php if ($kValid): ?>
                    <div style="display:flex; gap:6px;">
                      <a href="<?= e(wa_link($kWa, $kChat)) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success" style="font-size:11px; padding:2px 8px;">
                        📲 WA
                      </a>
                      <button type="button" class="btn btn-sm btn-secondary" style="font-size:11px; padding:2px 8px;" onclick="bukaModalWA('<?= e($kPlg['nama_panggilan']) ?>', '<?= e(mask($kWa)) ?>', '<?= e(addslashes($kChat)) ?>', '<?= e($kWa) ?>')">
                        💬 Tinjau
                      </button>
                    </div>
                  <?php else: ?>
                    <span style="color:#94a3b8; font-size:12px;">-</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<!-- ==========================================
     TAB 5: TEMPLATE & LOG RESPONS (WO1 - PRD 5.1)
     ========================================== -->
<?php elseif ($p == 'respons'): 
  $T = [
    ['/halo', 'Pesan sambutan', 'Halo Kak, terima kasih sudah menghubungi Banoe Laundry Express Jogja. Mohon info nomor order ya, kami balas maksimal 15 menit.'],
    ['/status', 'Cek status', 'Baik Kak, kami cek dulu pesanan dengan nomor order tersebut. Mohon ditunggu sebentar.'],
    ['/siap', 'Siap diambil', 'Cucian dengan nomor order [ORDER] sudah selesai dan siap diambil.'],
    ['/telat', 'Maaf terlambat', 'Mohon maaf atas keterlambatannya Kak. Pesanan [ORDER] kami prioritaskan, estimasi baru [JAM].'],
    ['/kompensasi', 'Kompensasi Keterlambatan', 'Mohon maaf atas kendala/keterlambatan pesanan [ORDER] Kak. Sebagai bentuk tanggung jawab Banoe Laundry, kami prioritaskan cucian Kakak dan kami berikan [KOMPENSASI] dengan kode voucher: [KODE] untuk cucian selanjutnya.'],
    ['/keluhan', 'Terima keluhan', 'Keluhan sudah kami catat dengan Ticket ID [TICKET]. Mohon kirim nomor order lewat pesan pribadi.'],
    ['/selesai', 'Keluhan selesai', 'Keluhan Ticket ID [TICKET] sudah kami selesaikan. Terima kasih atas masukannya.']
  ];
  $rows = q("SELECT * FROM respons ORDER BY id DESC"); 
  ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <span>Template Balasan & Log Respons</span>
        <span class="page-badge">Strategi WO1 &bull; Target &le; <?= TARGET_MENIT ?> Menit</span>
      </h1>
      <p class="page-desc">Standarisasi SOP balasan cepat dan monitoring audit response time pelanggan.</p>
    </div>
    <div style="background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:10px 18px; display:flex; align-items:center; gap:14px; box-shadow:0 2px 8px rgba(0,0,0,0.03);">
      <div>
        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.04em; color:#64748b; font-weight:600;">Rata-rata Respons</div>
        <div style="font-size:20px; font-weight:700; color:#1e1b4b;">
          <?= $avg_respons ?> <span style="font-size:13px; font-weight:500; color:#64748b;">menit</span>
        </div>
      </div>
      <span class="badge <?= $avg_respons <= TARGET_MENIT ? 'badge-success' : 'badge-warning' ?>">
        <?= $avg_respons <= TARGET_MENIT ? '✓ Sesuai Target' : '⚠️ Melebihi Target' ?>
      </span>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
        <span>Template Cepat Balasan Pelanggan</span>
      </div>
      <span class="badge badge-info"><?= count($T) ?> Template Standar</span>
    </div>
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th style="width: 130px;">Shortcut</th>
            <th style="width: 180px;">Judul Panduan</th>
            <th>Isi Template Balasan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($T as $t): ?>
            <tr>
              <td><span class="code-pill"><?= $t[0] ?></span></td>
              <td><b><?= e($t[1]) ?></b></td>
              <td style="color:#475569;"><?= e($t[2]) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card form-card">
    <div class="form-title">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
      <span>Pencatatan Kecepatan Respons (Live)</span>
    </div>
    <form method="post" class="form-row">
      <input type="hidden" name="a" value="add_log">
      <select name="kanal" class="select-control"><?= opt($KANAL) ?></select>
      <select name="cid" class="select-control"><?= opt($cust) ?></select>
      <label style="display:flex; flex-direction:column; gap:4px; color:#64748b; font-size:12px;">Waktu pesan masuk (opsional)
        <input type="datetime-local" name="jam_masuk" class="input-control">
      </label>
      <button class="btn btn-primary">⚡ Catat Pesan Masuk</button>
    </form>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>#ID</th>
            <th>Kanal</th>
            <th>ID Pelanggan</th>
            <th>Jam Masuk</th>
            <th>Jam Dibalas</th>
            <th>Durasi</th>
            <th>Target (&le; <?= TARGET_MENIT ?>m)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="7" style="text-align:center; padding:32px; color:#94a3b8;">Belum ada log pesan.</td></tr>
          <?php else:
            foreach ($rows as $r) {
              $mn = $r['jam_dibalas'] ? round((strtotime($r['jam_dibalas']) - strtotime($r['jam_masuk'])) / 60, 1) : null;
              $isOnTarget = ($mn !== null && $mn <= TARGET_MENIT);
              ?>
              <tr>
                <td><span class="code-pill">#<?= $r['id'] ?></span></td>
                <td><span class="badge badge-info"><?=$r['kanal'] ?></span></td>
                <td><span class="badge badge-neutral"><?= $r['customer_id'] ?></span></td>
                <td style="color:#64748b;"><?= date('d M Y, H:i:s', strtotime($r['jam_masuk'])) ?></td>
                <td>
                  <?php if ($r['jam_dibalas']): ?>
                    <span style="color:#059669; font-weight:600;"><?= date('d M Y, H:i:s', strtotime($r['jam_dibalas'])) ?></span>
                  <?php else: ?>
                    <form method="post">
                      <input type="hidden" name="a" value="reply_log">
                      <input type="hidden" name="id" value="<?= $r['id'] ?>">
                      <label style="display:flex; flex-direction:column; gap:3px; color:#64748b; font-size:11px;">Waktu dibalas (opsional)
                        <input type="datetime-local" name="jam_dibalas" class="input-control" style="min-width:180px;">
                      </label>
                      <button class="btn btn-sm btn-primary">✓ Simpan Balasan</button>
                    </form>
                  <?php endif; ?>
                </td>
                <td>
                  <?= $mn !== null ? '<b>' . $mn . '</b> menit' : '<span class="badge badge-warning">Menunggu...</span>' ?>
                </td>
                <td>
                  <?php if ($mn === null): ?>
                    <span style="color:#94a3b8;">-</span>
                  <?php elseif ($isOnTarget): ?>
                    <span class="badge badge-success">✓ Tercapai</span>
                  <?php else: ?>
                    <span class="badge badge-danger">✕ Lewat</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<!-- ==========================================
     TAB 6: STATUS PESANAN (WT1 - PRD 5.1)
     ========================================== -->
<?php else: ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <span>Status Pesanan & Estimasi Selesai</span>
        <span class="page-badge">Strategi WT1</span>
      </h1>
      <p class="page-desc">Pelacakan antrean cucian dan monitoring ketepatan waktu penyelesaian pesanan.</p>
    </div>
  </div>

  <?php 
  $kompOid = $_GET['oid'] ?? '';
  $kompPesRow = null;
  if ($kompOid) {
    $rP = q("SELECT * FROM pesanan WHERE order_id = ?", [$kompOid]);
    if (!empty($rP)) $kompPesRow = $rP[0];
  }
  if ($msg == 'pes_komp_added' && $kompPesRow && ($kompPesRow['kompensasi'] ?? '-') !== '-'):
    $pCust = $pelanggan_map[$kompPesRow['customer_id']] ?? null;
    $pWaClean = $pCust ? clean_wa($pCust['no_wa']) : '';
    $pWaValid = is_wa_valid($pWaClean);
    $pCode = 'KOMP-' . preg_replace('/[^A-Za-z0-9]/', '', $kompOid);
    $pMsg = "Halo Kak " . ($pCust['nama_panggilan'] ?? 'Pelanggan') . ", salam dari Banoe Laundry Express Jogja. Mohon maaf sebesar-besarnya cucian nomor order {$kompOid} mengalami keterlambatan dari estimasi waktu pengerjaan. Cucian Kakak kami prioritaskan. Sebagai bentuk tanggung jawab atas ketidaknyamanan ini, kami berikan Kompensasi: 🎁 {$kompPesRow['kompensasi']} (Kode Voucher: {$pCode}) untuk cucian selanjutnya. Terima kasih atas pengertiannya Kak 🙏";
    $pWaLink = $pWaValid ? wa_link($pWaClean, $pMsg) : '';
  ?>
    <div class="card" style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 2px solid #22c55e; margin-bottom: 24px; padding: 20px; box-shadow: 0 4px 14px rgba(34, 197, 94, 0.15); border-radius: 16px;">
      <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;">
        <div style="display:flex; align-items:center; gap:14px;">
          <div style="width:48px; height:48px; border-radius:50%; background:#16a34a; color:#fff; display:flex; align-items:center; justify-content:center; font-size:24px; flex-shrink:0; box-shadow:0 2px 8px rgba(22,163,74,0.3);">
            🎁
          </div>
          <div>
            <div style="font-weight:700; font-size:16px; color:#14532d; display:flex; align-items:center; gap:8px;">
              <span>Kompensasi Keterlambatan Berhasil Diterbitkan!</span>
              <span class="badge badge-success"><?= e($pCode) ?></span>
            </div>
            <div style="font-size:13.5px; color:#166534; margin-top:4px;">
              Pesanan: <b><?= e($kompOid) ?></b> &bull; Pelanggan: <b><?= e($pCust['nama_panggilan'] ?? $kompPesRow['customer_id']) ?></b> &bull; Bentuk: <b><?= e($kompPesRow['kompensasi']) ?></b>
            </div>
          </div>
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <?php if ($pWaValid): ?>
            <a href="<?= e($pWaLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success" style="background:#16a34a; border-color:#16a34a; font-weight:600; padding:9px 18px; font-size:13.5px; display:inline-flex; align-items:center; gap:6px;">
              <span>📲 Kirim Kompensasi via WhatsApp</span>
            </a>
            <button type="button" class="btn btn-secondary" onclick="bukaModalWA('<?= e($pCust['nama_panggilan']) ?>', '<?= e(mask($pWaClean)) ?>', '<?= e(addslashes($pMsg)) ?>', '<?= e($pWaClean) ?>')">
              <span>💬 Tinjau Pesan</span>
            </button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="info-banner">
    <span style="font-size: 18px;">⏱</span>
    <span><b>Standar Estimasi Selesai:</b> Layanan Reguler = 2 hari pengerjaan, Layanan Express = 1 hari pengerjaan.</span>
  </div>

  <div class="card form-card">
    <div class="form-title">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
      <span>Tambah Pesanan Baru</span>
    </div>
    <form method="post" class="form-row">
      <input type="hidden" name="a" value="add_pes">
      <select name="cid" class="select-control"><?= opt($cust) ?></select>
      <select name="layanan" class="select-control"><?= opt(['Reguler', 'Express']) ?></select>
      <div style="display:flex; align-items:center; gap:6px;">
        <input name="berat" class="input-control" type="number" step="0.5" min="0.5" value="3" required style="width: 100px;">
        <span style="font-weight:600; color:#64748b;">kg</span>
      </div>
      <button class="btn btn-primary">+ Tambah Pesanan</button>
    </form>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="modern-table">
        <thead>
          <tr>
            <th>Order ID</th>
            <th>ID Pelanggan</th>
            <th>Layanan</th>
            <th>Berat</th>
            <th>Tgl Masuk</th>
            <th>Estimasi Selesai</th>
            <th>Tgl Selesai</th>
            <th>Ketepatan Waktu</th>
            <th>Status Pengerjaan</th>
            <th>Kompensasi Keterlambatan</th>
          </tr>
        </thead>
        <tbody>
          <?php 
          $orders = q("SELECT * FROM pesanan ORDER BY tgl_masuk DESC,order_id DESC");
          if (empty($orders)): ?>
            <tr><td colspan="10" style="text-align:center; padding:32px; color:#94a3b8;">Belum ada data pesanan.</td></tr>
          <?php else:
            foreach ($orders as $r) {
              $est = date('Y-m-d', strtotime($r['tgl_masuk'] . ' +' . ($r['layanan'] == 'Express' ? 1 : 2) . ' days'));
              $open = !in_array($r['status'], ['Siap diambil', 'Diambil']);
              $tm = $open ? (date('Y-m-d') > $est ? 'TERLAMBAT' : '') : ($r['tgl_selesai'] <= $est ? 'Tepat waktu' : 'Terlambat');
              ?>
              <tr class="<?= $tm == 'TERLAMBAT' ? 'row-warning' : '' ?>">
                <td><span class="code-pill"><?= $r['order_id'] ?></span></td>
                <td><span class="badge badge-neutral"><?= $r['customer_id'] ?></span></td>
                <td>
                  <span class="badge <?= $r['layanan'] == 'Express' ? 'badge-warning' : 'badge-info' ?>">
                    <?= $r['layanan'] == 'Express' ? '⚡ Express' : '🧺 Reguler' ?>
                  </span>
                </td>
                <td><b><?= $r['berat'] ?></b> kg</td>
                <td style="color:#64748b;"><?= $r['tgl_masuk'] ?></td>
                <td><b><?= $est ?></b></td>
                <td><?= $r['tgl_selesai'] ?: '<span style="color:#94a3b8;">Dalam proses</span>' ?></td>
                <td>
                  <?php if ($tm == 'TERLAMBAT'): ?>
                    <span class="badge badge-danger">⚠️ TERLAMBAT</span>
                  <?php elseif ($tm == 'Tepat waktu'): ?>
                    <span class="badge badge-success">✓ Tepat Waktu</span>
                  <?php elseif ($tm == 'Terlambat'): ?>
                    <span class="badge badge-warning">Melebihi Estimasi</span>
                  <?php else: ?>
                    <span class="badge badge-info">⏱ On Track</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" style="display:flex; align-items:center; gap:6px;">
                    <input type="hidden" name="a" value="set_pes">
                    <input type="hidden" name="id" value="<?= $r['order_id'] ?>">
                    <select name="status" class="select-control btn-sm"><?= opt($STP, $r['status']) ?></select>
                    <button class="btn btn-sm btn-secondary">Simpan</button>
                  </form>
                </td>
                <td>
                  <?php 
                  $oKomp = $r['kompensasi'] ?? '-';
                  $hasOKomp = ($oKomp !== '-' && $oKomp !== '');
                  $oCust = $pelanggan_map[$r['customer_id']] ?? null;
                  $oWaClean = $oCust ? clean_wa($oCust['no_wa']) : '';
                  $oWaValid = is_wa_valid($oWaClean);
                  $oVoucher = 'KOMP-' . preg_replace('/[^A-Za-z0-9]/', '', $r['order_id']);
                  $oMsg = "Halo Kak " . ($oCust['nama_panggilan'] ?? 'Pelanggan') . ", salam dari Banoe Laundry Express Jogja. Mohon maaf sebesar-besarnya cucian nomor order {$r['order_id']} mengalami keterlambatan dari estimasi waktu pengerjaan. Cucian Kakak kami prioritaskan. Sebagai bentuk kompensasi layanan, kami berikan: 🎁 {$oKomp} (Kode Voucher: {$oVoucher}) untuk cucian selanjutnya. Terima kasih atas kesabarannya ya Kak 🙏";
                  ?>
                  <?php if ($hasOKomp): ?>
                    <span class="badge badge-success" style="font-weight:600;"><?= e($oKomp) ?></span>
                    <div style="font-size:11px; color:#64748b; font-family:monospace; margin-top:2px;">Kode: <b><?= $oVoucher ?></b></div>
                    <?php if ($oWaValid): ?>
                      <div style="display:flex; gap:4px; margin-top:4px;">
                        <a href="<?= e(wa_link($oWaClean, $oMsg)) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success" style="font-size:11px; padding:2px 8px;">
                          📲 WA
                        </a>
                        <button type="button" class="btn btn-sm btn-secondary" style="font-size:11px; padding:2px 8px;" onclick="bukaModalWA('<?= e($oCust['nama_panggilan']) ?>', '<?= e(mask($oWaClean)) ?>', '<?= e(addslashes($oMsg)) ?>', '<?= e($oWaClean) ?>')">
                          💬 Tinjau
                        </button>
                      </div>
                    <?php endif; ?>
                  <?php elseif ($tm == 'TERLAMBAT' || $tm == 'Terlambat'): ?>
                    <button type="button" class="btn btn-sm btn-warning" style="font-size:11.5px; padding:3px 8px;" onclick="bukaModalKompensasiPesanan('<?= $r['order_id'] ?>', '<?= $r['customer_id'] ?>', '<?= e($oCust['nama_panggilan'] ?? $r['customer_id']) ?>')">
                      🎁 Beri Kompensasi
                    </button>
                  <?php else: ?>
                    <span style="color:#94a3b8; font-size:12px;">-</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php } ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

</main>

<!-- ==========================================
     MODAL PREVIEW WHATSAPP CHAT (GAMBAR 12.4)
     ========================================== -->
<div id="modalWA" class="modal-overlay" onclick="if(event.target==this)tutupModalWA()">
  <div class="modal-box" style="max-width: 480px; overflow:hidden; border-radius:20px;">
    <!-- WA Header -->
    <div style="background:#075e54; color:#fff; padding:12px 16px; display:flex; align-items:center; justify-content:space-between;">
      <div style="display:flex; align-items:center; gap:12px;">
        <div style="width:38px; height:38px; border-radius:50%; background:#128c7e; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:16px;">
          <span id="waAvatar">R</span>
        </div>
        <div>
          <div id="waName" style="font-weight:700; font-size:15px;">Pelanggan</div>
          <div style="font-size:11px; opacity:0.85;">online &bull; Banoe Laundry Express</div>
        </div>
      </div>
      <button onclick="tutupModalWA()" style="background:transparent; border:none; color:#fff; font-size:22px; cursor:pointer;">&times;</button>
    </div>

    <!-- WA Chat Body (Simulasi Tampilan WhatsApp) -->
    <div style="background:#e5ddd5; padding:20px 16px; min-height:280px; display:flex; flex-direction:column; justify-content:flex-end;">
      <div style="align-self:center; background:rgba(255,255,255,0.85); padding:4px 10px; border-radius:8px; font-size:11px; color:#555; margin-bottom:14px; box-shadow:0 1px 2px rgba(0,0,0,0.1);">
        Hari Ini
      </div>
      <div style="align-self:flex-end; background:#dcf8c6; padding:12px 14px; border-radius:12px 0 12px 12px; max-width:85%; box-shadow:0 1px 2px rgba(0,0,0,0.15); font-size:13px; color:#111; line-height:1.5;">
        <span id="waMsgText">Halo Kak, terima kasih sudah menjadi pelanggan setia Banoe Laundry Express Jogja...</span>
        <div style="text-align:right; font-size:10px; color:#777; margin-top:6px; display:flex; align-items:center; justify-content:flex-end; gap:4px;">
          <span><?= date('H:i') ?></span>
          <span style="color:#34b7f1; font-weight:bold;">✓✓</span>
        </div>
      </div>
    </div>

    <!-- WA Footer -->
    <div style="background:#f0f0f0; padding:12px 16px; display:flex; align-items:center; justify-content:space-between; border-top:1px solid #ddd; gap:8px; flex-wrap:wrap;">
      <div style="font-size:12px; color:#666;">Pesan otomatis WhatsApp Banoe Laundry</div>
      <div style="display:flex; gap:8px;">
        <a id="waModalBtn" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success" style="display:none;">
          📲 Buka wa.me
        </a>
        <button onclick="tutupModalWA()" class="btn btn-sm btn-secondary">Tutup Preview</button>
      </div>
    </div>
  </div>
</div>

<!-- ==========================================
     MODAL PREVIEW EMAIL MASUK PIC (GAMBAR 12.5)
     ========================================== -->
<div id="modalEmail" class="modal-overlay" onclick="if(event.target==this)tutupModalEmail()">
  <div class="modal-box" style="max-width: 600px; border-radius:20px; overflow:hidden;">
    <div style="background:#1e1b4b; color:#fff; padding:16px 20px; display:flex; align-items:center; justify-content:space-between;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="font-size:20px;">✉️</span>
        <div>
          <div style="font-weight:700; font-size:15px;">Inbox Webmail PIC - Banoe Laundry</div>
          <div style="font-size:11px; opacity:0.8;">Simulasi Notifikasi Email Pengingat SLA (PRD 5.2.C)</div>
        </div>
      </div>
      <button onclick="tutupModalEmail()" style="background:transparent; border:none; color:#fff; font-size:22px; cursor:pointer;">&times;</button>
    </div>

    <div style="padding:22px; background:#ffffff;">
      <div style="border-bottom:1px solid #e2e8f0; padding-bottom:14px; margin-bottom:16px;">
        <div style="font-size:16px; font-weight:700; color:#0f172a; margin-bottom:6px;" id="emailSubject">
          [URGENT SLA] Peringatan Tiket Keluhan #BLT-0002 Melewati 8 Jam
        </div>
        <div style="display:flex; justify-content:space-between; font-size:12px; color:#64748b; flex-wrap:wrap; gap:6px;">
          <div>
            <b>Dari:</b> SLA Monitor &lt;noreply@banoelaundry.com&gt;<br>
            <b>Kepada:</b> <span id="emailTo">embun@banoelaundry.com</span>
          </div>
          <div id="emailTime" style="color:#94a3b8;"><?= date('d M Y, H:i') ?></div>
        </div>
      </div>

      <!-- Email Content Box -->
      <div style="background:#fef2f2; border:1.5px solid #fecaca; border-radius:12px; padding:16px; margin-bottom:16px;">
        <div style="font-weight:700; color:#991b1b; font-size:14px; margin-bottom:6px; display:flex; align-items:center; gap:6px;">
          <span>🚨</span> <span>PERINGATAN ESKALASI SLA 8 JAM</span>
        </div>
        <div style="font-size:13px; color:#7f1d1d; line-height:1.6;" id="emailBodyText">
          Tiket keluhan pelanggan telah berjalan lebih dari 8 jam dan belum berstatus CLOSED. Mohon PIC yang bertugas segera menghubungi pelanggan dan menyelesaikan penanganan keluhan.
        </div>
      </div>

      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; font-size:12.5px; color:#334155; line-height:1.7;">
        <div><b>Ticket ID:</b> <span id="emailTicketId" class="code-pill">BLT-0002</span></div>
        <div><b>PIC Ditugaskan:</b> <span id="emailPicName">Embun</span></div>
        <div><b>Batas SLA Operasional:</b> 8 Jam Sejak Waktu Masuk</div>
        <div><b>Tindakan:</b> Hubungi pelanggan via WhatsApp / Telepon & perbarui status di menu CRM.</div>
      </div>
    </div>

    <div style="background:#f8fafc; padding:14px 20px; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
      <small style="color:#64748b;">Dapat di-screenshot untuk bukti Gambar 12.5 Worksheet P12</small>
      <button onclick="tutupModalEmail()" class="btn btn-sm btn-primary">Tutup Tampilan Email</button>
    </div>
  </div>
</div>

<!-- ==========================================
     MODAL TERBITKAN KOMPENSASI PESANAN (WT1)
     ========================================== -->
<div id="modalKompensasiPesanan" class="modal-overlay" onclick="if(event.target==this)tutupModalKompensasiPesanan()">
  <div class="modal-box" style="max-width: 480px; border-radius:18px; overflow:hidden;">
    <div style="background:linear-gradient(135deg, #1e1b4b 0%, #312e81 100%); color:#fff; padding:16px 20px; display:flex; align-items:center; justify-content:space-between;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="font-size:22px;">🎁</span>
        <div>
          <div style="font-weight:700; font-size:15px;">Terbitkan Kompensasi Keterlambatan</div>
          <div style="font-size:11.5px; opacity:0.85;">Service Recovery Pesanan Terlambat (WT1)</div>
        </div>
      </div>
      <button onclick="tutupModalKompensasiPesanan()" style="background:transparent; border:none; color:#fff; font-size:22px; cursor:pointer;">&times;</button>
    </div>
    <form method="post" style="padding:22px;">
      <input type="hidden" name="a" value="beri_kompensasi_pesanan">
      <input type="hidden" name="order_id" id="kompPesananOrderId">
      <input type="hidden" name="customer_id" id="kompPesananCustomerId">
      
      <div style="margin-bottom:14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; font-size:13px;">
        <div><b>Order ID:</b> <span id="kompPesananOrderLabel" class="code-pill">ORD-0016</span></div>
        <div style="margin-top:4px;"><b>Pelanggan:</b> <span id="kompPesananCustomerLabel">Bima</span></div>
      </div>
      
      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:12.5px; font-weight:600; color:#334155; margin-bottom:6px;">Pilih Bentuk Kompensasi:</label>
        <select name="jenis_kompensasi" class="select-control" style="width:100%;" required>
          <?php foreach ($KOMP_OPTIONS as $kVal => $kLabel): ?>
            <option value="<?= e($kVal) ?>"><?= e($kLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="margin-bottom:16px;">
        <label style="display:block; font-size:12.5px; font-weight:600; color:#334155; margin-bottom:6px;">Catatan Tambahan (Opsional):</label>
        <input name="catatan" class="input-control" placeholder="Contoh: Keterlambatan akibat kendala mesin/hujan" style="width:100%;">
      </div>

      <div style="display:flex; justify-content:flex-end; gap:8px;">
        <button type="button" onclick="tutupModalKompensasiPesanan()" class="btn btn-secondary">Batal</button>
        <button type="submit" class="btn btn-primary">🎁 Terbitkan & Buat Kode Voucher</button>
      </div>
    </form>
  </div>
</div>

<script>
function bukaModalWA(nama, wa, pesan, rawNum) {
  document.getElementById('waAvatar').innerText = (nama && nama.length > 0) ? nama.charAt(0).toUpperCase() : 'P';
  document.getElementById('waName').innerText = nama + (wa ? ' (' + wa + ')' : '');
  document.getElementById('waMsgText').innerText = pesan;
  var btn = document.getElementById('waModalBtn');
  if (btn) {
    if (rawNum) {
      btn.href = 'https://wa.me/' + rawNum + '?text=' + encodeURIComponent(pesan);
      btn.style.display = 'inline-flex';
    } else {
      btn.style.display = 'none';
    }
  }
  document.getElementById('modalWA').classList.add('active');
}
function tutupModalWA() {
  document.getElementById('modalWA').classList.remove('active');
}
function bukaModalEmail(tid, pic, email, waktu, pesan) {
  document.getElementById('emailTicketId').innerText = tid;
  document.getElementById('emailSubject').innerText = '[URGENT SLA] Peringatan Tiket Keluhan #' + tid + ' Melewati Batas 8 Jam';
  document.getElementById('emailTo').innerText = pic + ' <' + email + '>';
  document.getElementById('emailPicName').innerText = pic;
  document.getElementById('emailTime').innerText = waktu;
  document.getElementById('emailBodyText').innerText = pesan;
  document.getElementById('modalEmail').classList.add('active');
}
function tutupModalEmail() {
  document.getElementById('modalEmail').classList.remove('active');
}
function bukaModalKompensasiPesanan(oid, cid, cnama) {
  document.getElementById('kompPesananOrderId').value = oid;
  document.getElementById('kompPesananCustomerId').value = cid;
  document.getElementById('kompPesananOrderLabel').innerText = oid;
  document.getElementById('kompPesananCustomerLabel').innerText = cnama + ' (' + cid + ')';
  document.getElementById('modalKompensasiPesanan').classList.add('active');
}
function tutupModalKompensasiPesanan() {
  document.getElementById('modalKompensasiPesanan').classList.remove('active');
}
</script>

</body>
</html>

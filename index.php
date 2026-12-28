<?php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Jakarta');

$cfg = [
  'host' => getenv('DB_HOST') ?: 'localhost',
  'name' => getenv('DB_NAME') ?: 'note_task',
  'user' => getenv('DB_USER') ?: 'root',
  'pass' => getenv('DB_PASS') ?: '',
];
$dsn = "mysql:host={$cfg['host']};dbname={$cfg['name']};charset=utf8mb4";
try {
  $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  echo '<h2>Database belum terhubung</h2><p>Buat database MySQL, lalu isi DB_HOST, DB_NAME, DB_USER, DB_PASS pada konfigurasi hosting.</p>';
  exit;
}
$pdo->exec("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, role VARCHAR(20) NOT NULL UNIQUE, display_name VARCHAR(80) NOT NULL, password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS entries (id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, kind ENUM('income','expense','fund') NOT NULL, category VARCHAR(80) NOT NULL, amount BIGINT NOT NULL, note VARCHAR(255) DEFAULT '', fund_type VARCHAR(20) DEFAULT NULL, entry_date DATE NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(user_id,entry_date), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS tasks (id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(180) NOT NULL, details TEXT, due_at DATETIME DEFAULT NULL, priority ENUM('low','medium','high') DEFAULT 'medium', done TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(user_id,due_at), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE IF NOT EXISTS reminders (id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(180) NOT NULL, remind_at DATETIME NOT NULL, notified TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(user_id,remind_at), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function rupiah($n): string { return 'Rp'.number_format((float)$n, 0, ',', '.'); }
function go(): never { header('Location: index.php'); exit; }
function me(): ?array { return $_SESSION['user'] ?? null; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24)); return $_SESSION['csrf']; }
function check_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Permintaan tidak valid. Muat ulang halaman.'); } }

$count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  if ($action === 'setup' && $count === 0) {
    $husband = trim($_POST['husband'] ?? 'Suami');
    $wife = trim($_POST['wife'] ?? 'Istri');
    $p1 = $_POST['pass_h'] ?? ''; $p2 = $_POST['pass_w'] ?? '';
    if (strlen($p1) < 8 || strlen($p2) < 8) $error = 'Password masing-masing minimal 8 karakter.';
    else {
      $s = $pdo->prepare("INSERT INTO users(role,display_name,password_hash) VALUES(?,?,?)");
      $s->execute(['husband', $husband, password_hash($p1, PASSWORD_DEFAULT)]);
      $s->execute(['wife', $wife, password_hash($p2, PASSWORD_DEFAULT)]);
      $count = 2; $success = 'Dua akun berhasil dibuat. Silakan masuk.';
    }
  } elseif ($action === 'login') {
    $role = $_POST['role'] ?? '';
    $s = $pdo->prepare("SELECT * FROM users WHERE role=?"); $s->execute([$role]); $u = $s->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) { session_regenerate_id(true); $_SESSION['user'] = ['id'=>$u['id'],'role'=>$u['role'],'name'=>$u['display_name']]; go(); }
    $error = 'Akun atau password tidak cocok.';
  } elseif (me()) {
    check_csrf(); $uid = (int)me()['id'];
    if ($action === 'logout') { session_destroy(); go(); }
    if ($action === 'entry') {
      $amount = (int)($_POST['amount'] ?? 0);
      if ($amount > 0) {
        $kind = $_POST['kind'] ?? 'expense';
        $fund = $kind === 'fund' ? ($_POST['fund_type'] ?? 'emergency') : null;
        $category = $kind === 'fund' ? ($fund === 'charity' ? 'Dana sedekah' : 'Dana darurat') : trim($_POST['category'] ?? 'Lainnya');
        $s=$pdo->prepare("INSERT INTO entries(user_id,kind,category,amount,note,fund_type,entry_date) VALUES(?,?,?,?,?,?,?)");
        $s->execute([$uid,$kind,$category,$amount,trim($_POST['note'] ?? ''),$fund,$_POST['entry_date'] ?? date('Y-m-d')]);
      }
    } elseif ($action === 'task') {
      $s=$pdo->prepare("INSERT INTO tasks(user_id,title,details,due_at,priority) VALUES(?,?,?,?,?)");
      $s->execute([$uid,trim($_POST['title'] ?? ''),trim($_POST['details'] ?? ''),($_POST['due_at'] ?? '') ?: null,$_POST['priority'] ?? 'medium']);
    } elseif ($action === 'reminder') {
      $s=$pdo->prepare("INSERT INTO reminders(user_id,title,remind_at) VALUES(?,?,?)");
      $s->execute([$uid,trim($_POST['title'] ?? ''),str_replace('T',' ',$_POST['remind_at'] ?? '').':00']);
    } elseif ($action === 'toggle_task') {
      $s=$pdo->prepare("UPDATE tasks SET done=1-done WHERE id=? AND user_id=?"); $s->execute([(int)$_POST['id'],$uid]);
    } elseif ($action === 'delete_entry') {
      $s=$pdo->prepare("DELETE FROM entries WHERE id=? AND user_id=?"); $s->execute([(int)$_POST['id'],$uid]);
    } elseif ($action === 'delete_task') {
      $s=$pdo->prepare("DELETE FROM tasks WHERE id=? AND user_id=?"); $s->execute([(int)$_POST['id'],$uid]);
    } elseif ($action === 'delete_reminder') {
      $s=$pdo->prepare("DELETE FROM reminders WHERE id=? AND user_id=?"); $s->execute([(int)$_POST['id'],$uid]);
    }
    go();
  }
}
$user = me();
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#172b4d"><title>RuangKita — Keuangan & Rencana</title><link rel="manifest" href="manifest.json"><style>
:root{--navy:#172b4d;--blue:#315b91;--bg:#f4f6fa;--ink:#1d2939;--muted:#667085;--line:#e7ebf1;--green:#16845b;--red:#c44b54}*{box-sizing:border-box}body{margin:0;background:var(--bg);font:15px system-ui,-apple-system,Segoe UI,sans-serif;color:var(--ink)}button,input,select,textarea{font:inherit}button{cursor:pointer}.wrap{max-width:1160px;margin:auto;padding:22px}.top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:22px}.brand{font-weight:800;font-size:21px;color:var(--navy)}.sub{color:var(--muted);font-size:13px}.who{background:#e8eef7;color:var(--navy);padding:8px 12px;border-radius:20px;font-weight:650}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}.card{background:white;border:1px solid var(--line);border-radius:16px;padding:18px;box-shadow:0 4px 18px #172b4d08}.metric{font-size:24px;font-weight:800;margin-top:8px}.green{color:var(--green)}.red{color:var(--red)}.layout{display:grid;grid-template-columns:1.1fr .9fr;gap:16px;margin-top:16px}.section{font-size:17px;font-weight:750;margin:0 0 14px}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0}.tab{border:1px solid var(--line);background:white;border-radius:10px;padding:9px 13px;color:var(--muted)}.tab.active{background:var(--navy);color:white}.formgrid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.field{display:flex;flex-direction:column;gap:6px;margin-bottom:10px}.field label{font-size:12px;color:var(--muted);font-weight:650}.field input,.field select,.field textarea{width:100%;border:1px solid #d9e0e9;border-radius:10px;padding:11px;background:white;color:var(--ink)}.btn{background:var(--navy);border:0;border-radius:10px;padding:11px 15px;color:white;font-weight:700}.btn.light{background:#edf2f8;color:var(--navy)}.rowitem{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid var(--line)}.rowitem:last-child{border:0}.small{font-size:12px;color:var(--muted)}.amount{font-weight:750;white-space:nowrap}.pill{font-size:11px;border-radius:20px;padding:4px 8px;background:#edf2f8;color:var(--blue)}.empty{color:var(--muted);padding:18px 0;text-align:center}.auth{max-width:460px;margin:7vh auto}.auth .card{padding:26px}.notice{padding:10px 12px;border-radius:10px;background:#e8f6ef;color:#176b4d;margin-bottom:12px}.error{background:#fff0f0;color:#a12c36}.actions{display:flex;gap:6px;align-items:center}.iconbtn{border:0;background:#f1f3f6;border-radius:8px;padding:6px 9px;color:#475467}.done{text-decoration:line-through;color:#98a2b3}@media(max-width:800px){.grid{grid-template-columns:repeat(2,1fr)}.layout{grid-template-columns:1fr}.wrap{padding:14px}}@media(max-width:430px){.formgrid{grid-template-columns:1fr}.metric{font-size:20px}}
</style></head><body>
<?php if (!$count): ?><div class="wrap auth"><div class="card"><div class="brand">RuangKita</div><p class="sub">Buat dua akun pribadi. Data suami dan istri akan disimpan terpisah.</p><?php if (!empty($error)):?><div class="notice error"><?=h($error)?></div><?php endif?><form method="post"><input type="hidden" name="action" value="setup"><div class="field"><label>Nama suami</label><input name="husband" value="Suami" required></div><div class="field"><label>Password suami (min. 8 karakter)</label><input type="password" name="pass_h" minlength="8" required></div><div class="field"><label>Nama istri</label><input name="wife" value="Istri" required></div><div class="field"><label>Password istri (min. 8 karakter)</label><input type="password" name="pass_w" minlength="8" required></div><button class="btn">Buat akun</button></form></div></div>
<?php elseif (!$user): ?><div class="wrap auth"><div class="card"><div class="brand">RuangKita</div><p class="sub">Masuk ke ruang pribadi Anda.</p><?php if (!empty($error)):?><div class="notice error"><?=h($error)?></div><?php endif?><form method="post"><input type="hidden" name="action" value="login"><div class="field"><label>Masuk sebagai</label><select name="role"><option value="husband">Suami</option><option value="wife">Istri</option></select></div><div class="field"><label>Password</label><input type="password" name="password" required></div><button class="btn">Masuk</button></form></div></div>
<?php else:
$uid=(int)$user['id']; $month=date('Y-m');
$q=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN kind='income' THEN amount ELSE 0 END),0) income,COALESCE(SUM(CASE WHEN kind='expense' THEN amount ELSE 0 END),0) expense,COALESCE(SUM(CASE WHEN fund_type='emergency' THEN amount ELSE 0 END),0) emergency,COALESCE(SUM(CASE WHEN fund_type='charity' THEN amount ELSE 0 END),0) charity FROM entries WHERE user_id=? AND DATE_FORMAT(entry_date,'%Y-%m')=?");$q->execute([$uid,$month]);$sum=$q->fetch();
$q=$pdo->prepare("SELECT * FROM entries WHERE user_id=? ORDER BY entry_date DESC,id DESC LIMIT 8");$q->execute([$uid]);$entries=$q->fetchAll();
$q=$pdo->prepare("SELECT * FROM tasks WHERE user_id=? ORDER BY done ASC, due_at IS NULL, due_at ASC LIMIT 12");$q->execute([$uid]);$tasks=$q->fetchAll();
$q=$pdo->prepare("SELECT * FROM reminders WHERE user_id=? AND remind_at>=DATE_SUB(NOW(),INTERVAL 1 DAY) ORDER BY remind_at ASC LIMIT 12");$q->execute([$uid]);$reminders=$q->fetchAll();
?><div class="wrap"><header class="top"><div><div class="brand">RuangKita</div><div class="sub">Atur uang, waktu, dan tujuan keluarga dengan lebih tenang.</div></div><div class="actions"><span class="who"><?=h($user['name'])?></span><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="logout"><button class="iconbtn">Keluar</button></form></div></header>
<div class="grid"><div class="card"><div class="sub">Pemasukan bulan ini</div><div class="metric green"><?=rupiah($sum['income'])?></div></div><div class="card"><div class="sub">Pengeluaran bulan ini</div><div class="metric red"><?=rupiah($sum['expense'])?></div></div><div class="card"><div class="sub">Dana darurat terkumpul*</div><div class="metric"><?=rupiah($sum['emergency'])?></div></div><div class="card"><div class="sub">Dana sedekah terkumpul*</div><div class="metric"><?=rupiah($sum['charity'])?></div></div></div>
<div class="tabs"><button class="tab active" data-tab="finance">Keuangan</button><button class="tab" data-tab="tasks">Planning & Task</button><button class="tab" data-tab="reminders">Pengingat</button></div>
<section id="finance" class="tabpane"><div class="layout"><div class="card"><h2 class="section">Tambah catatan keuangan</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="entry"><div class="formgrid"><div class="field"><label>Jenis</label><select name="kind" id="kind"><option value="expense">Pengeluaran</option><option value="income">Pemasukan</option><option value="fund">Alokasi dana</option></select></div><div class="field"><label>Jumlah (Rp)</label><input type="number" name="amount" min="1" required placeholder="50000"></div></div><div class="field" id="categoryField"><label>Kategori</label><select name="category"><option>Makanan</option><option>Transportasi</option><option>Belanja rumah</option><option>Tagihan</option><option>Kesehatan</option><option>Gaji</option><option>Usaha</option><option>Lainnya</option></select></div><div class="field" id="fundField" hidden><label>Tujuan alokasi</label><select name="fund_type"><option value="emergency">Dana darurat</option><option value="charity">Dana sedekah</option></select></div><div class="field"><label>Tanggal</label><input type="date" name="entry_date" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Catatan</label><input name="note" placeholder="Keterangan (opsional)"></div><button class="btn">Simpan catatan</button></form><p class="small">*Total alokasi dana yang dicatat. Pengambilan dana belum mengurangi saldo otomatis.</p></div><div class="card"><h2 class="section">Riwayat transaksi</h2><?php if(!$entries):?><div class="empty">Belum ada transaksi.</div><?php endif?><?php foreach($entries as $e):?><div class="rowitem"><div><b><?=h($e['category'])?></b><div class="small"><?=h($e['entry_date'])?> · <?=h($e['note'])?></div></div><div class="actions"><span class="amount <?=$e['kind']==='income'?'green':($e['kind']==='expense'?'red':'')?>"><?=($e['kind']==='expense'?'-':'+').rupiah($e['amount'])?></span><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="delete_entry"><input type="hidden" name="id" value="<?=$e['id']?>"><button class="iconbtn" title="Hapus">×</button></form></div></div><?php endforeach?></div></div></section>
<section id="tasks" class="tabpane" hidden><div class="layout"><div class="card"><h2 class="section">Tambah planning / task</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="task"><div class="field"><label>Nama tugas</label><input name="title" required maxlength="180" placeholder="Contoh: Bayar listrik"></div><div class="field"><label>Catatan</label><textarea name="details" rows="2"></textarea></div><div class="formgrid"><div class="field"><label>Tenggat</label><input type="datetime-local" name="due_at"></div><div class="field"><label>Prioritas</label><select name="priority"><option value="low">Rendah</option><option value="medium" selected>Sedang</option><option value="high">Tinggi</option></select></div></div><button class="btn">Tambah tugas</button></form></div><div class="card"><h2 class="section">Daftar tugas</h2><?php if(!$tasks):?><div class="empty">Belum ada tugas.</div><?php endif?><?php foreach($tasks as $t):?><div class="rowitem"><div><b class="<?=$t['done']?'done':''?>"><?=h($t['title'])?></b><div class="small"><?=h($t['due_at']?:'Tanpa tenggat')?> · Prioritas <?=h($t['priority'])?></div></div><div class="actions"><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="toggle_task"><input type="hidden" name="id" value="<?=$t['id']?>"><button class="iconbtn"><?=$t['done']?'↶':'✓'?></button></form><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="delete_task"><input type="hidden" name="id" value="<?=$t['id']?>"><button class="iconbtn">×</button></form></div></div><?php endforeach?></div></div></section>
<section id="reminders" class="tabpane" hidden><div class="layout"><div class="card"><h2 class="section">Buat pengingat</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="reminder"><div class="field"><label>Judul pengingat</label><input name="title" required placeholder="Contoh: Waktunya bayar cicilan"></div><div class="field"><label>Tanggal & waktu</label><input type="datetime-local" name="remind_at" required></div><button class="btn">Simpan pengingat</button></form><p class="small">Izinkan notifikasi browser. Pengingat lokal berjalan saat halaman aplikasi terbuka.</p><button class="btn light" id="enableNotif" type="button">Aktifkan notifikasi browser</button></div><div class="card"><h2 class="section">Jadwal pengingat</h2><?php if(!$reminders):?><div class="empty">Belum ada pengingat.</div><?php endif?><?php foreach($reminders as $r):?><div class="rowitem"><div><b><?=h($r['title'])?></b><div class="small"><?=h($r['remind_at'])?></div></div><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="delete_reminder"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="iconbtn">×</button></form></div><?php endforeach?></div></div></section>
<div class="small" style="text-align:center;margin:24px">RuangKita · Catatan pribadi <?=h($user['role']==='husband'?'suami':'istri')?> · Data tidak digabung.</div></div>
<script>
document.querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>{document.querySelectorAll('[data-tab]').forEach(x=>x.classList.toggle('active',x===b));document.querySelectorAll('.tabpane').forEach(x=>x.hidden=x.id!==b.dataset.tab)}));
const kind=document.getElementById('kind');if(kind)kind.addEventListener('change',()=>{document.getElementById('categoryField').hidden=kind.value==='fund';document.getElementById('fundField').hidden=kind.value!=='fund'});
const enable=document.getElementById('enableNotif');if(enable)enable.addEventListener('click',async()=>{if('Notification'in window){const p=await Notification.requestPermission();alert(p==='granted'?'Notifikasi browser aktif.':'Izin notifikasi belum diberikan.')}else alert('Browser ini belum mendukung notifikasi.')});
if('serviceWorker'in navigator)navigator.serviceWorker.register('sw.js').catch(()=>{});
async function checkReminders(){if(!('Notification'in window)||Notification.permission!=='granted')return;const items=<?=json_encode(array_map(fn($r)=>['id'=>(int)$r['id'],'title'=>$r['title'],'at'=>strtotime($r['remind_at'])*1000],$reminders),JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;const now=Date.now();items.forEach(r=>{const key='reminder-'+r.id;if(r.at<=now&&r.at>now-60000&&!sessionStorage.getItem(key)){new Notification('RuangKita: '+r.title);sessionStorage.setItem(key,'1')}})}checkReminders();setInterval(checkReminders,15000);
</script></body></html>
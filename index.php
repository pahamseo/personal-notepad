<?php
/*
 * Personal Notepad - plain text editor
 * PHP 7.4+ recommended. JSON storage in ./storage/notes.json
 */
declare(strict_types=1);
session_start();

const DATA_DIR = __DIR__ . '/storage';
const DATA_FILE = DATA_DIR . '/notes.json';
const MAX_TITLE = 120;
const MAX_CONTENT = 2_000_000; // 2 MB per note

if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0750, true);
}
if (!file_exists(DATA_FILE)) {
    @file_put_contents(DATA_FILE, "[]", LOCK_EX);
}
if (empty($_SESSION['notepad_csrf'])) {
    $_SESSION['notepad_csrf'] = bin2hex(random_bytes(32));
}

const AUTH_FILE = DATA_DIR . '/auth.json';

function base32_encode_secret(string $data): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $char) $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}
function base32_decode_secret(string $secret): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
    $bits = '';
    foreach (str_split($secret) as $char) {
        $pos = strpos($alphabet, $char);
        if ($pos === false) return '';
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $binary = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $binary .= chr(bindec($byte));
    return $binary;
}
function generate_totp_secret(): string { return base32_encode_secret(random_bytes(20)); }
function totp_code(string $secret, int $timestamp): string {
    $key = base32_decode_secret($secret);
    if ($key === '') return '';
    $counter = (int)floor($timestamp / 30);
    $high = ($counter >> 32) & 0xffffffff;
    $low = $counter & 0xffffffff;
    $hash = hash_hmac('sha1', pack('N2', $high, $low), $key, true);
    $offset = ord($hash[19]) & 0x0f;
    $value = ((ord($hash[$offset]) & 0x7f) << 24) |
             ((ord($hash[$offset + 1]) & 0xff) << 16) |
             ((ord($hash[$offset + 2]) & 0xff) << 8) |
             (ord($hash[$offset + 3]) & 0xff);
    return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
}
function verify_totp(string $secret, string $code): bool {
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $now = time();
    for ($offset = -1; $offset <= 1; $offset++) {
        if (hash_equals(totp_code($secret, $now + ($offset * 30)), $code)) return true;
    }
    return false;
}
function load_auth_config(): array {
    if (!is_file(AUTH_FILE)) {
        $initial = ['secret' => generate_totp_secret(), 'enabled' => false, 'created_at' => date('c')];
        $json = json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents(AUTH_FILE, $json, LOCK_EX) === false) {
            http_response_code(500); exit('Tidak dapat membuat konfigurasi autentikasi. Periksa izin folder storage.');
        }
        @chmod(AUTH_FILE, 0600);
        return $initial;
    }
    $data = json_decode((string)@file_get_contents(AUTH_FILE), true);
    if (!is_array($data) || empty($data['secret'])) {
        http_response_code(500); exit('Konfigurasi autentikasi rusak. Periksa storage/auth.json.');
    }
    return $data;
}
function save_auth_config(array $config): bool {
    $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $tmp = AUTH_FILE . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    @chmod($tmp, 0600);
    return @rename($tmp, AUTH_FILE);
}
function math_challenge(): array {
    $questions = [
        ['question' => '1 + 1', 'answer' => '2'],
        ['question' => '1 + 2', 'answer' => '3'],
        ['question' => '1 + 3', 'answer' => '4'],
    ];
    $item = $questions[random_int(0, count($questions) - 1)];
    $_SESSION['notepad_math_answer'] = $item['answer'];
    $_SESSION['notepad_math_time'] = time();
    return $item;
}
function check_math_answer(string $answer): bool {
    $expected = (string)($_SESSION['notepad_math_answer'] ?? '');
    $issued = (int)($_SESSION['notepad_math_time'] ?? 0);
    unset($_SESSION['notepad_math_answer'], $_SESSION['notepad_math_time']);
    return $expected !== '' && $issued > 0 && (time() - $issued) <= 600 && hash_equals($expected, trim($answer));
}
function auth_page(string $mode, string $message = '', string $secret = ''): void {
    $challenge = math_challenge();
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $safeSecret = htmlspecialchars($secret, ENT_QUOTES, 'UTF-8');
    $csrf = htmlspecialchars($_SESSION['notepad_csrf'], ENT_QUOTES, 'UTF-8');
    $isSetup = ($mode === 'setup');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= $isSetup ? 'Aktivasi' : 'Login' ?> · Personal Notepad</title>
    <style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;background:#101318;color:#e5e7eb;font:15px system-ui,-apple-system,Segoe UI,sans-serif}.card{width:min(100%,420px);padding:26px;background:#191e26;border:1px solid #303846;border-radius:16px;box-shadow:0 18px 50px #0005}.muted{color:#9ca3af;font-size:13px;line-height:1.6}h1{font-size:22px;margin:0 0 8px}.field{display:block;width:100%;padding:15px 14px;margin:8px 0 19px;border:1px solid #3b4656;border-radius:9px;background:#101318;color:#fff;font-size:22px;letter-spacing:4px;text-align:center}.btn{width:100%;min-height:48px;padding:14px;border:0;border-radius:9px;background:#2563eb;color:#fff;font-weight:650;font-size:17px;cursor:pointer}.error{padding:10px 12px;margin:14px 0;background:#451d24;color:#fecaca;border-radius:8px;font-size:13px}.secret{padding:13px;background:#101318;border:1px dashed #64748b;border-radius:9px;word-break:break-all;font:600 17px ui-monospace,monospace;letter-spacing:1px}.step{margin:18px 0}.step b{display:block;margin-bottom:6px}.label{font-size:13px;color:#cbd5e1;font-weight:600}</style></head><body><main class="card">
    <h1><?= $isSetup ? 'Aktivasi Google Authenticator' : 'Personal Notepad' ?></h1>
    <p class="muted"><?= $isSetup ? 'Daftarkan secret key ini pada aplikasi Google Authenticator atau aplikasi TOTP yang kompatibel. Secret hanya ditampilkan selama aktivasi awal.' : 'Masukkan kode autentikasi 6 digit untuk membuka notepad.' ?></p>
    <?php if ($safeMessage !== ''): ?><div class="error"><?= $safeMessage ?></div><?php endif; ?>
    <?php if ($isSetup): ?><div class="step"><b>1. Tambahkan akun secara manual</b><div class="muted">Buka Google Authenticator → Tambahkan kode → Masukkan kunci konfigurasi. Nama akun: Personal Notepad. Jenis kunci: Berbasis waktu.</div><div class="secret" style="margin-top:10px"><?= $safeSecret ?></div><p class="muted">Simpan secret ini di tempat aman. Jangan bagikan kepada siapa pun.</p></div><div class="step"><b>2. Verifikasi kode dari aplikasi</b></div><?php endif; ?>
    <form method="post" autocomplete="off"><input type="hidden" name="auth_action" value="<?= $isSetup ? 'activate' : 'login' ?>"><input type="hidden" name="csrf" value="<?= $csrf ?>">
    <label class="label" for="otp">Kode Google Authenticator (6 digit)</label><input class="field" id="otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autofocus>
    <label class="label" for="math_answer">Math CAPTCHA: <?= htmlspecialchars($challenge['question'], ENT_QUOTES, 'UTF-8') ?> = ?</label><input class="field" id="math_answer" name="math_answer" type="number" inputmode="numeric" placeholder="Jawaban" required style="letter-spacing:normal">
    <button class="btn" type="submit"><?= $isSetup ? 'Aktifkan Autentikasi' : 'Masuk ke Notepad' ?></button></form>
    </main></body></html><?php
    exit;
}

$authConfig = load_auth_config();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auth_action'])) {
    $postedCsrf = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['notepad_csrf'], $postedCsrf)) {
        auth_page(!empty($authConfig['enabled']) ? 'login' : 'setup', 'Sesi tidak valid. Muat ulang halaman.', empty($authConfig['enabled']) ? (string)$authConfig['secret'] : '');
    }
    $mathOK = check_math_answer((string)($_POST['math_answer'] ?? ''));
    $otp = preg_replace('/\D/', '', (string)($_POST['otp'] ?? '')) ?? '';
    if (!$mathOK) {
        auth_page(!empty($authConfig['enabled']) ? 'login' : 'setup', 'Jawaban CAPTCHA salah atau kedaluwarsa.', empty($authConfig['enabled']) ? (string)$authConfig['secret'] : '');
    }
    if (($_POST['auth_action'] ?? '') === 'activate' && empty($authConfig['enabled'])) {
        if (verify_totp((string)$authConfig['secret'], $otp)) {
            $authConfig['enabled'] = true;
            $authConfig['activated_at'] = date('c');
            if (!save_auth_config($authConfig)) auth_page('setup', 'Gagal menyimpan konfigurasi autentikasi. Periksa izin folder storage.', (string)$authConfig['secret']);
            session_regenerate_id(true);
            $_SESSION['notepad_authenticated'] = true;
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        auth_page('setup', 'Kode OTP tidak cocok. Periksa waktu perangkat dan coba lagi.', (string)$authConfig['secret']);
    }
    if (!empty($authConfig['enabled']) && ($_POST['auth_action'] ?? '') === 'login') {
        $attempts = (int)($_SESSION['notepad_login_attempts'] ?? 0);
        $lastAttempt = (int)($_SESSION['notepad_login_last'] ?? 0);
        if ($attempts >= 8 && (time() - $lastAttempt) < 300) {
            auth_page('login', 'Terlalu banyak percobaan. Tunggu 5 menit sebelum mencoba lagi.');
        }
        if (verify_totp((string)$authConfig['secret'], $otp)) {
            session_regenerate_id(true);
            $_SESSION['notepad_authenticated'] = true;
            unset($_SESSION['notepad_login_attempts'], $_SESSION['notepad_login_last']);
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        $_SESSION['notepad_login_attempts'] = $attempts + 1;
        $_SESSION['notepad_login_last'] = time();
        auth_page('login', 'Kode OTP salah atau sudah kedaluwarsa.');
    }
    auth_page(!empty($authConfig['enabled']) ? 'login' : 'setup', 'Permintaan autentikasi tidak valid.', empty($authConfig['enabled']) ? (string)$authConfig['secret'] : '');
}
if (empty($authConfig['enabled'])) {
    auth_page('setup', '', (string)$authConfig['secret']);
}
if (empty($_SESSION['notepad_authenticated'])) {
    auth_page('login');
}

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function load_notes(): array {
    if (!is_file(DATA_FILE)) return [];
    $raw = @file_get_contents(DATA_FILE);
    $data = json_decode($raw === false ? '[]' : $raw, true);
    return is_array($data) ? $data : [];
}
function save_notes(array $notes): bool {
    $json = json_encode(array_values($notes), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $tmp = DATA_FILE . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    return @rename($tmp, DATA_FILE);
}
function clean_title(string $title): string {
    $title = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $title) ?? '');
    if ($title === '') $title = 'Catatan tanpa judul';
    return mb_substr($title, 0, MAX_TITLE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input)) json_response(['ok' => false, 'error' => 'Permintaan tidak valid.'], 400);
    $csrf = (string)($input['csrf'] ?? '');
    if (!hash_equals($_SESSION['notepad_csrf'], $csrf)) {
        json_response(['ok' => false, 'error' => 'Sesi tidak valid. Muat ulang halaman.'], 403);
    }
    $notes = load_notes();
    $action = (string)($input['action'] ?? '');

    if ($action === 'list') {
        usort($notes, fn($a, $b) => strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? '')));
        $items = array_map(fn($n) => [
            'id' => (string)($n['id'] ?? ''),
            'title' => (string)($n['title'] ?? 'Catatan'),
            'updated_at' => (string)($n['updated_at'] ?? ''),
            'preview' => mb_substr(trim((string)($n['content'] ?? '')), 0, 100, 'UTF-8'),
        ], $notes);
        json_response(['ok' => true, 'notes' => $items]);
    }
    if ($action === 'get') {
        $id = (string)($input['id'] ?? '');
        foreach ($notes as $note) {
            if (($note['id'] ?? '') === $id) json_response(['ok' => true, 'note' => $note]);
        }
        json_response(['ok' => false, 'error' => 'Catatan tidak ditemukan.'], 404);
    }
    if ($action === 'save') {
        $id = (string)($input['id'] ?? '');
        $title = clean_title((string)($input['title'] ?? ''));
        $content = (string)($input['content'] ?? '');
        if (strlen($content) > MAX_CONTENT) json_response(['ok' => false, 'error' => 'Isi catatan melebihi batas 2 MB.'], 413);
        if ($id === '') $id = bin2hex(random_bytes(12));
        $now = date('c');
        $found = false;
        foreach ($notes as &$note) {
            if (($note['id'] ?? '') === $id) {
                $note['title'] = $title;
                $note['content'] = $content;
                $note['updated_at'] = $now;
                $found = true;
                break;
            }
        }
        unset($note);
        if (!$found) $notes[] = ['id' => $id, 'title' => $title, 'content' => $content, 'created_at' => $now, 'updated_at' => $now];
        if (!save_notes($notes)) json_response(['ok' => false, 'error' => 'Gagal menulis JSON. Periksa izin folder storage.'], 500);
        json_response(['ok' => true, 'id' => $id, 'title' => $title, 'updated_at' => $now]);
    }
    if ($action === 'delete') {
        $id = (string)($input['id'] ?? '');
        $before = count($notes);
        $notes = array_values(array_filter($notes, fn($n) => ($n['id'] ?? '') !== $id));
        if (count($notes) === $before) json_response(['ok' => false, 'error' => 'Catatan tidak ditemukan.'], 404);
        if (!save_notes($notes)) json_response(['ok' => false, 'error' => 'Gagal memperbarui JSON.'], 500);
        json_response(['ok' => true]);
    }
    json_response(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}

$csrf = htmlspecialchars($_SESSION['notepad_csrf'], ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>Personal Notepad</title>
<style>
:root{color-scheme:light;--editor-font-size:20px;--bg:#f4f6f8;--panel:#fff;--panel2:#f8fafc;--text:#17202b;--muted:#6b7280;--border:#e2e8f0;--accent:#2563eb;--accent-soft:#eaf1ff;--danger:#dc2626;--gutter:#f1f4f8;--shadow:0 8px 28px rgba(15,23,42,.06)}
[data-theme="dark"]{color-scheme:dark;--bg:#101318;--panel:#191e26;--panel2:#151a21;--text:#e5e7eb;--muted:#9ca3af;--border:#303846;--accent:#7aa7ff;--accent-soft:#202d45;--danger:#ff7777;--gutter:#171c24;--shadow:0 8px 28px rgba(0,0,0,.18)}
*{box-sizing:border-box}html,body{margin:0;min-height:100%;background:var(--bg);color:var(--text);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}button,input,textarea{font:inherit}.app{min-height:100vh;display:flex;flex-direction:column}.topbar{height:62px;padding:0 20px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border);background:var(--panel);gap:12px}.brand{font-weight:700;letter-spacing:-.3px;font-size:17px}.brand small{display:block;font-size:13px;font-weight:500;color:var(--muted);letter-spacing:0}.actions{display:flex;gap:8px;align-items:center}.btn{border:1px solid var(--border);background:var(--panel);color:var(--text);border-radius:9px;padding:10px 14px;min-height:44px;cursor:pointer;font-size:15px;font-weight:600}.btn:hover{border-color:var(--accent)}.btn:disabled{opacity:.45;cursor:not-allowed}.btn.primary{background:var(--accent);border-color:var(--accent);color:white}.btn.danger{color:var(--danger)}.layout{display:grid;grid-template-columns:270px minmax(0,1fr);gap:16px;padding:16px;flex:1;min-height:0}.sidebar,.editor-panel{background:var(--panel);border:1px solid var(--border);border-radius:13px;box-shadow:var(--shadow);min-width:0}.sidebar{display:flex;flex-direction:column;overflow:hidden}.side-head{padding:16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}.side-head strong{font-size:14px}.note-list{padding:8px;overflow:auto;flex:1}.note-item{width:100%;text-align:left;padding:11px;border:1px solid transparent;border-radius:9px;background:transparent;color:var(--text);cursor:pointer;display:block;margin-bottom:4px}.note-item:hover{background:var(--panel2)}.note-item.active{background:var(--accent-soft);border-color:var(--accent)}.note-title{font-size:16px;font-weight:650;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.note-preview,.note-date{display:block;font-size:13px;color:var(--muted);margin-top:5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.empty-list{padding:20px 12px;color:var(--muted);font-size:12px;text-align:center}.editor-panel{display:flex;flex-direction:column;overflow:hidden;min-height:65vh}.editor-head{padding:13px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px}.title-input{min-width:0;flex:1;border:0;outline:0;background:transparent;color:var(--text);font-weight:650;font-size:16px}.status{font-size:13px;color:var(--muted);white-space:nowrap}.editor-wrap{display:grid;grid-template-columns:52px minmax(0,1fr);flex:1;min-height:420px;overflow:hidden;background:var(--panel)}.line-numbers{padding:17px 10px 20px 0;text-align:right;overflow:hidden;white-space:pre;color:var(--muted);background:var(--gutter);border-right:1px solid var(--border);font:var(--editor-font-size)/1.7 ui-monospace,SFMono-Regular,Consolas,monospace;user-select:none}.editor{width:100%;height:100%;min-height:420px;resize:none;border:0;outline:0;padding:17px 18px 24px;background:transparent;color:var(--text);font:var(--editor-font-size)/1.7 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre;overflow:auto;tab-size:4;caret-color:var(--accent)}.editor::selection{background:var(--accent-soft)}.editor-foot{padding:12px 15px;border-top:1px solid var(--border);display:flex;justify-content:space-between;gap:10px;color:var(--muted);font-size:13px}.mobile-list-toggle{display:none}.toast{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:var(--text);color:var(--panel);padding:10px 15px;border-radius:9px;font-size:13px;opacity:0;pointer-events:none;transition:opacity .2s;z-index:10}.toast.show{opacity:1}
@media(max-width:760px){.topbar{height:auto;min-height:56px;padding:9px 12px;flex-wrap:wrap}.actions{width:100%;justify-content:space-between;gap:5px}.actions .btn{flex:1;padding:9px 6px;font-size:14px}.editor-foot{flex-wrap:wrap}.layout{display:block;padding:10px}.sidebar{display:none;margin-bottom:10px;max-height:34vh}.sidebar.open{display:flex}.editor-panel{min-height:calc(100vh - 82px)}.editor-wrap,.editor{min-height:calc(100vh - 220px)}.editor-head{padding:11px 12px}.editor{padding:13px 12px}.line-numbers{padding:13px 7px 18px 0}.mobile-list-toggle{display:inline-block}.btn{padding:8px 10px}.status{display:none}.brand{font-size:14px}}
</style>
</head>
<body>
<div class="app" id="app">
<header class="topbar">
  <div class="brand">Personal Notepad<small>Plain text · JSON storage</small></div>
  <div class="actions">
    <button class="btn mobile-list-toggle" id="toggleList" type="button">Daftar file</button>
    <button class="btn" id="fontDownBtn" type="button" aria-label="Perkecil ukuran huruf" title="Perkecil huruf">A−</button>
    <button class="btn" id="fontUpBtn" type="button" aria-label="Perbesar ukuran huruf" title="Perbesar huruf">A+</button>
    <button class="btn" id="themeBtn" type="button" aria-label="Ganti tema">☾ Gelap</button>
    <button class="btn primary" id="newBtn" type="button">＋ Baru</button>
  </div>
</header>
<main class="layout">
  <aside class="sidebar" id="sidebar">
    <div class="side-head"><strong>Catatan tersimpan</strong><span class="status" id="noteCount">0 file</span></div>
    <div class="note-list" id="noteList"><div class="empty-list">Memuat daftar...</div></div>
  </aside>
  <section class="editor-panel">
    <div class="editor-head">
      <input class="title-input" id="noteTitle" type="text" maxlength="120" placeholder="Judul catatan" autocomplete="off" aria-label="Judul catatan">
      <span class="status" id="saveStatus">Belum disimpan</span>
      <button class="btn" id="deleteBtn" type="button">Hapus</button>
      <button class="btn primary" id="saveBtn" type="button">Simpan</button>
    </div>
    <div class="editor-wrap">
      <div class="line-numbers" id="lineNumbers" aria-hidden="true">1</div>
      <textarea class="editor" id="editor" spellcheck="false" wrap="off" placeholder="Mulai menulis..."></textarea>
    </div>
    <div class="editor-foot"><span id="wordInfo">0 kata · 0 karakter</span><span id="fontInfo">Huruf 20 px</span><span>TXT murni · JSON</span></div>
  </section>
</main>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>
const CSRF = '<?= $csrf ?>';
const $ = id => document.getElementById(id);
let currentId = '';
let savedSnapshot = '';
let dirty = false;
let toastTimer;

async function api(action, payload={}) {
  const response = await fetch('?api=1', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,csrf:CSRF,...payload})});
  const data = await response.json();
  if (!response.ok || !data.ok) throw new Error(data.error || 'Terjadi kesalahan.');
  return data;
}
function toast(message){const el=$('toast');el.textContent=message;el.classList.add('show');clearTimeout(toastTimer);toastTimer=setTimeout(()=>el.classList.remove('show'),2300)}
function stamp(value){if(!value)return '';const d=new Date(value);return isNaN(d)?'':d.toLocaleString('id-ID',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}).replace('.',':')}
function updateLines(){const count=Math.max(1,$('editor').value.split('\n').length);$('lineNumbers').textContent=Array.from({length:count},(_,i)=>i+1).join('\n');$('lineNumbers').scrollTop=$('editor').scrollTop}
function updateStats(){const value=$('editor').value;const words=value.trim()?value.trim().split(/\s+/u).length:0;$('wordInfo').textContent=`${words.toLocaleString('id-ID')} kata · ${value.length.toLocaleString('id-ID')} karakter`}
function setDirty(){dirty=true;$('saveStatus').textContent='Belum disimpan';}
function snapshot(){return JSON.stringify({title:$('noteTitle').value,content:$('editor').value})}
async function refreshList(){const data=await api('list');$('noteCount').textContent=`${data.notes.length} file`;$('noteList').innerHTML='';if(!data.notes.length){$('noteList').innerHTML='<div class="empty-list">Belum ada catatan tersimpan.</div>';return;}for(const n of data.notes){const b=document.createElement('button');b.type='button';b.className='note-item'+(n.id===currentId?' active':'');const title=document.createElement('span');title.className='note-title';title.textContent=n.title;const preview=document.createElement('span');preview.className='note-preview';preview.textContent=n.preview||'Tidak ada isi';const date=document.createElement('span');date.className='note-date';date.textContent=stamp(n.updated_at);b.append(title,preview,date);b.addEventListener('click',()=>openNote(n.id));$('noteList').appendChild(b);}}
async function openNote(id){if(dirty&&!confirm('Perubahan yang belum disimpan akan hilang. Lanjutkan?'))return;try{const data=await api('get',{id});const n=data.note;currentId=n.id;$('noteTitle').value=n.title||'';$('editor').value=n.content||'';savedSnapshot=snapshot();dirty=false;$('saveStatus').textContent='Tersimpan · '+stamp(n.updated_at);updateLines();updateStats();await refreshList();$('sidebar').classList.remove('open');}catch(e){toast(e.message)}}
function newNote(){if(dirty&&!confirm('Perubahan yang belum disimpan akan hilang. Buat catatan baru?'))return;currentId='';$('noteTitle').value='';$('editor').value='';savedSnapshot=snapshot();dirty=false;$('saveStatus').textContent='Catatan baru';updateLines();updateStats();refreshList().catch(e=>toast(e.message));$('editor').focus();$('sidebar').classList.remove('open')}
async function saveNote(){try{const data=await api('save',{id:currentId,title:$('noteTitle').value,content:$('editor').value});currentId=data.id;savedSnapshot=snapshot();dirty=false;$('saveStatus').textContent='Tersimpan · '+stamp(data.updated_at);await refreshList();toast('Catatan berhasil disimpan.');}catch(e){toast(e.message)}}
async function deleteNote(){if(!currentId){newNote();return;}if(!confirm('Hapus catatan ini secara permanen?'))return;try{await api('delete',{id:currentId});toast('Catatan dihapus.');newNote();}catch(e){toast(e.message)}}
$('editor').addEventListener('input',()=>{updateLines();updateStats();setDirty()});$('editor').addEventListener('scroll',()=>{$('lineNumbers').scrollTop=$('editor').scrollTop});$('noteTitle').addEventListener('input',setDirty);$('saveBtn').addEventListener('click',saveNote);$('newBtn').addEventListener('click',newNote);$('deleteBtn').addEventListener('click',deleteNote);$('toggleList').addEventListener('click',()=>$('sidebar').classList.toggle('open'));
$('editor').addEventListener('keydown',e=>{if(e.key==='Tab'){e.preventDefault();const el=e.currentTarget,start=el.selectionStart,end=el.selectionEnd;el.setRangeText('    ',start,end,'end');el.dispatchEvent(new Event('input'));}});
function setTheme(theme){document.documentElement.dataset.theme=theme;$('themeBtn').textContent=theme==='dark'?'☀ Terang':'☾ Gelap';try{localStorage.setItem('personal-notepad-theme',theme)}catch(e){}}
$('themeBtn').addEventListener('click',()=>setTheme(document.documentElement.dataset.theme==='dark'?'light':'dark'));
const FONT_MIN = 16, FONT_MAX = 36, FONT_STEP = 2;
function setEditorFontSize(size){
  const clamped = Math.max(FONT_MIN, Math.min(FONT_MAX, size));
  document.documentElement.style.setProperty('--editor-font-size', clamped + 'px');
  $('fontInfo').textContent = 'Huruf ' + clamped + ' px';
  $('fontDownBtn').disabled = clamped <= FONT_MIN;
  $('fontUpBtn').disabled = clamped >= FONT_MAX;
  try{localStorage.setItem('personal-notepad-font-size', String(clamped))}catch(e){}
}
$('fontDownBtn').addEventListener('click',()=>{
  const current = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--editor-font-size'),10) || 20;
  setEditorFontSize(current - FONT_STEP);
});
$('fontUpBtn').addEventListener('click',()=>{
  const current = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--editor-font-size'),10) || 20;
  setEditorFontSize(current + FONT_STEP);
});
try{setEditorFontSize(parseInt(localStorage.getItem('personal-notepad-font-size') || '20',10))}catch(e){setEditorFontSize(20)}
try{setTheme(localStorage.getItem('personal-notepad-theme')||'light')}catch(e){setTheme('light')}
window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=''}});
(async()=>{try{await refreshList();newNote()}catch(e){toast(e.message)}})();
</script>
</body>
</html>

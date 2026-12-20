<?php
require __DIR__ . '/_inc.php';
$auth = auth();
$setup = empty($auth['hash']);
$err = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '?';
$codeFile = DATA_DIR . '/SETUP-CODE.txt';
$resetFile = DATA_DIR . '/RESET-CODE.txt';
const RESET_TTL = 3600;   // a reset code works for one hour
// Where the owner finds the code in cPanel File Manager. The data folder sits next to the site folder
// (outside the web root) when the host allows it, otherwise it is the site's own data/ folder.
$dataName = DATA_DIR === ROOT . '/data' ? basename(ROOT) . '/data' : basename(DATA_DIR);
// Forgot-password mode: only when a password already exists.
$reset = !$setup && (($_GET['reset'] ?? '') === '1' || ($_POST['mode'] ?? '') === 'reset');

if ($setup && !is_file($codeFile)) {
    file_put_contents($codeFile, strtoupper(bin2hex(random_bytes(4))) . "\n");
}

/** Shared limit for wrong passwords and wrong codes: 8 tries per 15 minutes per address. */
function too_many(array $auth, string $ip): bool {
    return count(array_filter($auth['fails'][$ip] ?? [], fn($t) => $t > time() - 900)) >= 8;
}
function record_fail(array &$auth, string $ip): void {
    $f = array_filter($auth['fails'][$ip] ?? [], fn($t) => $t > time() - 900);
    $f[] = time();
    $auth['fails'][$ip] = array_values($f);
    write_json('auth', $auth);
}
function new_password_error(string $pw): string {
    if (mb_strlen($pw) < 10) return 'Use at least 10 characters.';
    if ($pw !== ($_POST['password2'] ?? '')) return 'The two passwords don’t match.';
    return '';
}

$resetLive = is_file($resetFile) && filemtime($resetFile) > time() - RESET_TTL;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pw = (string)($_POST['password'] ?? '');
    if ($setup) {
        $code = trim((string) @file_get_contents($codeFile));
        if (!hash_equals($code, strtoupper(trim((string)($_POST['code'] ?? ''))))) {
            $err = 'That setup code doesn’t match. Check SETUP-CODE.txt in the ' . $dataName . ' folder on your server.';
        } elseif ($err = new_password_error($pw)) {
            // message set
        } else {
            write_json('auth', ['hash' => password_hash($pw, PASSWORD_DEFAULT), 'fails' => []]);
            @unlink($codeFile);
            session_regenerate_id(true);
            $_SESSION['sdc_admin'] = true;
            flash('You’re in. Password saved.');
            redirect(url('admin/'));
        }
    } elseif ($reset && ($_POST['step'] ?? '') === 'make') {
        // Step 1: write a fresh code into the data folder. Only someone with access to the server can read it.
        if (too_many($auth, $ip)) {
            $err = 'Too many attempts. Try again in 15 minutes.';
        } else {
            file_put_contents($resetFile, strtoupper(bin2hex(random_bytes(4))) . "\n");
            @chmod($resetFile, 0600);
            $resetLive = true;
        }
    } elseif ($reset) {
        // Step 2: code + new password. Keeps uploader keys and all content.
        $code = $resetLive ? trim((string) @file_get_contents($resetFile)) : '';
        if (too_many($auth, $ip)) {
            $err = 'Too many attempts. Try again in 15 minutes.';
        } elseif ($code === '' || !hash_equals($code, strtoupper(trim((string)($_POST['code'] ?? ''))))) {
            record_fail($auth, $ip);
            $err = $resetLive ? 'That code doesn’t match RESET-CODE.txt.' : 'That code has expired. Make a new one below.';
        } elseif ($err = new_password_error($pw)) {
            // message set
        } else {
            $auth['hash'] = password_hash($pw, PASSWORD_DEFAULT);
            $auth['fails'] = [];
            write_json('auth', $auth);
            @unlink($resetFile);
            session_regenerate_id(true);
            $_SESSION['sdc_admin'] = true;
            flash('New password saved. You’re in.');
            redirect(url('admin/'));
        }
    } else {
        if (too_many($auth, $ip)) {
            $err = 'Too many attempts. Try again in 15 minutes.';
        } elseif (password_verify($pw, $auth['hash'])) {
            unset($auth['fails'][$ip]);
            write_json('auth', $auth);
            session_regenerate_id(true);
            $_SESSION['sdc_admin'] = true;
            redirect(url('admin/'));
        } else {
            record_fail($auth, $ip);
            $err = 'Wrong password.';
        }
    }
}
admin_head($setup ? 'Set up' : ($reset ? 'Reset password' : 'Log in'));
?>
<div class="login">
  <h1><?= $setup ? 'Set your password' : ($reset ? 'Reset password' : 'Log in') ?></h1>
  <?php if ($setup): ?>
    <p>First time here. To prove you own this server, open <code><?= e($dataName) ?>/SETUP-CODE.txt</code> in cPanel File Manager and enter the code below.</p>
  <?php elseif ($reset): ?>
    <ol class="steps">
      <li>Press <b>Make a reset code</b>. A file called <code>RESET-CODE.txt</code> appears in your server’s <code><?= e($dataName) ?></code> folder.</li>
      <li>In cPanel, open <b>File Manager</b>, go to that folder (it sits next to your site’s folder, not inside it) and open the file.</li>
      <li>Type the code here with your new password. The code works for one hour. Your work, site copy and uploader keys stay as they are.</li>
    </ol>
  <?php endif; ?>
  <?php if ($err): ?><p class="flash flash--err"><?= e($err) ?></p><?php endif; ?>

  <?php if ($reset): ?>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="mode" value="reset"><input type="hidden" name="step" value="make">
      <button class="btn<?= $resetLive ? ' btn--ghost' : '' ?>"><?= $resetLive ? 'Make a new code' : 'Make a reset code' ?></button>
      <?php if ($resetLive): ?><p class="hint" role="status">A code is waiting in <code><?= e($dataName) ?>/RESET-CODE.txt</code>.</p><?php endif; ?>
    </form>
    <?php if ($resetLive): ?>
    <form method="post" class="stack" style="margin-top:22px">
      <?= csrf_field() ?><input type="hidden" name="mode" value="reset">
      <label>Code from RESET-CODE.txt<input name="code" required autocomplete="off" autofocus></label>
      <label>New password<input type="password" name="password" required autocomplete="new-password"></label>
      <label>Again<input type="password" name="password2" required autocomplete="new-password"></label>
      <button class="btn">Save & enter</button>
    </form>
    <?php endif; ?>
    <p class="hint" style="margin-top:22px"><a href="<?= url('admin/login.php') ?>">← Back to log in</a></p>
  <?php else: ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <?php if ($setup): ?><label>Setup code<input name="code" required autocomplete="off"></label><?php endif; ?>
      <label>Password<input type="password" name="password" required autofocus autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>"></label>
      <?php if ($setup): ?><label>Again<input type="password" name="password2" required autocomplete="new-password"></label><?php endif; ?>
      <button class="btn"><?= $setup ? 'Save & enter' : 'Enter' ?></button>
    </form>
    <?php if (!$setup): ?><p class="hint" style="margin-top:18px"><a href="<?= url('admin/login.php?reset=1') ?>">Forgot your password?</a></p><?php endif; ?>
  <?php endif; ?>
</div>
<?php admin_foot();

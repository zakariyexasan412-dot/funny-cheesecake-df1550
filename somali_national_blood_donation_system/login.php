<?php
require 'config.php';

$page_title = t('Sign in', 'Gal');
$err = '';
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $emailVal = strtolower(trim($_POST['email'] ?? ''));
    $s = $pdo->prepare('SELECT * FROM users WHERE LOWER(username)=? OR LOWER(email)=?');
    $s->execute([$emailVal, $emailVal]);
    $u = $s->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id'];
        $_SESSION['role'] = $u['role'];
        try {
            $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([(int)$u['id']]);
        } catch (PDOException $e) {
        }
        log_activity($pdo, (int)$u['id'], $u['role'], 'user_login', 'user', (int)$u['id'], 'User signed in');
        go('dashboard.php');
    } else {
        log_activity($pdo, null, 'guest', 'login_failed', 'user', null, 'Failed login attempt for: ' . substr($emailVal, 0, 80));
        $err = t('Username/Email or password is incorrect.', 'Username/Email ama erayga sirta ahi waa khalad.');
    }
}

include 'includes/header.php';
?>

<div class="narrow">
  <div class="eyebrow"><?= h(t('ACCOUNT ACCESS', 'GALITAANKA & DIIWAANGELINTA')) ?></div>
  <h1 class="title"><?= h(t('Sign in to SOMALI NATIONAL BLOOD', 'U gal SOMALI NATIONAL BLOOD')) ?></h1>
  <p class="note"><?= h(t('Choose Sign In (for Owner, Staff, Hospitals, Donors, Patients) or Registration below.', 'Halkan ka kala dooro Qeybta Laga Galo (Owner, Shaqaale, Isbitaal, Dhiig-bixiye, Bukaan) ama Qeybta Diiwaangelinta.')) ?></p>
  <div class="inline" style="margin:12px 0 16px;padding:8px;background:#fff;border:1px solid var(--line);border-radius:12px">
    <a class="btn sm" href="login.php"><?= h(t('Sign In (Owner, Staff, Hospital, User)', 'Qeybta Laga Galo (Sign In)')) ?></a>
    <a class="btn sm light" href="register.php"><?= h(t('Register Person (Donor / Patient)', 'Diiwaangelin Qof (Dhiig-bixiye / Bukaan)')) ?></a>
    <a class="btn sm light" href="hospital_register.php"><?= h(t('Register Hospital', 'Diiwaangelin Isbitaal')) ?></a>
  </div>
  <div class="panel">
    <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <label class="field full"><?= h(t('Username or Email *', 'Username ama Email *')) ?>
        <input type="text" name="email" value="<?= h($emailVal) ?>" placeholder="username  /  name@gmail.com" required>
      </label>
      <label class="field full"><?= h(t('Password *', 'Erayga sirta *')) ?>
        <input type="password" name="password" placeholder="••••••••" required>
      </label>
      <div class="form-actions full">
        <button class="btn"><?= h(t('Sign in', 'Gal')) ?></button>
        <a href="forgot_password.php" class="btn light"><?= h(t('Forgot Password?', 'Halmaamay Password-ka?')) ?></a>
        <a href="register.php" class="btn light"><?= h(t('Create Person Account', 'Diiwaangelin Qof')) ?></a>
        <a href="hospital_register.php" class="btn outline"><?= h(t('Register Hospital', 'Diiwaangelin Isbitaal')) ?></a>
      </div>
    </form>
  </div>
</div>

<?php include 'includes/footer.php'; ?>

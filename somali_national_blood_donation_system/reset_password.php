<?php
require_once 'config.php';
if (logged_in()) {
    go('dashboard.php');
}

$page_title = t('Reset Password', 'Beddel Password-ka');
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$emailVal = strtolower(trim((string)($_POST['email'] ?? '')));
$codeVal = preg_replace('/\D+/', '', (string)($_POST['code'] ?? ''));
$tokenValid = false;
$tokenUserEmail = '';

if ($token !== '') {
    $tokenHash = hash('sha256', $token);
    $st = $pdo->prepare('SELECT pr.email, pr.expires_at, pr.used_at FROM password_resets pr WHERE pr.token_hash=? LIMIT 1');
    $st->execute([$tokenHash]);
    $row = $st->fetch();
    if ($row && $row['used_at'] === null && strtotime((string)$row['expires_at']) > time()) {
        $tokenValid = true;
        $tokenUserEmail = (string)$row['email'];
    }
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $newPw = (string)($_POST['new_password'] ?? '');
    $confirmPw = (string)($_POST['confirm_password'] ?? '');

    if ($newPw !== $confirmPw) {
        $err = t('Passwords do not match.', 'Labada password isma laha.');
    } else {
        $res = complete_gmail_password_reset($pdo, $token, $emailVal, $codeVal, $newPw);
        if ($res['ok']) {
            flash('success', $res['msg']);
            go('login.php');
        }
        $err = $res['msg'];
    }
}

include 'includes/header.php';
?>
<div class="narrow">
  <div class="panel">
    <div class="eyebrow"><?= h(t('GMAIL PASSWORD RESET', 'BEDDELIDDA PASSWORD-KA GMAIL')) ?></div>
    <h1><?= h(t('Set Your New Password', 'Deji Password-kaaga Cusub')) ?></h1>
    <?php if ($err !== ''): ?>
      <div class="alert error"><?= h($err) ?></div>
    <?php endif; ?>

    <?php if ($token !== '' && !$tokenValid): ?>
      <div class="alert error">
        <?= h(t('This Gmail reset link is invalid or expired (20-minute limit). Request a new one below.', 'Link-gan Gmail waa khalad ama waqtigiisii wuu dhacay (20 daqiiqo). Mid cusub dalbo.')) ?>
      </div>
      <div class="form-actions">
        <a href="forgot_password.php" class="btn"><?= h(t('Request New Reset Link', 'Dalbo Link Cusub')) ?></a>
        <a href="login.php" class="btn light"><?= h(t('Back to Sign In', 'Ku Noqo Sign In')) ?></a>
      </div>
    <?php else: ?>
      <?php if ($tokenValid): ?>
        <div class="alert success">
          <?= h(t('Gmail link verified for: ', 'Link-ga Gmail waa la xaqiijiyey: ')) ?><strong><?= h($tokenUserEmail) ?></strong>
        </div>
      <?php else: ?>
        <p class="note">
          <?= h(t('Enter your Gmail and the 6-digit verification code sent to your inbox, then choose a new password.', 'Geli Gmail-kaaga iyo koodhka 6-da lambar ee kuugu soo dhacay inbox-kaaga, kadibna dooro password cusub.')) ?>
        </p>
      <?php endif; ?>

      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <?php if ($tokenValid): ?>
          <input type="hidden" name="token" value="<?= h($token) ?>">
        <?php else: ?>
          <label class="field"><?= h(t('Your Registered Gmail / Email *', 'Gmail-kaaga Diiwaangashan *')) ?>
            <input type="email" name="email" value="<?= h($emailVal) ?>" placeholder="example@gmail.com" required>
          </label>
          <label class="field"><?= h(t('6-Digit Gmail Code *', 'Koodhka 6-da Lambar ee Gmail *')) ?>
            <input type="text" name="code" value="<?= h($codeVal) ?>" maxlength="6" pattern="[0-9]{6}" placeholder="123456" required>
          </label>
        <?php endif; ?>
        <label class="field"><?= h(t('New Password (8+ chars) *', 'Password Cusub (8+ xaraf) *')) ?>
          <input type="password" name="new_password" minlength="8" placeholder="8+ chars" required>
        </label>
        <label class="field"><?= h(t('Confirm New Password *', 'Ku Celi Password-ka Cusub *')) ?>
          <input type="password" name="confirm_password" minlength="8" placeholder="8+ chars" required>
        </label>
        <div class="form-actions full">
          <button class="btn" type="submit"><?= h(t('Update Password', 'Beddel Password-ka')) ?></button>
          <a href="forgot_password.php" class="btn light"><?= h(t('Resend Gmail Code', 'Dib u Dir Koodhka Gmail')) ?></a>
          <a href="login.php" class="btn outline"><?= h(t('Back to Sign In', 'Ku Noqo Sign In')) ?></a>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php include 'includes/footer.php';

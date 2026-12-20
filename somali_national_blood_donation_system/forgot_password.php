<?php
require_once 'config.php';
if (logged_in()) {
    go('dashboard.php');
}

$page_title = t('Forgot Password', 'Halmaamay Password-ka');
$identifierVal = '';
$smtpReady = gmail_smtp_is_configured($pdo);
$resetSentNotice = false;
$smtpErrorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $identifierVal = strtolower(trim($_POST['identifier'] ?? ''));
    $res = request_gmail_password_reset($pdo, $identifierVal);
    if ($res['ok']) {
        $resetSentNotice = true;
    } else {
        if (($res['reason'] ?? '') === 'empty') {
            flash('error', $res['msg']);
            go('forgot_password.php');
        }
        $smtpErrorMsg = $res['msg'];
    }
}

include 'includes/header.php';
?>
<div class="narrow">
  <div class="panel">
    <div class="eyebrow"><?= h(t('ACCOUNT RECOVERY', 'SOO CELINTA AKOONKA')) ?></div>
    <h1><?= h(t('Forgot Password — Gmail Verification', 'Halmaamay Password-ka — Xaqiijinta Gmail')) ?></h1>
    <p class="note">
      <?= h(t(
          'Enter your Gmail, Email, or Username. If an account matches, a single-use reset link and 6-digit code will be sent ONLY to that account\'s registered Gmail inbox (on your phone/PC).',
          'Geli Gmail-kaaga, Email-kaaga, ama Username-kaaga. Haddii akoonkaagu jiro, link-ga iyo koodh 6-lambar ah waxaa si toos ah loogu diri doonaa GMAIL-KAAGA (taleefankaaga/kombiyuutarkaaga) oo keliya.'
      )) ?>
    </p>

    <?php if (!$smtpReady): ?>
      <div class="alert warn">
        <strong><?= h(t('Gmail SMTP Not Configured Yet:', 'Gmail SMTP Weli Lama Habeynin:')) ?></strong>
        <?= h(t(
            'To send real reset emails to your Gmail inbox, the Owner must save a Gmail address and 16-character Google App Password inside Owner Dashboard → Settings.',
            'Si fariinta reset-ka loogu soo diro Gmail-kaaga, Owner-ku waa inuu ku kaydiyaa Gmail iyo 16-xaraf Google App Password gudaha Owner Dashboard → Settings.'
        )) ?>
      </div>
    <?php endif; ?>

    <?php if ($smtpErrorMsg !== ''): ?>
      <div class="alert error"><?= h($smtpErrorMsg) ?></div>
    <?php endif; ?>

    <?php if ($resetSentNotice): ?>
      <div class="alert success">
        <strong><?= h(t('Check your Gmail inbox!', 'Hubi sanduuqa Gmail-kaaga!')) ?></strong>
        <?= h(t(
            'If an account matches that Gmail/username, a reset link and 6-digit verification code (valid for 20 minutes) were sent to its registered Gmail address. Check Inbox and Spam.',
            'Haddii akoonku jiro, link-ga beddelidda password-ka iyo koodhka 6-da lambar (20 daqiiqo shaqeynaya) waxaa loo diray Gmail-kaaga diiwaangashan. Ka hubi Inbox ama Spam.'
        )) ?>
      </div>
      <div class="form-actions" style="margin-bottom:14px">
        <a href="reset_password.php" class="btn"><?= h(t('Enter 6-Digit Gmail Code', 'Geli Koodhka 6-da Lambar ee Gmail')) ?></a>
        <a href="login.php" class="btn light"><?= h(t('Back to Sign In', 'Ku Noqo Sign In')) ?></a>
      </div>
    <?php endif; ?>

    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <label class="field full"><?= h(t('Registered Gmail / Email or Username *', 'Gmail-kaaga Diiwaangashan ama Username *')) ?>
        <input type="text" name="identifier" value="<?= h($identifierVal) ?>" placeholder="example@gmail.com" required>
      </label>
      <div class="form-actions full">
        <button class="btn" type="submit"><?= h(t('Send Reset Link & Code to Gmail', 'U Dir Link & Koodh Gmail-keyga')) ?></button>
        <a href="reset_password.php" class="btn light"><?= h(t('I Already Have a Code', 'Waxaan Hayaa Koodh')) ?></a>
        <a href="login.php" class="btn outline"><?= h(t('Back to Sign In', 'Ku Noqo Sign In')) ?></a>
      </div>
    </form>
  </div>
</div>
<?php include 'includes/footer.php';

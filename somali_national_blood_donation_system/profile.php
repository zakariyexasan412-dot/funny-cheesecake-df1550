<?php
require 'config.php';
require_login();

$u = me($pdo);
if (!$u) {
    go('logout.php');
}

$groups = blood_groups();
$page_title = t('Your Profile', 'Xogtaada');
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'profile';

    if ($action === 'profile') {
        $name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $gender = $_POST['gender'] ?? '';
        $ageRaw = trim($_POST['age'] ?? '');
        $bg = $_POST['blood_group'] ?? '';
        $avail = isset($_POST['available']) ? 1 : 0;

        $ageVal = $ageRaw === '' ? null : (int)$ageRaw;
        $genderVal = in_array($gender, ['Male', 'Female', 'Other'], true) ? $gender : null;
        $bgVal = in_array($bg, $groups, true) ? $bg : null;

        if (!$name || !$phone || !$city || ($u['role'] === 'donor' && !$bgVal) || ($ageVal !== null && ($ageVal < 16 || $ageVal > 110))) {
            $err = t(
                'Name, phone, and city are required. Donors must choose a blood group, and age must be between 16 and 110.',
                'Magaca, telefoonka, iyo magaalada waa qasab. Dhiig-bixiyuhu waa inuu doortaa nooca dhiigga, da\'duna u dhaxaysaa 16-110.'
            );
        } else {
            $stmt = $pdo->prepare(
                'UPDATE users SET full_name=?, phone=?, city=?, address=?, gender=?, age=?, blood_group=?, available=? WHERE id=?'
            );
            $stmt->execute([
                $name,
                $phone,
                $city,
                $address !== '' ? $address : null,
                $genderVal,
                $ageVal,
                $bgVal,
                $avail,
                (int)$u['id']
            ]);
            flash('success', t('Profile updated successfully.', 'Xogtaada si guul leh ayaa loo cusbooneysiiyey.'));
            go('profile.php');
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $u['password_hash'])) {
            $err = t('Current password is incorrect.', 'Erayga sirta ee hadda jira sax ma aha.');
        } elseif (strlen($newPw) < 8) {
            $err = t('New password must be at least 8 characters.', 'Erayga sirta cusub waa inuu ahaadaa ugu yaraan 8 xaraf.');
        } elseif ($newPw !== $confirm) {
            $err = t('New passwords do not match.', 'Labada eray sir isma waafaqayaan.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')
                ->execute([password_hash($newPw, PASSWORD_DEFAULT), (int)$u['id']]);
            flash('success', t('Password changed successfully.', 'Erayga sirta si guul leh ayaa loo beddelay.'));
            go('profile.php');
        }
    }
    $u = me($pdo);
}

include 'includes/header.php';
?>

<div class="narrow">
  <div class="eyebrow"><?= h(t('ACCOUNT SETTINGS', 'HABAYNTA AKOONKA')) ?></div>
  <h1 class="title"><?= h(t('Update your profile', 'Cusbooneysii xogtaada')) ?></h1>

  <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>

  <div class="panel" style="margin-bottom:20px">
    <h3><?= h(t('Personal Information', 'Xogta Shakhsi ahaaneed')) ?></h3>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <input type="hidden" name="action" value="profile">
      <label class="field full"><?= h(t('Full name', 'Magaca buuxa')) ?>
        <input name="full_name" value="<?= h($u['full_name']) ?>" required>
      </label>
      <label class="field"><?= h(t('Phone', 'Telefoon')) ?>
        <input name="phone" value="<?= h($u['phone']) ?>" required>
      </label>
      <label class="field"><?= h(t('City', 'Magaalo')) ?>
        <input name="city" value="<?= h($u['city']) ?>" required>
      </label>
      <label class="field"><?= h(t('Blood group', 'Nooca dhiigga')) ?>
        <select name="blood_group" <?= $u['role'] === 'donor' ? 'required' : '' ?>>
          <option value=""><?= h(t('Select group', 'Dooro nooca')) ?></option>
          <?php foreach ($groups as $g): ?>
            <option value="<?= $g ?>" <?= $u['blood_group'] === $g ? 'selected' : '' ?>><?= $g ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><?= h(t('Gender', 'Jinsi')) ?>
        <select name="gender">
          <option value="">—</option>
          <?php foreach (['Male', 'Female', 'Other'] as $gn): ?>
            <option value="<?= $gn ?>" <?= $u['gender'] === $gn ? 'selected' : '' ?>><?= $gn ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><?= h(t('Age', 'Da\'da')) ?>
        <input type="number" name="age" min="16" max="110" value="<?= h($u['age'] ?? '') ?>">
      </label>
      <label class="field"><?= h(t('Address', 'Cinwaanka')) ?>
        <input name="address" value="<?= h($u['address'] ?? '') ?>">
      </label>
      <?php if ($u['role'] === 'donor'): ?>
        <label class="field full">
          <span><input type="checkbox" name="available" value="1" style="width:auto" <?= $u['available'] ? 'checked' : '' ?>> <?= h(t('Available to receive blood requests', 'Diyaar u ah inaan helo codsiyada dhiigga')) ?></span>
        </label>
      <?php endif; ?>
      <div class="form-actions">
        <button class="btn"><?= h(t('Save changes', 'Kaydi isbeddelka')) ?></button>
        <a class="btn light" href="dashboard.php"><?= h(t('Back to dashboard', 'Ku noqo boggaaga')) ?></a>
      </div>
    </form>
  </div>

  <div class="panel">
    <h3><?= h(t('Change Password', 'Beddel Erayga Sirta')) ?></h3>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <input type="hidden" name="action" value="password">
      <label class="field full"><?= h(t('Current password', 'Erayga sirta hadda')) ?>
        <input type="password" name="current_password" required>
      </label>
      <label class="field"><?= h(t('New password (8+ characters)', 'Erayga sirta cusub (8+ xaraf)')) ?>
        <input type="password" name="new_password" minlength="8" required>
      </label>
      <label class="field"><?= h(t('Confirm new password', 'Xaqiiji erayga sirta cusub')) ?>
        <input type="password" name="confirm_password" minlength="8" required>
      </label>
      <div class="form-actions">
        <button class="btn navy"><?= h(t('Update password', 'Beddel erayga sirta')) ?></button>
      </div>
    </form>
  </div>
</div>

<?php include 'includes/footer.php'; ?>

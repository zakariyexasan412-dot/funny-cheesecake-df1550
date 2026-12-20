<?php
require 'config.php';

$page_title = t('Register', 'Isdiiwaangeli');
$groups = blood_groups();
$err = '';
$form = [
    'name' => '',
    'username' => '',
    'email' => '',
    'phone' => '',
    'city' => '',
    'role' => 'donor',
    'blood_group' => '',
    'gender' => '',
    'age' => '',
    'address' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $form = [
        'name' => trim($_POST['name'] ?? ''),
        'username' => strtolower(trim($_POST['username'] ?? '')),
        'email' => strtolower(trim($_POST['email'] ?? '')),
        'phone' => trim($_POST['phone'] ?? ''),
        'city' => trim($_POST['city'] ?? ''),
        'role' => $_POST['role'] ?? 'patient',
        'blood_group' => $_POST['blood_group'] ?? '',
        'gender' => $_POST['gender'] ?? '',
        'age' => trim($_POST['age'] ?? ''),
        'address' => trim($_POST['address'] ?? ''),
    ];
    $pw = $_POST['password'] ?? '';
    $ageVal = $form['age'] === '' ? null : (int)$form['age'];
    $genderVal = in_array($form['gender'], ['Male', 'Female', 'Other'], true) ? $form['gender'] : null;
    $bgVal = in_array($form['blood_group'], $groups, true) ? $form['blood_group'] : null;

    if (
        !$form['name'] ||
        !filter_var($form['email'], FILTER_VALIDATE_EMAIL) ||
        !$form['phone'] ||
        !$form['city'] ||
        !in_array($form['role'], ['donor', 'patient'], true) ||
        strlen($pw) < 8 ||
        ($form['role'] === 'donor' && !$bgVal) ||
        ($ageVal !== null && ($ageVal < 16 || $ageVal > 110))
    ) {
        $err = t(
            'Fill all required fields. Donors must select a blood group, and password needs at least 8 characters.',
            'Buuxi dhammaan meelaha muhiimka ah. Dhiig-bixiyuhu waa inuu doortaa nooca dhiigga, erayga sirta ahna ugu yaraan 8 xaraf.'
        );
    } else {
        try {
            $s = $pdo->prepare(
                'INSERT INTO users(full_name,username,email,phone,password_hash,role,city,blood_group,gender,age,address)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?)'
            );
            $s->execute([
                $form['name'],
                $form['username'] !== '' ? $form['username'] : null,
                $form['email'],
                $form['phone'],
                password_hash($pw, PASSWORD_DEFAULT),
                $form['role'],
                $form['city'],
                $bgVal,
                $genderVal,
                $ageVal,
                $form['address'] !== '' ? $form['address'] : null,
            ]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$pdo->lastInsertId();
            $_SESSION['role'] = $form['role'];
            flash('success', t('Account created successfully.', 'Akoonkaaga si guul leh ayaa loo sameeyey.'));
            go('dashboard.php');
        } catch (PDOException $x) {
            $err = t('Email or username is already registered. Please sign in.', 'Email-kan ama Username-kan horay ayaa loo diiwaangeliyey. Fadlan gal.');
        }
    }
}

include 'includes/header.php';
?>

<div class="narrow">
  <div class="eyebrow"><?= h(t('JOIN SOMALI NATIONAL BLOOD', 'KU BIIR SOMALI NATIONAL BLOOD')) ?></div>
  <h1 class="title"><?= h(t('Create your account', 'Samee akoonkaaga')) ?></h1>
  <div class="inline" style="margin:12px 0 16px;padding:8px;background:#fff;border:1px solid var(--line);border-radius:12px">
    <a class="btn sm light" href="login.php"><?= h(t('Sign In (Owner, Staff, Hospital, User)', 'Qeybta Laga Galo (Sign In)')) ?></a>
    <a class="btn sm" href="register.php"><?= h(t('Register Person (Donor / Patient)', 'Diiwaangelin Qof (Dhiig-bixiye / Bukaan)')) ?></a>
    <a class="btn sm light" href="hospital_register.php"><?= h(t('Register Hospital', 'Diiwaangelin Isbitaal')) ?></a>
  </div>
  <div class="panel">
    <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <label class="field"><?= h(t('Full name *', 'Magaca buuxa *')) ?>
        <input name="name" value="<?= h($form['name']) ?>" required>
      </label>
      <label class="field"><?= h(t('Username (for Sign In)', 'Username (ikhtiyaari)')) ?>
        <input name="username" value="<?= h($form['username']) ?>" placeholder="e.g. xasan22">
      </label>
      <label class="field"><?= h(t('Email *', 'Email *')) ?>
        <input type="email" name="email" value="<?= h($form['email']) ?>" required>
      </label>
      <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?>
        <input name="phone" value="<?= h($form['phone']) ?>" required>
      </label>
      <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
        <input name="city" value="<?= h($form['city']) ?>" required>
      </label>
      <label class="field"><?= h(t('Password (8+ characters) *', 'Erayga sirta (8+ xaraf) *')) ?>
        <input type="password" name="password" minlength="8" required>
      </label>
      <label class="field"><?= h(t('Account type *', 'Nooca akoonka *')) ?>
        <select name="role" id="role">
          <option value="donor" <?= $form['role'] === 'donor' ? 'selected' : '' ?>><?= h(t('Donor / Dhiig-bixiye', 'Dhiig-bixiye')) ?></option>
          <option value="patient" <?= $form['role'] === 'patient' ? 'selected' : '' ?>><?= h(t('Patient / Bukaan', 'Bukaan')) ?></option>
        </select>
      </label>
      <label class="field" id="group"><?= h(t('Blood group *', 'Nooca dhiigga *')) ?>
        <select name="blood_group">
          <option value=""><?= h(t('Select group', 'Dooro nooca')) ?></option>
          <?php foreach ($groups as $x): ?>
            <option value="<?= $x ?>" <?= $form['blood_group'] === $x ? 'selected' : '' ?>><?= $x ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><?= h(t('Gender (optional)', 'Jinsi (ikhtiyaari)')) ?>
        <select name="gender">
          <option value="">—</option>
          <?php foreach (['Male', 'Female', 'Other'] as $gn): ?>
            <option value="<?= $gn ?>" <?= $form['gender'] === $gn ? 'selected' : '' ?>><?= $gn ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><?= h(t('Age (optional)', 'Da\'da (ikhtiyaari)')) ?>
        <input type="number" name="age" min="16" max="110" value="<?= h($form['age']) ?>">
      </label>
      <label class="field full"><?= h(t('Address / District (optional)', 'Cinwaanka / Degmada (ikhtiyaari)')) ?>
        <input name="address" value="<?= h($form['address']) ?>">
      </label>
      <div class="form-actions">
        <button class="btn"><?= h(t('Create account', 'Samee akoonka')) ?></button>
        <a href="hospital_register.php" class="btn light"><?= h(t('Register as Hospital', 'Isbitaal ahaan isku diiwaangeli')) ?></a>
        <a href="login.php" class="note"><?= h(t('Already registered? Sign in', 'Horay ma u diiwaangashanayd? Gal')) ?></a>
      </div>
    </form>
  </div>
</div>

<?php include 'includes/footer.php'; ?>

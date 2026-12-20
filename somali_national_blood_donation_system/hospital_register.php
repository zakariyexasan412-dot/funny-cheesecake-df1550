<?php
require 'config.php';

$page_title = t('Hospital Registration', 'Diiwaangelinta Isbitaalka');
$issuingOpts = hospital_issuing_options();
$err = '';
$form = [
    'hospital_name' => '',
    'city' => 'Mogadishu',
    'district' => '',
    'address' => '',
    'phone' => '',
    'username' => '',
    'email' => '',
    'working_hours' => 'Open 24/7 (Blood Bank Desk: 24 Hours)',
    'yearly_served_stats' => '2024: 0 | 2025: 0 | 2026: 0',
    'image_url' => '',
    'issuing_methods' => ['Direct Blood Bank Pickup', '24/7 Emergency Issuance'],
    'issuing_notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $form = [
        'hospital_name' => trim($_POST['hospital_name'] ?? ''),
        'city' => trim($_POST['city'] ?? ''),
        'district' => trim($_POST['district'] ?? ''),
        'address' => trim($_POST['address'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'username' => strtolower(trim($_POST['username'] ?? '')),
        'email' => strtolower(trim($_POST['email'] ?? '')),
        'working_hours' => trim($_POST['working_hours'] ?? ''),
        'yearly_served_stats' => trim($_POST['yearly_served_stats'] ?? ''),
        'image_url' => trim($_POST['image_url'] ?? ''),
        'issuing_methods' => $_POST['issuing_methods'] ?? [],
        'issuing_notes' => trim($_POST['issuing_notes'] ?? ''),
    ];
    $pw = $_POST['password'] ?? '';
    $selectedMethods = array_values(array_intersect((array)$form['issuing_methods'], array_keys($issuingOpts)));

    if (
        !$form['hospital_name'] ||
        !$form['city'] ||
        !$form['phone'] ||
        !filter_var($form['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($pw) < 8 ||
        empty($selectedMethods)
    ) {
        $err = t(
            'Please complete hospital name, city, phone, valid email, password (8+ chars), and at least one blood issuing method.',
            'Fadlan buuxi magaca isbitaalka, magaalada, telefoonka, email sax ah, eray sir ah (8+ xaraf), iyo ugu yaraan hal hab oo dhiigga loo bixiyo.'
        );
    } else {
        try {
            $pdo->beginTransaction();
            $uStmt = $pdo->prepare(
                'INSERT INTO users(full_name,username,email,phone,password_hash,role,city,address,available) VALUES(?,?,?,?,?,?,?,?,1)'
            );
            $uStmt->execute([
                $form['hospital_name'],
                $form['username'] !== '' ? $form['username'] : null,
                $form['email'],
                $form['phone'],
                password_hash($pw, PASSWORD_DEFAULT),
                'hospital',
                $form['city'],
                $form['address'] !== '' ? $form['address'] : null,
            ]);
            $userId = (int)$pdo->lastInsertId();

            $hStmt = $pdo->prepare(
                'INSERT INTO hospitals(name,city,district,address,phone,email,working_hours,yearly_served_stats,image_url,issuing_methods,issuing_notes,owner_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $hStmt->execute([
                $form['hospital_name'],
                $form['city'],
                $form['district'] !== '' ? $form['district'] : null,
                $form['address'] !== '' ? $form['address'] : null,
                $form['phone'],
                $form['email'],
                $form['working_hours'] !== '' ? $form['working_hours'] : 'Open 24/7',
                $form['yearly_served_stats'] !== '' ? $form['yearly_served_stats'] : null,
                $form['image_url'] !== '' ? $form['image_url'] : null,
                implode(',', $selectedMethods),
                $form['issuing_notes'] !== '' ? $form['issuing_notes'] : null,
                $userId,
            ]);
            $hospitalId = (int)$pdo->lastInsertId();

            $pdo->prepare('UPDATE users SET hospital_id=? WHERE id=?')->execute([$hospitalId, $userId]);
            $pdo->commit();
            log_activity($pdo, $userId, 'hospital', 'hospital_registered', 'hospital', $hospitalId, "Registered hospital {$form['hospital_name']}");

            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            $_SESSION['role'] = 'hospital';
            flash('success', t(
                'Hospital registered successfully! You can now declare blood you have, blood you need, and manage patient/donor requests.',
                'Isbitaalka si guul leh ayaa loo diiwaangeliyey! Hadda waxaad caddeyn kartaa dhiigga aad hayso, dhiigga aad u baahan tahay, iyo codsiyada.'
            ));
            go('dashboard.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $err = t(
                'Hospital name or email is already registered.',
                'Magaca isbitaalka ama email-kan horay ayaa loo diiwaangeliyey.'
            );
        }
    }
}

include 'includes/header.php';
?>

<div class="narrow">
  <div class="eyebrow"><?= h(t('HOSPITAL PORTAL', 'QAYBTA ISBITAALADA')) ?></div>
  <h1 class="title"><?= h(t('Register Your Hospital Blood Bank', 'Diiwaangeli Bangiga Dhiigga ee Isbitaalkaaga')) ?></h1>
  <div class="inline" style="margin:12px 0 16px;padding:8px;background:#fff;border:1px solid var(--line);border-radius:12px">
    <a class="btn sm light" href="login.php"><?= h(t('Sign In (Owner, Staff, Hospital, User)', 'Qeybta Laga Galo (Sign In)')) ?></a>
    <a class="btn sm light" href="register.php"><?= h(t('Register Person (Donor / Patient)', 'Diiwaangelin Qof (Dhiig-bixiye / Bukaan)')) ?></a>
    <a class="btn sm" href="hospital_register.php"><?= h(t('Register Hospital', 'Diiwaangelin Isbitaal')) ?></a>
  </div>
  <p class="lead"><?= h(t('Hospitals can register here to publish available blood stock, announce urgently needed blood types, specify how blood is issued, and accept donor deposits or patient blood orders.', 'Isbitaalada waxay halkan iska diiwaangelin karaan si ay u soo bandhigaan dhiigga ay hayaan, dhiigga ay u baahan yihiin, hababka ay ku bixiyaan, iyo inay ka helaan dhiig-dhigis ama dalabka bukaanka.')) ?></p>

  <div class="panel">
    <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <label class="field full"><?= h(t('Hospital Name *', 'Magaca Isbitaalka *')) ?>
        <input name="hospital_name" value="<?= h($form['hospital_name']) ?>" required placeholder="e.g. Kalkaal Specialty Hospital">
      </label>
      <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
        <input name="city" value="<?= h($form['city']) ?>" required>
      </label>
      <label class="field"><?= h(t('District / Area *', 'Degmada / Aagga *')) ?>
        <input name="district" value="<?= h($form['district']) ?>" required placeholder="e.g. Hodan, Wadajir">
      </label>
      <label class="field"><?= h(t('Hospital Phone *', 'Telefoonka Isbitaalka *')) ?>
        <input name="phone" value="<?= h($form['phone']) ?>" required placeholder="+252 61 ...">
      </label>
      <label class="field"><?= h(t('Username (optional)', 'Username (ikhtiyaari)')) ?>
        <input name="username" value="<?= h($form['username']) ?>" placeholder="e.g. kalkaal">
      </label>
      <label class="field"><?= h(t('Official Email *', 'Email-ka Rasmiga ah *')) ?>
        <input type="email" name="email" value="<?= h($form['email']) ?>" required>
      </label>
      <label class="field"><?= h(t('Password (8+ characters) *', 'Erayga sirta (8+ xaraf) *')) ?>
        <input type="password" name="password" minlength="8" required>
      </label>
      <label class="field"><?= h(t('Hospital Photo URL (optional)', 'Link-ga Sawirka Isbitaalka (ikhtiyaari)')) ?>
        <input name="image_url" value="<?= h($form['image_url']) ?>" placeholder="https://... (auto visual if empty)">
      </label>
      <label class="field"><?= h(t('Blood Bank Working Hours *', 'Saacadaha Shaqada ee Dhiigga La Helo *')) ?>
        <input name="working_hours" value="<?= h($form['working_hours']) ?>" required placeholder="e.g. Open 24/7 or 7:00 AM – 10:00 PM">
      </label>
      <label class="field"><?= h(t('People Given Blood (Recent Years)', 'Tirada Dadka Dhiigga La Siiyey Sanadihii Dambe')) ?>
        <input name="yearly_served_stats" value="<?= h($form['yearly_served_stats']) ?>" placeholder="e.g. 2024: 180 | 2025: 240 | 2026: 310">
      </label>
      <label class="field full"><?= h(t('Hospital Full Address', 'Cinwaanka Buuxa ee Isbitaalka')) ?>
        <input name="address" value="<?= h($form['address']) ?>" placeholder="<?= h(t('Street, District, Landmark', 'Waddada, Degmada, Tilmaanta')) ?>">
      </label>

      <div class="field full">
        <span><?= h(t('Blood Issuing Methods * (How patients/hospitals can receive blood from you)', 'Qaababka aad Dhiigga ku Bixiso *')) ?></span>
        <div class="kv-grid" style="margin:6px 0">
          <?php foreach ($issuingOpts as $optVal => $optLabel): ?>
            <label style="display:flex;gap:8px;align-items:center;font-weight:600;background:var(--soft);padding:10px;border-radius:8px;cursor:pointer">
              <input type="checkbox" name="issuing_methods[]" value="<?= h($optVal) ?>" style="width:auto"
                <?= in_array($optVal, (array)$form['issuing_methods'], true) ? 'checked' : '' ?>>
              <span><?= h($optLabel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <label class="field full"><?= h(t('Issuing Requirements & Instructions', 'Shuruudaha & Faahfaahinta Bixinta Dhiigga')) ?>
        <textarea name="issuing_notes" rows="3" placeholder="<?= h(t('e.g. Lab crossmatching required, bring physician request form, open 24/7...', 'Tusaale: Waxaa loo baahan yahay warqadda dhakhtarka, baaritaan shaybaar, 24/7 ayaan furan nahay...')) ?>"><?= h($form['issuing_notes']) ?></textarea>
      </label>

      <div class="form-actions">
        <button class="btn"><?= h(t('Register Hospital', 'Diiwaangeli Isbitaalka')) ?></button>
        <a class="btn light" href="hospital_blood.php"><?= h(t('View All Hospitals', 'Eeg Dhammaan Isbitaalada')) ?></a>
        <a class="note" href="login.php"><?= h(t('Already registered? Sign in', 'Horay ma u diiwaangashanayd? Gal')) ?></a>
      </div>
    </form>
  </div>
</div>

<?php include 'includes/footer.php'; ?>

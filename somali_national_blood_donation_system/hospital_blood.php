<?php
require 'config.php';

$groups = blood_groups();
$issuingOpts = hospital_issuing_options();
$u = me($pdo);
$isAdmin = $u && is_admin_or_owner();
$myHospitalId = ($u && $u['role'] === 'hospital') ? (int)$u['hospital_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'update_stock';

    if ($action === 'deposit_blood') {
        $hid = (int)($_POST['hospital_id'] ?? 0);
        $dName = trim($_POST['donor_name'] ?? '');
        $dPhone = trim($_POST['donor_phone'] ?? '');
        $dEmail = strtolower(trim($_POST['donor_email'] ?? ''));
        $dCity = trim($_POST['donor_city'] ?? 'Mogadishu');
        $dAgeRaw = trim($_POST['donor_age'] ?? '');
        $dAge = $dAgeRaw === '' ? null : (int)$dAgeRaw;
        $dGender = trim($_POST['donor_gender'] ?? '');
        $dAddr = trim($_POST['donor_address'] ?? '');
        $bg = $_POST['blood_group'] ?? '';
        $units = (int)($_POST['units'] ?? 1);
        $prefDate = $_POST['preferred_date'] ?? date('Y-m-d');
        $notes = trim($_POST['notes'] ?? '');
        $confirmDonor = isset($_POST['confirm_have_blood']);
        $alsoPublic = isset($_POST['also_public']);

        if (!$hid || !$dName || !$dPhone || !$dAddr || !in_array($bg, $groups, true) || $units < 1 || $units > 10 || !$prefDate || !$confirmDonor) {
            flash('error', t('Please complete your full donor details, district, blood group, and confirm that you have this blood to donate.', 'Fadlan buuxi xogtaada oo dhammaystiran, degmada, nooca dhiigga, oo caddee in aad dhiiggan hayso bixinaysona.'));
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO hospital_donations(hospital_id,donor_user_id,donor_name,donor_phone,donor_email,donor_city,donor_age,donor_gender,donor_address,blood_group,units,preferred_date,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $hid, $u ? (int)$u['id'] : null, $dName, $dPhone,
                $dEmail !== '' ? $dEmail : null,
                $dCity !== '' ? $dCity : 'Mogadishu',
                $dAge,
                $dGender !== '' ? $dGender : null,
                $dAddr,
                $bg, $units, $prefDate, $notes !== '' ? $notes : null
            ]);
            if ($alsoPublic) {
                $pdo->prepare(
                    'INSERT INTO donor_offers(donor_user_id,donor_name,donor_phone,donor_email,blood_group,city,district,age,gender,address,notes,is_active) VALUES(?,?,?,?,?,?,?,?,?,?,?,1)'
                )->execute([
                    $u ? (int)$u['id'] : null, $dName, $dPhone,
                    $dEmail !== '' ? $dEmail : null,
                    $bg, $dCity !== '' ? $dCity : 'Mogadishu', $dAddr,
                    $dAge, $dGender !== '' ? $dGender : null, $dAddr,
                    $notes !== '' ? $notes : t('Confirmed blood donor ready to donate.', 'Dhiig-bixiye xaqiijiyey inuu dhiig bixinayo.')
                ]);
            }
            flash('success', $alsoPublic
                ? t('Confirmed! Your full donor details were sent to the hospital AND published publicly on the website.', 'La xaqiijiyey! Xogtaada dhiig-bixiyaha waxaa loo diray isbitaalka, website-ka guudna waa la soo dhigay.')
                : t('Confirmed! Your full donor details & blood donation offer were sent to the hospital.', 'La xaqiijiyey! Xogtaada oo dhammaystiran iyo ballanta dhiig-bixinta waxaa loo diray isbitaalka.'));
        }
        go('hospital_blood.php#h-' . $hid);
    } elseif ($action === 'request_blood') {
        $hid = (int)($_POST['hospital_id'] ?? 0);
        $pName = trim($_POST['patient_name'] ?? ($u['full_name'] ?? ''));
        $pPhone = trim($_POST['patient_phone'] ?? ($u['phone'] ?? ''));
        $pEmail = strtolower(trim($_POST['patient_email'] ?? ($u['email'] ?? '')));
        $pCity = trim($_POST['patient_city'] ?? ($u['city'] ?? ''));
        $pAddress = trim($_POST['patient_address'] ?? ($u['address'] ?? ''));
        $pReason = trim($_POST['reason'] ?? '');
        $pPass = $_POST['patient_password'] ?? '';
        $bg = $_POST['blood_group'] ?? '';
        $units = (int)($_POST['units'] ?? 1);
        $method = trim($_POST['issuing_method'] ?? '');
        $urgency = $_POST['urgency'] ?? 'urgent';
        $neededDate = $_POST['needed_date'] ?? date('Y-m-d');
        $notes = trim($_POST['notes'] ?? '');
        $isPrivate = isset($_POST['is_private']) ? 1 : 0;

        if (
            !$hid || !$pName || !$pPhone || !$pAddress || !$pReason ||
            !in_array($bg, $groups, true) ||
            $units < 1 || $units > 20 ||
            !in_array($urgency, ['routine', 'urgent', 'emergency'], true) ||
            !$neededDate
        ) {
            flash('error', t('Please complete all required fields including your location and why you need the blood.', 'Fadlan buuxi dhammaan xogta muhiimka ah oo ay ku jiraan halka aad joogto iyo waxa aad dhiigga uga baahan tahay.'));
        } else {
            $patientUserId = $u ? (int)$u['id'] : null;
            $createdTempPw = '';
            if (!$patientUserId && $pEmail !== '' && filter_var($pEmail, FILTER_VALIDATE_EMAIL)) {
                $existing = $pdo->prepare('SELECT id FROM users WHERE email=?');
                $existing->execute([$pEmail]);
                $exRow = $existing->fetch();
                if ($exRow) {
                    flash('error', t('That email already has an account. Please sign in first to submit under your account.', 'Email-kan horay ayuu akoon u lahaa. Fadlan marka hore gal akoonkaaga.'));
                    go('login.php');
                } else {
                    if ($pPass !== '' && strlen($pPass) < 8) {
                        flash('error', t('Password must be at least 8 characters.', 'Erayga sirta waa inuu ahaadaa ugu yaraan 8 xaraf.'));
                        go('hospital_blood.php#h-' . $hid);
                    }
                    if ($pPass !== '') {
                        $pwToUse = $pPass;
                    } else {
                        $createdTempPw = bin2hex(random_bytes(5)) . 'A1';
                        $pwToUse = $createdTempPw;
                    }
                    $regStmt = $pdo->prepare(
                        'INSERT INTO users(full_name,email,phone,password_hash,role,city,blood_group,address,hospital_id,available) VALUES(?,?,?,?,?,?,?,?,?,0)'
                    );
                    $regStmt->execute([
                        $pName, $pEmail, $pPhone, password_hash($pwToUse, PASSWORD_DEFAULT),
                        'patient', $pCity !== '' ? $pCity : 'Mogadishu', $bg,
                        $pAddress !== '' ? $pAddress : null, $hid
                    ]);
                    $patientUserId = (int)$pdo->lastInsertId();
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $patientUserId;
                    $_SESSION['role'] = 'patient';
                }
            }
            $stmt = $pdo->prepare(
                'INSERT INTO hospital_patient_requests(hospital_id,patient_user_id,patient_name,patient_phone,patient_email,patient_city,patient_address,reason,blood_group,units,issuing_method,urgency,needed_date,notes,is_private) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $hid, $patientUserId, $pName, $pPhone,
                $pEmail !== '' ? $pEmail : null,
                $pCity !== '' ? $pCity : null,
                $pAddress !== '' ? $pAddress : null,
                $pReason,
                $bg, $units, $method !== '' ? $method : null,
                $urgency, $neededDate, $notes !== '' ? $notes : null, $isPrivate
            ]);
            $flashText = $isPrivate
                ? t('Private request sent ONLY to this hospital. No one else can see it.', 'Codsigaaga gaarka ah waxaa loo diray KELIYA isbitaalkan. Cid kale ma arki karto.')
                : t('You are registered at this hospital and your blood request has been submitted!', 'Isbitaalkan ayaad iska diiwaangelisay, dalabkaaga dhiiggana waa la diray!');
            if ($createdTempPw !== '') {
                $flashText .= ' ' . t('Temporary password (save now):', 'Erayga sirta ku-meel-gaarka ah:') . ' ' . $createdTempPw;
            }
            flash('success', $flashText);
        }
        go('hospital_blood.php#h-' . $hid);
    } elseif ($action === 'add_hospital') {
        require_role('admin');
        $name = trim($_POST['name'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $methods = array_values(array_intersect((array)($_POST['issuing_methods'] ?? []), array_keys($issuingOpts)));
        $issuingNotes = trim($_POST['issuing_notes'] ?? '');
        if (!$name || !$city) {
            flash('error', t('Hospital name and city are required.', 'Magaca isbitaalka iyo magaalada waa qasab.'));
        } else {
            try {
                $pdo->prepare('INSERT INTO hospitals(name,city,address,phone,issuing_methods,issuing_notes) VALUES(?,?,?,?,?,?)')
                    ->execute([
                        $name, $city,
                        $address !== '' ? $address : null,
                        $phone !== '' ? $phone : null,
                        $methods ? implode(',', $methods) : 'Direct Blood Bank Pickup',
                        $issuingNotes !== '' ? $issuingNotes : null
                    ]);
                flash('success', t('Hospital added successfully.', 'Isbitaalka si guul leh ayaa loogu daray.'));
            } catch (PDOException $e) {
                flash('error', t('A hospital with that name already exists.', 'Isbitaal magacan leh horay ayuu u jiray.'));
            }
        }
        go('hospital_blood.php');
    } elseif ($action === 'delete_hospital') {
        require_role('admin');
        $hid = (int)($_POST['hospital_id'] ?? 0);
        if ($hid > 0) {
            $pdo->prepare('DELETE FROM hospitals WHERE id=?')->execute([$hid]);
            flash('success', t('Hospital removed.', 'Isbitaalka waa la tirtiray.'));
        }
        go('hospital_blood.php');
    } elseif ($action === 'update_stock' || $action === 'add_stock' || $action === 'update_need' || $action === 'update_methods') {
        require_login();
        $hid = (int)($_POST['hospital_id'] ?? 0);
        $canManage = $isAdmin || ($myHospitalId > 0 && $myHospitalId === $hid);
        if (!$canManage) {
            http_response_code(403);
            exit('Access denied');
        }

        if ($action === 'add_stock') {
            if (!consume_form_nonce($_POST['form_nonce'] ?? '')) {
                flash('error', t('Duplicate submission blocked.', 'Diris ku-celcelis ah waa laga hortagay.'));
                go('hospital_blood.php#h-' . $hid);
            }
            $group = $_POST['blood_group'] ?? '';
            $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
            $res = tx_hospital_add_stock($pdo, $hid, $group, $units === false ? -1 : (int)$units, (int)$u['id'], $u['role']);
            flash($res['ok'] ? 'success' : 'error', $res['msg']);
        } elseif ($action === 'update_stock') {
            if (!consume_form_nonce($_POST['form_nonce'] ?? '')) {
                flash('error', t('Duplicate submission blocked.', 'Diris ku-celcelis ah waa laga hortagay.'));
                go('hospital_blood.php#h-' . $hid);
            }
            $group = $_POST['blood_group'] ?? '';
            $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
            $res = tx_hospital_set_stock($pdo, $hid, $group, $units === false ? -1 : (int)$units, (int)$u['id'], $u['role']);
            flash($res['ok'] ? 'success' : 'error', $res['msg']);
        } elseif ($action === 'update_need') {
            $group = $_POST['blood_group'] ?? '';
            $unitsNeeded = filter_var($_POST['units_needed'] ?? null, FILTER_VALIDATE_INT);
            $urgency = $_POST['urgency'] ?? 'urgent';
            $notes = trim($_POST['notes'] ?? '');
            if (!in_array($group, $groups, true) || $unitsNeeded === false || $unitsNeeded < 0 || $unitsNeeded > 10000 || !in_array($urgency, ['routine', 'urgent', 'emergency'], true)) {
                flash('error', t('Please enter a valid blood group and needed unit count.', 'Fadlan geli xog sax ah oo ku saabsan baahida dhiigga.'));
                go('hospital_blood.php#h-' . $hid);
            }
            if ($unitsNeeded === 0) {
                $pdo->prepare('DELETE FROM hospital_blood_needs WHERE hospital_id=? AND blood_group=?')->execute([$hid, $group]);
            } else {
                $pdo->prepare(
                    'INSERT INTO hospital_blood_needs(hospital_id,blood_group,units_needed,urgency,notes,updated_at) VALUES(?,?,?,?,?,NOW())
                     ON DUPLICATE KEY UPDATE units_needed=VALUES(units_needed),urgency=VALUES(urgency),notes=VALUES(notes),updated_at=NOW()'
                )->execute([$hid, $group, $unitsNeeded, $urgency, $notes !== '' ? $notes : null]);
            }
            flash('success', t('Hospital blood needs updated.', 'Baahida dhiigga ee isbitaalka waa la cusbooneysiiyey.'));
        } elseif ($action === 'update_methods') {
            $methods = array_values(array_intersect((array)($_POST['issuing_methods'] ?? []), array_keys($issuingOpts)));
            $issuingNotes = trim($_POST['issuing_notes'] ?? '');
            $workingHours = trim($_POST['working_hours'] ?? '');
            $yearlyStats = trim($_POST['yearly_served_stats'] ?? '');
            $pdo->prepare('UPDATE hospitals SET issuing_methods=?, issuing_notes=?, working_hours=?, yearly_served_stats=? WHERE id=?')
                ->execute([
                    $methods ? implode(',', $methods) : null,
                    $issuingNotes !== '' ? $issuingNotes : null,
                    $workingHours !== '' ? $workingHours : null,
                    $yearlyStats !== '' ? $yearlyStats : null,
                    $hid
                ]);
            flash('success', t('Hospital public profile and issuing methods updated.', 'Xogta isbitaalka iyo hababka bixinta dhiigga waa la cusbooneysiiyey.'));
        }
        go('hospital_blood.php#h-' . $hid);
    }
}

$selected = $_GET['blood_group'] ?? '';
if ($selected !== '' && !in_array($selected, $groups, true)) {
    $selected = '';
}
$cityFilter = trim($_GET['city'] ?? '');
$modeFilter = $_GET['mode'] ?? '';

$hospSql = 'SELECT * FROM hospitals WHERE 1=1';
$hospArgs = [];
if ($cityFilter !== '') {
    $hospSql .= ' AND city LIKE ?';
    $hospArgs[] = '%' . $cityFilter . '%';
}
$hospSql .= ' ORDER BY name';
$hStmt = $pdo->prepare($hospSql);
$hStmt->execute($hospArgs);
$hospitals = $hStmt->fetchAll();

$page_title = t('Hospital Blood Banks', 'Bangiyada Dhiigga Isbitaalada');
include 'includes/header.php';
?>

<div class="headrow">
  <div>
    <div class="eyebrow"><?= h(t('HOSPITAL BLOOD BANK DIRECTORY', 'DIIWAANKA BANGIYADA DHIIGGA ISBITAALADA')) ?></div>
    <h1 class="title"><?= h(t('Hospitals: Blood Stock, Needs & Issuing', 'Isbitaalada: Dhiigga Yaalla, Baahida & Qaabka Bixinta')) ?></h1>
    <p class="note"><?= h(t('See what blood each hospital has, what blood they urgently need, how they issue blood, and either deposit blood at any hospital or request blood for a patient.', 'Arag dhiigga uu isbitaal walba hayo, dhiigga uu u baahan yahay, qaababka uu ku bixiyo, kadibna dhiig dhig ama bukaanka uga dalbo isbitaalkii aad rabto.')) ?></p>
  </div>
  <div class="inline">
    <a class="btn" href="hospital_register.php">+ <?= h(t('Register Your Hospital', 'Diiwaangeli Isbitaalkaaga')) ?></a>
  </div>
</div>

<?php if ($isAdmin): ?>
  <div class="panel" style="margin-bottom:22px">
    <h3>+ <?= h(t('Admin: Add New Hospital', 'Admin: Ku dar Isbitaal Cusub')) ?></h3>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <input type="hidden" name="action" value="add_hospital">
      <label class="field"><?= h(t('Hospital name *', 'Magaca isbitaalka *')) ?>
        <input name="name" required placeholder="e.g. Erdogan Hospital">
      </label>
      <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
        <input name="city" required value="Mogadishu">
      </label>
      <label class="field"><?= h(t('Address', 'Cinwaan')) ?>
        <input name="address" placeholder="<?= h(t('District / Street', 'Degmada / Waddada')) ?>">
      </label>
      <label class="field"><?= h(t('Phone', 'Telefoon')) ?>
        <input name="phone" placeholder="+252 ...">
      </label>
      <div class="field full">
        <span><?= h(t('Issuing Methods', 'Hababka Bixinta Dhiigga')) ?></span>
        <div class="inline" style="margin-top:4px">
          <?php foreach ($issuingOpts as $ov => $ol): ?>
            <label style="font-size:12px;font-weight:600"><input type="checkbox" name="issuing_methods[]" value="<?= h($ov) ?>" style="width:auto" <?= $ov === 'Direct Blood Bank Pickup' ? 'checked' : '' ?>> <?= h($ol) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <label class="field full"><?= h(t('Issuing Notes', 'Faahfaahinta Bixinta')) ?>
        <input name="issuing_notes" placeholder="<?= h(t('Requirements or opening hours', 'Shuruudaha ama saacadaha')) ?>">
      </label>
      <div class="form-actions">
        <button class="btn sm"><?= h(t('Add Hospital', 'Ku dar Isbitaalka')) ?></button>
      </div>
    </form>
  </div>
<?php endif; ?>

<form class="filter" method="get">
  <select name="blood_group">
    <option value=""><?= h(t('All blood groups', 'Dhammaan noocyada dhiigga')) ?></option>
    <?php foreach ($groups as $g): ?>
      <option value="<?= h($g) ?>" <?= $selected === $g ? 'selected' : '' ?>><?= h($g) ?></option>
    <?php endforeach; ?>
  </select>
  <input name="city" value="<?= h($cityFilter) ?>" placeholder="<?= h(t('Filter by city...', 'Ku shaandhee magaalada...')) ?>">
  <select name="mode">
    <option value=""><?= h(t('Show all hospitals', 'Muuji dhammaan isbitaalada')) ?></option>
    <option value="has_needs" <?= $modeFilter === 'has_needs' ? 'selected' : '' ?>><?= h(t('Hospitals needing blood', 'Isbitaalada dhiigga u baahan')) ?></option>
    <option value="has_stock" <?= $modeFilter === 'has_stock' ? 'selected' : '' ?>><?= h(t('Hospitals with stock available', 'Isbitaalada dhiig haya')) ?></option>
  </select>
  <button class="btn"><?= h(t('Search', 'Raadi')) ?></button>
  <a class="btn light" href="hospital_blood.php"><?= h(t('Reset', 'Dib u deji')) ?></a>
</form>

<?php if (!$hospitals): ?>
  <div class="empty"><?= h(t('No hospitals match your filter.', 'Isbitaal lagama helin raadintaada.')) ?></div>
<?php else: ?>
  <div style="display:flex;flex-direction:column;gap:22px">
    <?php
    $shown = 0;
    foreach ($hospitals as $hospital):
        $hid = (int)$hospital['id'];
        $canManage = $isAdmin || ($myHospitalId > 0 && $myHospitalId === $hid);

        $stockStmt = $pdo->prepare(
            'SELECT blood_group, units, updated_at FROM hospital_blood_stock WHERE hospital_id=?' .
            ($selected !== '' ? ' AND blood_group=?' : '') .
            ' ORDER BY blood_group'
        );
        $args = [$hid];
        if ($selected !== '') {
            $args[] = $selected;
        }
        $stockStmt->execute($args);
        $stocks = $stockStmt->fetchAll();

        $needStmt = $pdo->prepare(
            'SELECT blood_group, units_needed, urgency, notes, updated_at FROM hospital_blood_needs WHERE hospital_id=? AND units_needed > 0' .
            ($selected !== '' ? ' AND blood_group=?' : '') .
            " ORDER BY FIELD(urgency,'emergency','urgent','routine'), blood_group"
        );
        $needStmt->execute($args);
        $needs = $needStmt->fetchAll();

        $totalAvailableUnits = array_sum(array_map(fn($x) => (int)$x['units'], $stocks));
        if ($modeFilter === 'has_needs' && !$needs) continue;
        if ($modeFilter === 'has_stock' && $totalAvailableUnits <= 0) continue;
        $shown++;

        $methodsList = array_filter(array_map('trim', explode(',', (string)($hospital['issuing_methods'] ?? ''))));
        $hospImg = hospital_photo_src($hospital['image_url'] ?? null, $hospital['name'], trim((!empty($hospital['district']) ? $hospital['district'] . ', ' : '') . $hospital['city']));

        $liveServedStmt = $pdo->prepare("SELECT COUNT(*) FROM hospital_patient_requests WHERE hospital_id=? AND status IN ('partial','fulfilled') AND units_given > 0");
        $liveServedStmt->execute([$hid]);
        $liveServedCount = (int)$liveServedStmt->fetchColumn();
        ?>
        <article class="hosp-card" id="h-<?= $hid ?>">
          <div class="hosp-top">
            <img src="<?= h($hospImg) ?>" alt="<?= h($hospital['name']) ?>" class="hosp-thumb">
            <div>
              <div class="hosp-title-row">
                <h2><?= h($hospital['name']) ?></h2>
                <span class="pill accepted"><?= h(t('Blood Bank', 'Bangiga Dhiigga')) ?></span>
              </div>
              <div class="hosp-meta-row">
                <span class="info-chip">📍 <?= !empty($hospital['district']) ? h($hospital['district']) . ', ' : '' ?><?= h($hospital['city']) ?><?= !empty($hospital['address']) ? ' — ' . h($hospital['address']) : '' ?></span>
                <?php if (!empty($hospital['phone'])): ?>
                  <span class="info-chip">☎ <a href="tel:<?= h($hospital['phone']) ?>"><?= h($hospital['phone']) ?></a></span>
                <?php endif; ?>
                <span class="info-chip">🕒 <?= h($hospital['working_hours'] ?: t('Open 24/7 (Contact Blood Bank)', 'Furan 24/7')) ?></span>
              </div>
            </div>
            <div class="hosp-actions">
              <?php if ($isAdmin): ?>
                <form method="post" onsubmit="return confirm('<?= h(t('Remove this hospital?', 'Ma tirtirtaa isbitaalkan?')) ?>')">
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <input type="hidden" name="action" value="delete_hospital">
                  <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                  <button class="btn sm light" style="color:#b4233b"><?= h(t('Delete Hospital', 'Tirtir')) ?></button>
                </form>
              <?php endif; ?>
            </div>
          </div>

          <div class="hosp-kpis">
            <div class="hosp-kpi">
              <small><?= h(t('AVAILABLE BLOOD STOCK', 'WADARTA DHIIGGA YAALLA')) ?></small>
              <strong><?= $totalAvailableUnits ?> <?= h(t('units available', 'cutub diyaar ah')) ?></strong>
            </div>
            <div class="hosp-kpi">
              <small><?= h(t('URGENT NEEDS', 'BAAHIYADA DEGDEGGA AH')) ?></small>
              <strong><?= count($needs) ?> <?= h(t('blood type(s) needed', 'nooc oo la rabo')) ?></strong>
            </div>
            <div class="hosp-kpi highlight">
              <small><?= h(t('People Given Blood (Recent Years)', 'Tirada Dadka Dhiigga La Siiyey Sanadihii Dambe')) ?></small>
              <strong><?= h($hospital['yearly_served_stats'] ?: t('Record starting this year', 'Diiwaanka sanadkan')) ?></strong>
              <div style="margin-top:4px"><span class="pill accepted">+<?= $liveServedCount ?> <?= h(t('confirmed online', 'online lagu xaqiijiyey')) ?></span></div>
            </div>
          </div>

          <div class="hosp-panels">
            <!-- BLOOD AVAILABLE -->
            <div class="hosp-panel-box">
              <div class="hosp-panel-head">
                <small><?= h(t('Available Blood Inventory', 'Dhiigga Yaalla (Keydka)')) ?></small>
                <span class="pill"><?= count($stocks) ?> <?= h(t('groups', 'nooc')) ?></span>
              </div>
              <?php if (!$stocks): ?>
                <p class="note" style="margin:0"><?= h(t('Stock information has not yet been updated.', 'Xogta keydka weli lama cusbooneysiin.')) ?></p>
              <?php else: ?>
                <div class="hb-grid">
                  <?php foreach ($stocks as $stock): ?>
                    <div class="hb-tile <?= (int)$stock['units'] > 0 ? '' : 'zero' ?>">
                      <b><?= h($stock['blood_group']) ?></b>
                      <span><?= h($stock['units']) ?> <?= h(t('u', 'cutub')) ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- BLOOD NEEDED -->
            <div class="hosp-panel-box">
              <div class="hosp-panel-head">
                <small><?= h(t('Blood Needed by Hospital', 'Dhiigga uu Isbitaalku U Baahan Yahay')) ?></small>
                <span class="pill <?= $needs ? 'pending' : 'accepted' ?>"><?= count($needs) ?></span>
              </div>
              <?php if (!$needs): ?>
                <p class="note" style="margin:0"><?= h(t('No urgent blood shortages currently declared.', 'Baahi degdeg ah oo dhiig ah hadda laguma dhawaaqin.')) ?></p>
              <?php else: ?>
                <div class="hn-list">
                  <?php foreach ($needs as $nd): ?>
                    <div class="hn-item <?= h($nd['urgency']) ?>">
                      <div>
                        <span class="blood-badge" style="min-width:38px;height:28px;font-size:13px"><?= h($nd['blood_group']) ?></span>
                        <b style="margin-left:8px;color:var(--navy)"><?= (int)$nd['units_needed'] ?> <?= h(t('units needed', 'cutub la rabo')) ?></b>
                        <?= !empty($nd['notes']) ? '<div class="note" style="margin-top:3px">' . h($nd['notes']) . '</div>' : '' ?>
                      </div>
                      <span class="pill <?= h($nd['urgency']) ?>"><?= h(urgency_text($nd['urgency'])) ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- ISSUING METHODS -->
          <div class="hosp-footer-bar">
            <div>
              <small style="display:block;font-size:10px;text-transform:uppercase;color:var(--muted);font-weight:800;margin-bottom:4px"><?= h(t('HOW THIS HOSPITAL ISSUES BLOOD', 'QAABABKA UU ISBITAALKU DHIIGGA KU BIXIYO')) ?></small>
              <?php if ($methodsList): ?>
                <div class="inline">
                  <?php foreach ($methodsList as $ml): ?>
                    <span class="pill"><?= h($issuingOpts[$ml] ?? $ml) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <span class="note"><?= h(t('Direct Blood Bank Pickup (contact hospital for details).', 'Qaadasho Toos ah Bangiga Dhiigga.')) ?></span>
              <?php endif; ?>
            </div>
            <?php if (!empty($hospital['issuing_notes'])): ?>
              <div class="note" style="max-width:460px">🩺 <?= h($hospital['issuing_notes']) ?></div>
            <?php endif; ?>
          </div>

          <!-- USER ACTIONS: DEPOSIT BLOOD OR REQUEST BLOOD -->
          <div class="grid-2" style="margin-top:16px">
            <div class="panel" style="background:var(--soft)">
              <h3 style="margin-top:0"><?= h(t('Donate Blood & Confirm Your Details Here', 'Dhiig Dhig & Caddee Xogtaada Isbitaalkan')) ?></h3>
              <p class="note"><?= h(t('Enter your full details to confirm you have this blood type and are ready to donate at this hospital.', 'Buuxi xogtaada oo dhammaystiran si aad u caddeyso in aad dhiig hayso, diyaarna u tahay in aad ku deeqdo isbitaalkan.')) ?></p>
              <?php $prefDonor = ($u && $u['role'] === 'donor') ? $u : null; ?>
              <form method="post" class="form-grid">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="action" value="deposit_blood">
                <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                <label class="field"><?= h(t('Full Name *', 'Magacaaga Oo Dhammaystiran *')) ?>
                  <input name="donor_name" value="<?= h($prefDonor['full_name'] ?? '') ?>" required placeholder="<?= h(t('Donor full name', 'Magaca dhiig-bixiyaha')) ?>">
                </label>
                <label class="field"><?= h(t('Phone Number *', 'Telefoonka *')) ?>
                  <input name="donor_phone" value="<?= h($prefDonor['phone'] ?? '') ?>" required placeholder="+252 61 ...">
                </label>
                <label class="field"><?= h(t('Email (optional)', 'Email (ikhtiyaari)')) ?>
                  <input type="email" name="donor_email" value="<?= h($prefDonor['email'] ?? '') ?>" placeholder="name@example.com">
                </label>
                <label class="field"><?= h(t('City *', 'Magaalada *')) ?>
                  <input name="donor_city" value="<?= h($prefDonor['city'] ?? $hospital['city']) ?>" required>
                </label>
                <label class="field"><?= h(t('District / Current Area *', 'Degmada / Halka Aad Joogto *')) ?>
                  <input name="donor_address" value="<?= h($prefDonor['address'] ?? '') ?>" required placeholder="<?= h(t('e.g. Hodan, near hospital', 'Tusaale: Hodan')) ?>">
                </label>
                <label class="field"><?= h(t('Blood Group You Have *', 'Nooca Dhiigga Aad Hayso *')) ?>
                  <select name="blood_group" required>
                    <option value=""><?= h(t('Choose', 'Dooro')) ?></option>
                    <?php foreach ($groups as $g): ?>
                      <option value="<?= $g ?>" <?= ($prefDonor['blood_group'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label class="field"><?= h(t('Units Ready to Donate *', 'Cutubyada *')) ?>
                  <input type="number" name="units" min="1" max="5" value="1" required>
                </label>
                <label class="field"><?= h(t('Age (optional)', 'Da\'da (ikhtiyaari)')) ?>
                  <input type="number" name="donor_age" min="18" max="65" value="<?= h((string)($prefDonor['age'] ?? '')) ?>" placeholder="18-65">
                </label>
                <label class="field"><?= h(t('Gender', 'Jinsiga')) ?>
                  <select name="donor_gender">
                    <option value="">—</option>
                    <option value="Male" <?= ($prefDonor['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male / Lab</option>
                    <option value="Female" <?= ($prefDonor['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female / Dheddig</option>
                  </select>
                </label>
                <label class="field"><?= h(t('Preferred Date *', 'Taariikhda *')) ?>
                  <input type="date" name="preferred_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
                </label>
                <label class="field full"><?= h(t('Availability Notes', 'Faahfaahin & Goorta Aad Diyaar Tahay')) ?>
                  <input name="notes" placeholder="<?= h(t('Ready morning / afternoon, healthy to donate...', 'Diyaar subax / galab...')) ?>">
                </label>
                <label class="field full">
                  <span><input type="checkbox" name="confirm_have_blood" value="1" checked required style="width:auto"> <?= h(t('I confirm I have this blood type and am ready to donate it.', 'Waxaan caddeynayaa in aan hayo dhiiggan, diyaarna u ahay in aan bixiyo.')) ?></span>
                </label>
                <label class="field full">
                  <span><input type="checkbox" name="also_public" value="1" checked style="width:auto"> <?= h(t('Also publish my donor details on website so anyone needing blood can contact me', 'Xogteyda ku soo bandhig website-ka si qofkii dhiig u baahan uu ii arko')) ?></span>
                </label>
                <div class="form-actions">
                  <button class="btn sm"><?= h(t('Confirm & Submit Blood Donation', 'Caddee & Diiwaangeli Dhiig-bixinta')) ?></button>
                </div>
              </form>
            </div>

            <div class="panel" style="background:var(--soft)">
              <h3 style="margin-top:0"><?= h(t('Register & Request Blood from This Hospital', 'Iska Diiwaangeli oo Ka Dalbo Dhiig Isbitaalkan')) ?></h3>
              <p class="note"><?= h(t('Register at this hospital and submit your blood request directly.', 'Iska diiwaangeli isbitaalkan si toos ahna uga dalbo dhiigga bukaanka.')) ?></p>
              <form method="post" class="form-grid">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="action" value="request_blood">
                <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                <label class="field"><?= h(t('Patient / Requester Name *', 'Magaca Bukaanka / Dalbadaha *')) ?>
                  <input name="patient_name" value="<?= h($u['full_name'] ?? '') ?>" required>
                </label>
                <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?>
                  <input name="patient_phone" value="<?= h($u['phone'] ?? '') ?>" required>
                </label>
                <label class="field"><?= h(t('Email (for hospital registration)', 'Email (diiwaangelinta isbitaalka)')) ?>
                  <input type="email" name="patient_email" value="<?= h($u['email'] ?? '') ?>" placeholder="name@example.com">
                </label>
                <label class="field"><?= h(t('City', 'Magaalo')) ?>
                  <input name="patient_city" value="<?= h($u['city'] ?? $hospital['city']) ?>">
                </label>
                <label class="field"><?= h(t('Blood Group *', 'Nooca Dhiigga *')) ?>
                  <select name="blood_group" required>
                    <option value=""><?= h(t('Choose', 'Dooro')) ?></option>
                    <?php foreach ($groups as $g): ?>
                      <option value="<?= $g ?>"><?= $g ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label class="field"><?= h(t('Units Requested *', 'Cutubyada La Dalbaday *')) ?>
                  <input type="number" name="units" min="1" max="20" value="1" required>
                </label>
                <label class="field"><?= h(t('Issuing Method', 'Qaabka Qaadashada')) ?>
                  <select name="issuing_method">
                    <?php foreach (($methodsList ?: array_keys($issuingOpts)) as $ml): ?>
                      <option value="<?= h($ml) ?>"><?= h($issuingOpts[$ml] ?? $ml) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label class="field"><?= h(t('Urgency', 'Heerka')) ?>
                  <select name="urgency">
                    <option value="urgent"><?= h(urgency_text('urgent')) ?></option>
                    <option value="emergency"><?= h(urgency_text('emergency')) ?></option>
                    <option value="routine"><?= h(urgency_text('routine')) ?></option>
                  </select>
                </label>
                <label class="field"><?= h(t('Needed Date *', 'Taariikhda *')) ?>
                  <input type="date" name="needed_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
                </label>
                <label class="field"><?= h(t('Where You Are Located (District / Ward) *', 'Halka aad Joogto (Degmada / Qolka) *')) ?>
                  <input name="patient_address" value="<?= h($u['address'] ?? '') ?>" required placeholder="<?= h(t('e.g. Hodan, Surgical Ward 2', 'Tusaale: Hodan, Qolka 2')) ?>">
                </label>
                <label class="field full"><?= h(t('Why You Need the Blood *', 'Waxa aad Dhiigga Uga Baahan Tahay *')) ?>
                  <input name="reason" required placeholder="<?= h(t('e.g. Surgery, childbirth, accident, anemia...', 'Tusaale: Qalliin, dhalmo, shil, dhiig-yaraan...')) ?>">
                </label>
                <label class="field full">
                  <span><input type="checkbox" name="is_private" value="1" checked style="width:auto"> <?= h(t('Private to this hospital ONLY (others cannot see this request)', 'Si gaar ah isbitaalkan KELIYA (cid kale ma arki karto)')) ?></span>
                </label>
                <?php if (!$u): ?>
                  <label class="field full"><?= h(t('Account Password (8+ chars, optional — random generated if blank)', 'Erayga sirta (ikhtiyaari, 8+ xaraf)')) ?>
                    <input type="password" name="patient_password" minlength="8" placeholder="8+ chars">
                  </label>
                <?php endif; ?>
                <div class="form-actions">
                  <button class="btn sm navy"><?= h(t('Register & Request Blood', 'Isdiiwaangeli & Dalbo Dhiig')) ?></button>
                </div>
              </form>
            </div>
          </div>

          <!-- HOSPITAL / ADMIN MANAGEMENT PANEL -->
          <?php if ($canManage): ?>
            <div class="grid-2" style="margin-top:16px;padding-top:16px;border-top:1px dashed var(--line)">
              <div class="panel" style="padding:14px">
                <form method="post">
                  <b>+ <?= h(t('Add Received Blood to Existing Stock', 'Ku dar Dhiig Cusub Keydkii Hore')) ?></b>
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <input type="hidden" name="form_nonce" value="<?= h(form_nonce()) ?>">
                  <input type="hidden" name="action" value="add_stock">
                  <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                  <div class="form-grid" style="margin-top:8px">
                    <label class="field"><?= h(t('Blood group', 'Nooca dhiigga')) ?>
                      <select name="blood_group" required>
                        <?php foreach ($groups as $g): ?><option value="<?= h($g) ?>"><?= h($g) ?></option><?php endforeach; ?>
                      </select>
                    </label>
                    <label class="field"><?= h(t('Units to add (+)', 'Cutubyada lagu darayo (+)')) ?>
                      <input type="number" name="units" min="1" max="100000" required>
                    </label>
                  </div>
                  <button class="btn sm" style="margin-top:10px">+ <?= h(t('Add to Stock', 'Ku dar Keydka')) ?></button>
                </form>

                <form method="post" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--line)">
                  <b><?= h(t('Or Set Exact Stock Total', 'Ama Deji Tirada Guud ee Keydka')) ?></b>
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <input type="hidden" name="form_nonce" value="<?= h(form_nonce()) ?>">
                  <input type="hidden" name="action" value="update_stock">
                  <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                  <div class="form-grid" style="margin-top:8px">
                    <label class="field"><?= h(t('Blood group', 'Nooca dhiigga')) ?>
                      <select name="blood_group" required>
                        <?php foreach ($groups as $g): ?><option value="<?= h($g) ?>"><?= h($g) ?></option><?php endforeach; ?>
                      </select>
                    </label>
                    <label class="field"><?= h(t('Exact total units', 'Tirada guud ee saxda ah')) ?>
                      <input type="number" name="units" min="0" max="100000" required>
                    </label>
                  </div>
                  <button class="btn sm light" style="margin-top:10px"><?= h(t('Set Total', 'Deji Tirada')) ?></button>
                </form>
              </div>

              <form method="post" class="panel" style="padding:14px">
                <b><?= h(t('Declare Needed Blood (What You Need)', 'Caddee Dhiigga Aad U Baahan Tahay')) ?></b>
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input type="hidden" name="action" value="update_need">
                <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                <div class="form-grid" style="margin-top:8px">
                  <label class="field"><?= h(t('Blood group', 'Nooca dhiigga')) ?>
                    <select name="blood_group" required>
                      <?php foreach ($groups as $g): ?><option value="<?= h($g) ?>"><?= h($g) ?></option><?php endforeach; ?>
                    </select>
                  </label>
                  <label class="field"><?= h(t('Units needed (0 clears)', 'Cutubyada loo baahan yahay')) ?>
                    <input type="number" name="units_needed" min="0" max="10000" required>
                  </label>
                  <label class="field"><?= h(t('Urgency', 'Heerka')) ?>
                    <select name="urgency">
                      <option value="urgent"><?= h(urgency_text('urgent')) ?></option>
                      <option value="emergency"><?= h(urgency_text('emergency')) ?></option>
                      <option value="routine"><?= h(urgency_text('routine')) ?></option>
                    </select>
                  </label>
                  <label class="field"><?= h(t('Note', 'Faahfaahin')) ?>
                    <input name="notes" placeholder="<?= h(t('Optional reason', 'Sababta')) ?>">
                  </label>
                </div>
                <button class="btn sm navy" style="margin-top:10px"><?= h(t('Save Blood Need', 'Kaydi Baahida')) ?></button>
              </form>
            </div>

            <form method="post" class="panel" style="margin-top:14px;padding:14px">
              <b><?= h(t('Update Blood Issuing Methods', 'Cusbooneysii Qaababka Bixinta Dhiigga')) ?></b>
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="update_methods">
              <input type="hidden" name="hospital_id" value="<?= $hid ?>">
              <div class="inline" style="margin:8px 0">
                <?php foreach ($issuingOpts as $ov => $ol): ?>
                  <label style="font-size:12px;font-weight:600">
                    <input type="checkbox" name="issuing_methods[]" value="<?= h($ov) ?>" style="width:auto" <?= in_array($ov, $methodsList, true) ? 'checked' : '' ?>>
                    <?= h($ol) ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="form-grid" style="margin-top:8px">
                <label class="field"><?= h(t('Working Hours', 'Saacadaha Shaqada')) ?>
                  <input name="working_hours" value="<?= h($hospital['working_hours'] ?? '') ?>" placeholder="Open 24/7">
                </label>
                <label class="field"><?= h(t('People Served (Recent Years)', 'Tirada Dadka Sanadihii Dambe')) ?>
                  <input name="yearly_served_stats" value="<?= h($hospital['yearly_served_stats'] ?? '') ?>" placeholder="2024: 412 | 2025: 538 | 2026: 620">
                </label>
              </div>
              <div class="inline" style="margin-top:8px">
                <input name="issuing_notes" value="<?= h($hospital['issuing_notes'] ?? '') ?>" placeholder="<?= h(t('Issuing notes/requirements...', 'Shuruudaha bixinta...')) ?>" style="flex:1">
                <button class="btn sm"><?= h(t('Save Profile & Methods', 'Kaydi Xogta')) ?></button>
              </div>
            </form>
          <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if ($shown === 0): ?>
      <div class="empty"><?= h(t('No hospitals match your filter.', 'Isbitaal lagama helin raadintaada.')) ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
$staffAlerts = $pdo->query(
    "SELECT sb.*, h.name AS hospital_name, h.city AS hospital_city
     FROM staff_broadcasts sb
     LEFT JOIN hospitals h ON h.id = sb.hospital_id
     WHERE sb.is_active = 1
     ORDER BY sb.created_at DESC
     LIMIT 10"
)->fetchAll();
$visitorRequests = $pdo->query(
    "SELECT hpr.patient_name, hpr.blood_group, hpr.units, hpr.patient_city, hpr.patient_address, hpr.reason, hpr.urgency, hpr.status, h.name AS hospital_name
     FROM hospital_patient_requests hpr
     JOIN hospitals h ON h.id = hpr.hospital_id
     WHERE hpr.is_private = 0 AND hpr.status IN ('pending','approved','partial')
     ORDER BY FIELD(hpr.urgency,'emergency','urgent','routine'), hpr.created_at DESC
     LIMIT 15"
)->fetchAll();
?>
<section class="section">
  <h2><?= h(t('Staff Broadcasts & Visitor Blood Requests Board', 'Fariimaha Shaqaalaha & Codsiyada Dadka Soo Booqda Isbitaalka')) ?></h2>
  <?php if ($staffAlerts): ?>
    <div class="cards" style="margin-bottom:18px">
      <?php foreach ($staffAlerts as $sa): ?>
        <article class="card">
          <span class="pill <?= $sa['broadcast_type'] === 'hospital_stock' ? 'accepted' : 'pending' ?>"><?= h($sa['broadcast_type']) ?><?= $sa['blood_group'] ? ' · ' . h($sa['blood_group']) : '' ?></span>
          <h3><?= h($sa['title']) ?></h3>
          <p><?= h($sa['message']) ?></p>
          <?php if ($sa['hospital_name']): ?><p class="note"><b><?= h($sa['hospital_name']) ?></b></p><?php endif; ?>
          <?php if ($sa['location']): ?><p class="note">📍 <?= h($sa['location']) ?></p><?php endif; ?>
          <?php if ($sa['reason']): ?><p class="note">🩺 <?= h($sa['reason']) ?></p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($visitorRequests): ?>
    <div class="table-wrap" style="margin-bottom:18px">
      <table>
        <tr>
          <th><?= h(t('Requester', 'Dalbadaha')) ?></th>
          <th><?= h(t('Blood / Units', 'Dhiig / Cutubyo')) ?></th>
          <th><?= h(t('Requested Hospital', 'Isbitaalka Laga Dalbaday')) ?></th>
          <th><?= h(t('Location', 'Halka uu Joogo')) ?></th>
          <th><?= h(t('Why Needed', 'Sababta Loogu Baahan Yahay')) ?></th>
        </tr>
        <?php foreach ($visitorRequests as $vr): ?>
          <tr>
            <td><b><?= h($vr['patient_name']) ?></b></td>
            <td><b><?= h($vr['blood_group']) ?></b> · <?= (int)$vr['units'] ?></td>
            <td><?= h($vr['hospital_name']) ?></td>
            <td><?= h(($vr['patient_city'] ? $vr['patient_city'] . ' · ' : '') . ($vr['patient_address'] ?? '—')) ?></td>
            <td><?= h($vr['reason'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php
$confirmedList = $pdo->query(
    "SELECT hpr.patient_name, hpr.blood_group, hpr.units, hpr.units_given, hpr.issuing_method, hpr.confirmed_at, h.name AS hospital_name, h.city AS hospital_city
     FROM hospital_patient_requests hpr
     JOIN hospitals h ON h.id = hpr.hospital_id
     WHERE hpr.status = 'fulfilled' AND hpr.units_given > 0
     ORDER BY hpr.confirmed_at DESC, hpr.created_at DESC
     LIMIT 30"
)->fetchAll();
?>
<section class="section">
  <h2><?= h(t('Confirmed Blood Recipients & Issuing Hospitals', 'Dadka Dhiigga La Siiyey ee La Xaqiijiyey & Isbitaalada Siiyey')) ?></h2>
  <?php if (!$confirmedList): ?>
    <div class="empty"><?= h(t('No confirmed blood issuances recorded yet.', 'Weli lama diiwaangelin qof dhiig la siiyey oo la xaqiijiyey.')) ?></div>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <tr>
          <th><?= h(t('Recipient Name', 'Magaca Qofka La Siiyey')) ?></th>
          <th><?= h(t('Blood Group', 'Nooca Dhiigga')) ?></th>
          <th><?= h(t('Requested vs Given', 'Wixii La Dalbaday vs Wixii La Siiyey')) ?></th>
          <th><?= h(t('Issued By Hospital', 'Isbitaalka Siiyey')) ?></th>
          <th><?= h(t('Status / Confirmed', 'Xaalad / Taariikh')) ?></th>
        </tr>
        <?php foreach ($confirmedList as $cl): ?>
          <tr>
            <td><b><?= h($cl['patient_name']) ?></b></td>
            <td><b><?= h($cl['blood_group']) ?></b></td>
            <td><span class="pill accepted"><?= (int)$cl['units_given'] ?> / <?= (int)$cl['units'] ?> <?= h(t('units given', 'cutub la siiyey')) ?></span></td>
            <td><b><?= h($cl['hospital_name']) ?></b> (<?= h($cl['hospital_city']) ?>)</td>
            <td><span class="pill fulfilled"><?= h(t('Confirmed', 'La Xaqiijiyey')) ?></span> <span class="note"><?= h($cl['confirmed_at'] ?? '') ?></span></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>
</section>

<div class="alert" style="margin-top:24px"><?= h(t('Availability information must be confirmed directly with the hospital blood bank. Medical staff must perform the required screening and crossmatching before transfusion.', 'Xogta keydka waa in si toos ah looga xaqiijiyaa bangiga dhiigga isbitaalka. Dhakhaatiirta ayaa samaynaya baaritaanka lagama maarmaanka ah.')) ?></div>

<?php include 'includes/footer.php'; ?>

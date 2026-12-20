<?php
require 'config.php';
require_role(['patient', 'donor', 'staff', 'admin', 'owner']);

$u = me($pdo);
$page_title = t('Post Blood Request', 'Soo Bandhig Codsi Dhiig');
$err = '';
$groups = blood_groups();
$prefGroup = $_GET['group'] ?? '';
$prefCity = trim($_GET['city'] ?? '');
$hospitals = $pdo->query('SELECT id, name, city, district, address, phone, image_url FROM hospitals ORDER BY name')->fetchAll();
foreach ($hospitals as &$hp) {
    $hp['photo'] = hospital_photo_src($hp['image_url'] ?? null, $hp['name'], trim(($hp['district'] ? $hp['district'] . ', ' : '') . $hp['city']));
}
unset($hp);

$form = [
    'request_scope' => 'public',
    'blood_group' => in_array($prefGroup, $groups, true) ? $prefGroup : '',
    'units' => 1,
    'hospital_id' => '',
    'city' => $prefCity ?: ($u['city'] ?? 'Mogadishu'),
    'location' => '',
    'reason' => '',
    'date' => date('Y-m-d'),
    'urgency' => 'urgent',
    'notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $scope = ($_POST['request_scope'] ?? 'public') === 'private' ? 'private' : 'public';
    $form = [
        'request_scope' => $scope,
        'blood_group' => $_POST['blood_group'] ?? '',
        'units' => (int)($_POST['units'] ?? 1),
        'hospital_id' => (int)($_POST['hospital_id'] ?? 0),
        'city' => trim($_POST['city'] ?? ''),
        'location' => trim($_POST['location'] ?? ''),
        'reason' => trim($_POST['reason'] ?? ''),
        'date' => $_POST['date'] ?? '',
        'urgency' => $_POST['urgency'] ?? 'urgent',
        'notes' => trim($_POST['notes'] ?? ''),
    ];

    $chosenHosp = null;
    if ($form['hospital_id'] > 0) {
        $hStmt = $pdo->prepare('SELECT id, name, city, district, address, image_url FROM hospitals WHERE id=?');
        $hStmt->execute([$form['hospital_id']]);
        $chosenHosp = $hStmt->fetch();
    }

    if (
        !in_array($form['blood_group'], $groups, true) ||
        $form['units'] < 1 ||
        $form['units'] > 20 ||
        !$chosenHosp ||
        !$form['city'] ||
        !$form['location'] ||
        !$form['reason'] ||
        !$form['date'] ||
        !in_array($form['urgency'], ['routine', 'urgent', 'emergency'], true)
    ) {
        $err = t(
            'Please choose your location, pick the hospital where you are (from nearby hospitals), and state why you need the blood.',
            'Fadlan dooro halka aad joogto, ka xulo liiska isbitaalada kuu dhow isbitaalka aad joogto, una sheeg sababta aad dhiigga uga baahan tahay.'
        );
    } elseif ($scope === 'private') {
        $s = $pdo->prepare(
            'INSERT INTO hospital_patient_requests(hospital_id,patient_user_id,patient_name,patient_phone,patient_email,patient_city,patient_address,reason,blood_group,units,issuing_method,urgency,needed_date,notes,is_private)
             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)'
        );
        $s->execute([
            (int)$chosenHosp['id'],
            (int)$u['id'],
            $u['full_name'],
            $u['phone'],
            $u['email'],
            $form['city'],
            $form['location'],
            $form['reason'],
            $form['blood_group'],
            $form['units'],
            'Direct Blood Bank Pickup',
            $form['urgency'],
            $form['date'],
            $form['notes'] !== '' ? $form['notes'] : null,
        ]);
        log_activity($pdo, (int)$u['id'], $u['role'], 'private_hospital_order', 'hospital', (int)$chosenHosp['id'], "Private order to {$chosenHosp['name']}");
        flash('success', t(
            'Private blood request sent ONLY to ' . $chosenHosp['name'] . '. Nobody else can see this request.',
            'Codsigaaga gaarka ah waxaa loo diray KELIYA ' . $chosenHosp['name'] . '. Cid kale ma arki karto fariintaas.'
        ));
        go('dashboard.php?section=orders');
    } else {
        $safeImgUrl = is_safe_image_url((string)($chosenHosp['image_url'] ?? '')) ? trim((string)$chosenHosp['image_url']) : null;
        $s = $pdo->prepare(
            'INSERT INTO blood_requests(patient_id,target_hospital_id,blood_group,units,hospital,hospital_image,city,location,reason,needed_date,urgency,notes,is_private,published_by_staff)
             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,0,1)'
        );
        $s->execute([
            (int)$u['id'],
            (int)$chosenHosp['id'],
            $form['blood_group'],
            $form['units'],
            $chosenHosp['name'],
            $safeImgUrl,
            $form['city'],
            $form['location'],
            $form['reason'],
            $form['date'],
            $form['urgency'],
            $form['notes'],
        ]);
        log_activity($pdo, (int)$u['id'], $u['role'], 'public_blood_request', 'blood_request', (int)$pdo->lastInsertId(), "Public request for {$form['blood_group']} at {$chosenHosp['name']}");
        flash('success', t(
            'Your blood request with hospital photo and location is now LIVE on the website for all donors and hospitals!',
            'Codsigaaga oo wata sawirka isbitaalka iyo halka aad joogto hadda wuxuu ka muuqdaa website-ka si dhiig-bixiyeyaasha u fahmaan!'
        ));
        go('index.php#public-board');
    }
}

include 'includes/header.php';
?>

<div class="narrow">
  <div class="eyebrow"><?= h(t('BLOOD REQUEST', 'CODSIGA DHIIGGA')) ?></div>
  <h1 class="title"><?= h(t('Choose Your Location, Pick Your Hospital & Request Blood', 'Dooro Goobtaada, Xulo Isbitaalka aad Joogto & Codso Dhiig')) ?></h1>
  <p class="lead"><?= h(t('Select or type your location to see all nearby hospitals with their photo, then pick the hospital where you are so donors clearly recognize where to come.', 'Dooro ama qor meesha aad joogto si ay kuugu soo baxaan dhammaan isbitaalada meelahaas ka dhow oo sawir wata, kadibna dooro isbitaalka aad joogto.')) ?></p>
  <div class="panel">
    <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <label class="field full"><?= h(t('Who should see this blood request? *', 'Yaa Arki Kara Codsigan? *')) ?>
        <select name="request_scope">
          <option value="public" <?= $form['request_scope'] === 'public' ? 'selected' : '' ?>>
            <?= h(t('Public on Website — Everyone (Donors & Hospitals) sees it with hospital photo', 'Website-ka Oo Dhan — Qof walba (Dhiig-bixiyeyaal & Isbitaalo) ha arko iyagoo sawirka isbitaalka arka')) ?>
          </option>
          <option value="private" <?= $form['request_scope'] === 'private' ? 'selected' : '' ?>>
            <?= h(t('Private to Selected Hospital ONLY — Nobody else can see it', 'Si Gaar ah Isbitaalkaas KELIYA — Cid kale ma arki karto')) ?>
          </option>
        </select>
      </label>

      <label class="field full"><?= h(t('1. Search / Choose Your Location (District or City) to Find Nearby Hospitals *', '1. Dooro / Qor Goobtaada (Degmada ama Magaalada) si aad u aragto Isbitaalada ka dhow *')) ?>
        <input id="locFilterInput" oninput="renderNearbyHospitals()" placeholder="<?= h(t('Type e.g. Hodan, Wadajir, Hamar Weyne, Mogadishu...', 'Qor tusaale: Hodan, Wadajir, Hamar Weyne, Mogadishu...')) ?>">
      </label>

      <div class="field full">
        <span><?= h(t('2. Pick the Hospital Where You Are (with Photo) *', '2. Ka Dooro Isbitaalada Kuu Dhow Isbitaalka aad Joogto (Sawirkiisa la socda) *')) ?></span>
        <div id="nearbyHospitalsCards" class="cards" style="margin-top:6px"></div>
        <select name="hospital_id" id="reqHospSelect" required style="margin-top:10px" onchange="syncChosenHospital()">
          <option value=""><?= h(t('-- Select the hospital where you are --', '-- Dooro isbitaalka aad joogto --')) ?></option>
          <?php foreach ($hospitals as $hosp): ?>
            <option value="<?= (int)$hosp['id'] ?>" <?= (int)$form['hospital_id'] === (int)$hosp['id'] ? 'selected' : '' ?>>
              <?= h($hosp['name']) ?> — <?= h(($hosp['district'] ? $hosp['district'] . ', ' : '') . $hosp['city']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <label class="field"><?= h(t('Blood group *', 'Nooca dhiigga *')) ?>
        <select name="blood_group" required>
          <option value=""><?= h(t('Choose', 'Dooro')) ?></option>
          <?php foreach ($groups as $x): ?>
            <option value="<?= $x ?>" <?= $form['blood_group'] === $x ? 'selected' : '' ?>><?= $x ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><?= h(t('Units needed *', 'Cutubyada la rabo *')) ?>
        <input type="number" name="units" min="1" max="20" value="<?= (int)$form['units'] ?>" required>
      </label>
      <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
        <input name="city" id="reqCityInput" value="<?= h($form['city']) ?>" required>
      </label>
      <label class="field"><?= h(t('Exact Ward / Location at Hospital *', 'Halka uu Isbitaalku ku yaallo / Qolka *')) ?>
        <input name="location" id="reqLocDetailInput" value="<?= h($form['location']) ?>" required placeholder="e.g. Hodan, Digfeer Surgical Ward 2">
      </label>
      <label class="field full"><?= h(t('Why You Need the Blood *', 'Waxa aad Dhiigga Uga Baahan Tahay *')) ?>
        <input name="reason" value="<?= h($form['reason']) ?>" required placeholder="<?= h(t('e.g. Emergency surgery, childbirth, severe anemia...', 'Tusaale: Qalliin degdeg ah, dhalmo, dhiig-yaraan...')) ?>">
      </label>
      <label class="field"><?= h(t('Date needed *', 'Taariikhda la rabo *')) ?>
        <input type="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= h($form['date']) ?>" required>
      </label>
      <label class="field"><?= h(t('Urgency *', 'Heerka degdegga *')) ?>
        <select name="urgency">
          <option value="routine" <?= $form['urgency'] === 'routine' ? 'selected' : '' ?>><?= h(urgency_text('routine')) ?></option>
          <option value="urgent" <?= $form['urgency'] === 'urgent' ? 'selected' : '' ?>><?= h(urgency_text('urgent')) ?></option>
          <option value="emergency" <?= $form['urgency'] === 'emergency' ? 'selected' : '' ?>><?= h(urgency_text('emergency')) ?></option>
        </select>
      </label>
      <label class="field full"><?= h(t('Additional notes', 'Faahfaahin dheeraad ah')) ?>
        <textarea name="notes" rows="2"><?= h($form['notes']) ?></textarea>
      </label>
      <div class="form-actions">
        <button class="btn"><?= h(t('Submit Blood Request', 'Dir Codsiga Dhiigga')) ?></button>
        <a class="btn light" href="hospital_blood.php"><?= h(t('View All Hospitals', 'Eeg Dhammaan Isbitaalada')) ?></a>
      </div>
    </form>
  </div>
</div>

<script>
const HOSPITALS_DATA = <?= json_encode($hospitals, JSON_UNESCAPED_UNICODE) ?>;

function renderNearbyHospitals() {
  const q = (document.getElementById('locFilterInput').value || '').trim().toLowerCase();
  const wrap = document.getElementById('nearbyHospitalsCards');
  const selId = parseInt(document.getElementById('reqHospSelect').value, 10) || 0;
  const list = HOSPITALS_DATA.filter(h => {
    if (!q) return true;
    const hay = `${h.name} ${h.city || ''} ${h.district || ''} ${h.address || ''}`.toLowerCase();
    return hay.includes(q);
  });
  if (!list.length) {
    wrap.innerHTML = '<div class="empty full">No hospitals found near that location.</div>';
    return;
  }
  wrap.innerHTML = list.map(h => `
    <div class="card" style="padding:12px;cursor:pointer;border:2px solid ${selId == h.id ? 'var(--red)' : 'var(--line)'}" onclick="pickHospital(${h.id})">
      <img src="${h.photo}" alt="${h.name}" style="width:100%;height:110px;object-fit:cover;border-radius:10px;margin-bottom:8px">
      <strong style="color:var(--navy)">${h.name}</strong>
      <p class="note" style="margin:2px 0">📍 ${h.district ? h.district + ', ' : ''}${h.city}</p>
      <p class="note" style="margin:0">${h.address || ''} · ☎ ${h.phone || ''}</p>
      <span class="btn sm ${selId == h.id ? '' : 'light'}" style="margin-top:8px">${selId == h.id ? '✓ Selected' : 'Select Hospital'}</span>
    </div>
  `).join('');
}

function pickHospital(id) {
  document.getElementById('reqHospSelect').value = String(id);
  syncChosenHospital();
  renderNearbyHospitals();
}

function syncChosenHospital() {
  const id = parseInt(document.getElementById('reqHospSelect').value, 10) || 0;
  const h = HOSPITALS_DATA.find(x => x.id == id);
  if (h) {
    document.getElementById('reqCityInput').value = h.city || 'Mogadishu';
    document.getElementById('reqLocDetailInput').value = `${h.name} — ${h.district ? h.district + ', ' : ''}${h.address || h.city}`;
  }
  renderNearbyHospitals();
}

document.addEventListener('DOMContentLoaded', renderNearbyHospitals);
</script>

<?php include 'includes/footer.php'; ?>

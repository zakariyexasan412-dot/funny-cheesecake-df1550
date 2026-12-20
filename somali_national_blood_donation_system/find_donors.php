<?php
require 'config.php';

$page_title = t('Find donors', 'Raadi dhiig-bixiye');
$groups = blood_groups();
$u = me($pdo);
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'post_donor_offer') {
        $dName = trim($_POST['donor_name'] ?? '');
        $dPhone = trim($_POST['donor_phone'] ?? '');
        $dEmail = strtolower(trim($_POST['donor_email'] ?? ''));
        $bg = $_POST['blood_group'] ?? '';
        $city = trim($_POST['city'] ?? '');
        $district = trim($_POST['district'] ?? '');
        $ageRaw = trim($_POST['age'] ?? '');
        $ageVal = $ageRaw === '' ? null : (int)$ageRaw;
        $gender = trim($_POST['gender'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if (!$dName || !$dPhone || !in_array($bg, $groups, true) || !$city) {
            $err = t('Please enter your name, phone number, blood group, and city.', 'Fadlan geli magacaaga, telefoonka, nooca dhiigga, iyo magaalada.');
        } else {
            $pdo->prepare(
                'INSERT INTO donor_offers(donor_user_id,donor_name,donor_phone,donor_email,blood_group,city,district,age,gender,address,notes,is_active)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,1)'
            )->execute([
                $u ? (int)$u['id'] : null,
                $dName,
                $dPhone,
                $dEmail !== '' ? $dEmail : null,
                $bg,
                $city,
                $district !== '' ? $district : null,
                $ageVal,
                $gender !== '' ? $gender : null,
                $address !== '' ? $address : null,
                $notes !== '' ? $notes : null,
            ]);
            flash('success', t('Your donor profile is now published on the website for everyone to see and contact!', 'Xogtaada dhiig-bixiyaha hadda si toos ah ayay website-ka ugu jirtaa si dad badan u arkaan oo kuula soo xiriiraan!'));
            go('find_donors.php');
        }
    }
}

$g = $_GET['blood_group'] ?? '';
$city = trim($_GET['city'] ?? '');

$sql = "SELECT id, full_name, phone, email, blood_group, city, gender, age, address, notes, available FROM users WHERE role='donor' AND available=1";
$args = [];
if (in_array($g, $groups, true)) {
    $sql .= ' AND blood_group=?';
    $args[] = $g;
}
if ($city !== '') {
    $sql .= ' AND (city LIKE ? OR address LIKE ?)';
    $args[] = '%' . $city . '%';
    $args[] = '%' . $city . '%';
}
$s = $pdo->prepare($sql . ' ORDER BY created_at DESC');
$s->execute($args);
$rows = $s->fetchAll();

$offerSql = 'SELECT * FROM donor_offers WHERE is_active=1';
$offerArgs = [];
if (in_array($g, $groups, true)) {
    $offerSql .= ' AND blood_group=?';
    $offerArgs[] = $g;
}
if ($city !== '') {
    $offerSql .= ' AND (city LIKE ? OR district LIKE ? OR address LIKE ?)';
    $offerArgs[] = '%' . $city . '%';
    $offerArgs[] = '%' . $city . '%';
    $offerArgs[] = '%' . $city . '%';
}
$oStmt = $pdo->prepare($offerSql . ' ORDER BY created_at DESC');
$oStmt->execute($offerArgs);
$offers = $oStmt->fetchAll();

include 'includes/header.php';
?>

<div class="headrow">
  <div>
    <div class="eyebrow"><?= h(t('DONOR DIRECTORY — OPEN ACCESS', 'DIIWAANKA DHIIG-BIXIYEYAASHA — CID WALBA WAY ARKI KARTAA')) ?></div>
    <h1 class="title"><?= h(t('Blood Donors Directory & Public Offers', 'Dhiig-bixiyeyaasha ee Nidaamka')) ?></h1>
    <p class="lead"><?= h(t('Everyone can view registered blood donors and their details, or fill out the form below to publish your own blood donation offer on the website.', 'Qof walba wuu arki karaa xogta dadka dhiig-bixiyeyaasha ah, adiguna hoos ka buuxi xogtaada si aad website-ka ugu dhigto dhiig-bixintaada.')) ?></p>
  </div>
  <a class="btn" href="#offer-blood-form">+ <?= h(t('Offer Blood Now', 'Dhiig Bixi Hadda')) ?></a>
</div>

<form class="filter" method="get">
  <select name="blood_group">
    <option value=""><?= h(t('All blood groups', 'Dhammaan noocyada dhiigga')) ?></option>
    <?php foreach ($groups as $x): ?>
      <option value="<?= $x ?>" <?= $g === $x ? 'selected' : '' ?>><?= $x ?></option>
    <?php endforeach; ?>
  </select>
  <input name="city" placeholder="<?= h(t('City / District', 'Magaalo / Degmo')) ?>" value="<?= h($city) ?>">
  <button class="btn"><?= h(t('Search', 'Raadi')) ?></button>
  <a class="btn light" href="find_donors.php"><?= h(t('Reset', 'Dib u deji')) ?></a>
</form>

<section class="section" style="padding-top:10px">
  <h2><?= h(t('Donors Who Posted on Website', 'Dhiig-bixiyeyaasha Website-ka Soo Dhigay Xogtooda')) ?> (<?= count($offers) ?>)</h2>
  <?php if (!$offers): ?>
    <div class="empty"><?= h(t('No public donor offers match your search yet.', 'Weli ma jiraan dhiig-bixiyeyaal ku soo bandhigay xogtooda raadintaan.')) ?></div>
  <?php else: ?>
    <div class="cards">
      <?php foreach ($offers as $of): ?>
        <article class="card">
          <div class="headrow" style="margin-bottom:8px">
            <span class="blood-badge"><?= h($of['blood_group']) ?></span>
            <span class="pill accepted"><?= h(t('Ready to Donate', 'Diyaar u ah Deeq')) ?></span>
          </div>
          <h3><?= h($of['donor_name']) ?></h3>
          <p class="note">📍 <?= h(($of['district'] ? $of['district'] . ', ' : '') . $of['city']) ?><?= $of['address'] ? ' · ' . h($of['address']) : '' ?></p>
          <p class="note">👤 <?= h(($of['gender'] ?: '—') . ($of['age'] ? ' · ' . $of['age'] . ' yrs' : '')) ?></p>
          <p style="margin:8px 0 4px">☎ <a href="tel:<?= h($of['donor_phone']) ?>"><b><?= h($of['donor_phone']) ?></b></a></p>
          <?php if ($of['donor_email']): ?><p class="note" style="margin:0">✉ <?= h($of['donor_email']) ?></p><?php endif; ?>
          <?php if ($of['notes']): ?><p class="note" style="margin-top:6px"><?= h($of['notes']) ?></p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="section">
  <h2><?= h(t('All Registered Blood Donors (Full Info)', 'Dhammaan Dhiig-bixiyeyaasha Diiwaangashan (Xogta Oo Dhan)')) ?> (<?= count($rows) ?>)</h2>
  <?php if (!$rows): ?>
    <div class="empty"><?= h(t('No registered donors match your search.', 'Dhiig-bixiye lama helin. Isku day raadin kale.')) ?></div>
  <?php else: ?>
    <div class="cards">
      <?php foreach ($rows as $d): ?>
        <article class="card">
          <div class="headrow" style="margin-bottom:8px">
            <span class="blood-badge"><?= h($d['blood_group']) ?></span>
            <span class="pill accepted"><?= h(t('Available', 'Diyaar ah')) ?></span>
          </div>
          <h3><?= h($d['full_name']) ?></h3>
          <p class="note">📍 <?= h($d['city']) ?><?= !empty($d['address']) ? ' · ' . h($d['address']) : '' ?></p>
          <p class="note">👤 <?= h(($d['gender'] ?: '—') . (!empty($d['age']) ? ' · ' . $d['age'] . ' yrs' : '')) ?></p>
          <p style="margin:8px 0 4px">☎ <a href="tel:<?= h($d['phone']) ?>"><b><?= h($d['phone']) ?></b></a></p>
          <p class="note" style="margin:0">✉ <?= h($d['email']) ?></p>
          <?php if (logged_in() && ($_SESSION['role'] ?? '') === 'patient'): ?>
            <a class="btn sm" style="margin-top:10px" href="create_request.php?group=<?= urlencode($d['blood_group']) ?>&city=<?= urlencode($d['city']) ?>"><?= h(t('Send Request', 'Dir Codsi')) ?></a>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="section" id="offer-blood-form">
  <div class="panel">
    <div class="eyebrow"><?= h(t('VOLUNTEER TO DONATE', 'U DEEQ DHIIGGAAGA')) ?></div>
    <h2><?= h(t('Fill Out Your Details to Publish on Website', 'Buuxi Xogtaada si aad Website-ka Ugu Soo Bandhigto')) ?></h2>
    <p class="note"><?= h(t('Fill in your donor details below so people and hospitals looking for your blood group can view your profile and contact you.', 'Buuxi xogtaada dhiig-bixiyaha si dad badan iyo isbitaalada u arkaan nooca dhiiggaaga oo ay kuula soo xiriiraan.')) ?></p>
    <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <input type="hidden" name="action" value="post_donor_offer">
      <label class="field"><?= h(t('Full Name *', 'Magaca Buuxa *')) ?>
        <input name="donor_name" value="<?= h($u['full_name'] ?? '') ?>" required>
      </label>
      <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?>
        <input name="donor_phone" value="<?= h($u['phone'] ?? '') ?>" required placeholder="+252 61 ...">
      </label>
      <label class="field">Email
        <input type="email" name="donor_email" value="<?= h($u['email'] ?? '') ?>">
      </label>
      <label class="field"><?= h(t('Blood Group *', 'Nooca Dhiigga *')) ?>
        <select name="blood_group" required>
          <option value=""><?= h(t('Choose', 'Dooro')) ?></option>
          <?php foreach ($groups as $x): ?>
            <option value="<?= $x ?>" <?= ($u['blood_group'] ?? '') === $x ? 'selected' : '' ?>><?= $x ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
        <input name="city" value="<?= h($u['city'] ?? 'Mogadishu') ?>" required>
      </label>
      <label class="field"><?= h(t('District / Area', 'Degmada / Aagga')) ?>
        <input name="district" placeholder="e.g. Hodan, Wadajir">
      </label>
      <label class="field"><?= h(t('Age', 'Da\'da')) ?>
        <input type="number" name="age" min="16" max="110" value="<?= h($u['age'] ?? '') ?>">
      </label>
      <label class="field"><?= h(t('Gender', 'Jinsi')) ?>
        <select name="gender">
          <option value="">—</option>
          <?php foreach (['Male', 'Female'] as $gn): ?>
            <option value="<?= $gn ?>" <?= ($u['gender'] ?? '') === $gn ? 'selected' : '' ?>><?= $gn ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field full"><?= h(t('Address / Availability Notes', 'Cinwaanka / Waqtiga aad Diyaar tahay')) ?>
        <input name="notes" value="<?= h($u['address'] ?? '') ?>" placeholder="<?= h(t('e.g. Ready to donate anytime in Mogadishu, call directly.', 'Tusaale: Diyaar baan ahay waqti kasta, igala soo xiriir telefoonka.')) ?>">
      </label>
      <div class="form-actions">
        <button class="btn"><?= h(t('Publish My Donor Details on Website', 'Ku Soo Bandhig Xogtayda Website-ka')) ?></button>
      </div>
    </form>
  </div>
</section>

<?php include 'includes/footer.php'; ?>

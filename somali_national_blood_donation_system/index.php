<?php
require 'config.php';
$page_title = t('Welcome', 'Soo dhawoow');
$d = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='donor' AND available=1")->fetchColumn();
$oCount = (int)$pdo->query("SELECT COUNT(*) FROM donor_offers WHERE is_active=1")->fetchColumn();
$r = (int)$pdo->query("SELECT COUNT(*) FROM blood_requests WHERE is_private=0 AND status='pending'")->fetchColumn();
$hCount = (int)$pdo->query("SELECT COUNT(*) FROM hospitals")->fetchColumn();

$hospitals = $pdo->query('SELECT * FROM hospitals ORDER BY name LIMIT 6')->fetchAll();

$broadcasts = $pdo->query(
    "SELECT sb.*, h.name AS hospital_name, h.city AS hospital_city
     FROM staff_broadcasts sb
     LEFT JOIN hospitals h ON h.id = sb.hospital_id
     WHERE sb.is_active = 1
     ORDER BY sb.created_at DESC
     LIMIT 6"
)->fetchAll();

$publicRequests = $pdo->query(
    "SELECT br.*, u.full_name AS requester_name, u.phone AS requester_phone, h.district AS hospital_district, h.address AS hospital_address, h.image_url AS hosp_img
     FROM blood_requests br
     JOIN users u ON u.id = br.patient_id
     LEFT JOIN hospitals h ON h.id = br.target_hospital_id
     WHERE br.is_private = 0 AND br.status = 'pending' AND br.published_by_staff = 1
     ORDER BY FIELD(br.urgency,'emergency','urgent','routine'), br.created_at DESC
     LIMIT 12"
)->fetchAll();

$donorOffers = $pdo->query("SELECT * FROM donor_offers WHERE is_active = 1 ORDER BY created_at DESC LIMIT 9")->fetchAll();
$regDonors = $pdo->query("SELECT full_name, phone, email, blood_group, city, gender, age, address FROM users WHERE role='donor' AND available=1 ORDER BY created_at DESC LIMIT 9")->fetchAll();
$heroPhotoRaw = get_site_setting($pdo, 'hero_photo', '');
$heroPhoto = is_safe_image_url($heroPhotoRaw) ? $heroPhotoRaw : '';

include 'includes/header.php';
?>

<section class="hero <?= $heroPhoto !== '' ? 'has-hero-bg' : '' ?>">
  <?php if ($heroPhoto !== ''): ?>
    <img src="<?= h($heroPhoto) ?>" alt="<?= h(t('Hero Background', 'Sawirka Bogga Hore')) ?>" class="hero-bg-img">
  <?php endif; ?>
  <div class="hero-content">
    <div class="eyebrow"><?= h(t('SOMALI NATIONAL BLOOD SERVICE', 'ADEEGA DHIIGGA QARANKA SOOMAALIYEED')) ?></div>
    <h1><span class="hero-line-main"><?= h(t('One connection.', 'Hal xiriir.')) ?></span><br><span><?= h(t('Many lives.', 'Naf badan.')) ?></span></h1>
    <p class="lead"><?= h(t('A trusted national platform connecting volunteer blood donors, patients, and hospital blood banks. Publish your blood donation details publicly, inspect every hospital\'s stock, urgent blood needs, working hours, and service history, or submit a request.', 'Nidaam qaran oo isku xira dhiig-bixiyeyaasha, bukaannada, iyo bangiyada dhiigga isbitaalada. Ku soo bandhig xogtaada dhiig-bixinta website-ka, arag isbitaal walba dhiigga uu hayo, kan uu u baahan yahay, saacadaha shaqada, iyo tirada dadka uu caawiyey.')) ?></p>
    <div class="actions">
      <a class="btn" href="find_donors.php#offer-blood-form">+ <?= h(t('Offer Blood (Donor)', 'Dhiig Bixi (Dhiig-bixiye)')) ?></a>
      <a class="btn navy" href="hospital_blood.php"><?= h(t('Hospitals: Stock & Needs', 'Isbitaalada: Keydka & Baahida')) ?></a>
      <a class="btn outline" href="create_request.php"><?= h(t('Request Blood', 'Codso Dhiig')) ?></a>
    </div>
  </div>
  <div class="hero-open-space" aria-hidden="true"></div>
</section>

<div class="stats">
  <div class="stat"><strong><?= $d + $oCount ?></strong><span><?= h(t('Available Donors (Open Directory)', 'Dhiig-bixiyeyaasha Diyaarka ah')) ?></span></div>
  <div class="stat"><strong><?= $hCount ?></strong><span><?= h(t('Hospital Blood Banks', 'Bangiyada Dhiigga Isbitaalada')) ?></span></div>
  <div class="stat"><strong><?= $r ?></strong><span><?= h(t('Active Public Blood Requests', 'Codsiyada Dhiigga ee Furan')) ?></span></div>
</div>

<!-- HOSPITALS OVERVIEW -->
<section class="section">
  <div class="headrow">
    <div>
      <div class="eyebrow"><?= h(t('HOSPITAL BLOOD BANKS DIRECTORY', 'ISBITAALADA & BANGIYADA DHIIGGA')) ?></div>
      <h2><?= h(t('Hospital Stock, Needs, Hours & People Served', 'Isbitaal Walba: Dhiigga Yaalla, Kan La Rabo, Saacadaha & Tirada La Siiyey')) ?></h2>
    </div>
    <a class="btn sm navy" href="hospital_blood.php"><?= h(t('Open Full Hospital Directory', 'Eeg Dhammaan Isbitaalada')) ?></a>
  </div>
  <?php foreach ($hospitals as $hosp):
      $hid = (int)$hosp['id'];
      $stocks = $pdo->query("SELECT blood_group, units FROM hospital_blood_stock WHERE hospital_id=$hid ORDER BY blood_group")->fetchAll();
      $needs = $pdo->query("SELECT blood_group, units_needed, urgency FROM hospital_blood_needs WHERE hospital_id=$hid AND units_needed > 0 ORDER BY FIELD(urgency,'emergency','urgent','routine')")->fetchAll();
      $hospImg = hospital_photo_src($hosp['image_url'] ?? null, $hosp['name'], trim(($hosp['district'] ? $hosp['district'] . ', ' : '') . $hosp['city']));
      $liveServed = (int)$pdo->query("SELECT COUNT(*) FROM hospital_patient_requests WHERE hospital_id=$hid AND status IN ('partial','fulfilled') AND units_given > 0")->fetchColumn();
      $totalStockUnits = array_sum(array_map(fn($x) => (int)$x['units'], $stocks));
      ?>
      <article class="hosp-card">
        <div class="hosp-top">
          <img src="<?= h($hospImg) ?>" alt="<?= h($hosp['name']) ?>" class="hosp-thumb">
          <div>
            <div class="hosp-title-row">
              <h3><?= h($hosp['name']) ?></h3>
              <span class="pill accepted"><?= h(t('Blood Bank', 'Bangiga Dhiigga')) ?></span>
            </div>
            <div class="hosp-meta-row">
              <span class="info-chip">📍 <?= !empty($hosp['district']) ? h($hosp['district']) . ', ' : '' ?><?= h($hosp['city']) ?><?= !empty($hosp['address']) ? ' — ' . h($hosp['address']) : '' ?></span>
              <?php if (!empty($hosp['phone'])): ?><span class="info-chip">☎ <a href="tel:<?= h($hosp['phone']) ?>"><?= h($hosp['phone']) ?></a></span><?php endif; ?>
              <span class="info-chip">🕒 <?= h($hosp['working_hours'] ?: 'Open 24/7') ?></span>
            </div>
          </div>
          <div class="hosp-actions">
            <a class="btn sm" href="hospital_blood.php#h-<?= $hid ?>"><?= h(t('Deposit Blood', 'Dhiig Dhig')) ?></a>
            <a class="btn sm navy" href="hospital_blood.php#h-<?= $hid ?>"><?= h(t('Request Blood', 'Dalbo Dhiig')) ?></a>
          </div>
        </div>

        <div class="hosp-kpis">
          <div class="hosp-kpi">
            <small><?= h(t('AVAILABLE BLOOD STOCK', 'WADARTA DHIIGGA YAALLA')) ?></small>
            <strong><?= $totalStockUnits ?> <?= h(t('units available', 'cutub diyaar ah')) ?></strong>
          </div>
          <div class="hosp-kpi">
            <small><?= h(t('URGENT NEEDS', 'BAAHIYADA DEGDEGGA AH')) ?></small>
            <strong><?= count($needs) ?> <?= h(t('blood type(s) needed', 'nooc oo la rabo')) ?></strong>
          </div>
          <div class="hosp-kpi highlight">
            <small><?= h(t('PEOPLE GIVEN BLOOD (RECENT YEARS)', 'DADKA DHIIGGA LA SIIYEY SANADIHII DAMBE')) ?></small>
            <strong><?= h($hosp['yearly_served_stats'] ?: t('Active service record', 'Diiwaan firfircoon')) ?></strong>
            <div style="margin-top:4px"><span class="pill accepted">+<?= $liveServed ?> <?= h(t('Verified Online', 'Online la xaqiijiyey')) ?></span></div>
          </div>
        </div>

        <div class="hosp-panels">
          <div class="hosp-panel-box">
            <div class="hosp-panel-head">
              <small><?= h(t('AVAILABLE BLOOD INVENTORY', 'DHIIGGA YAALLA ISBITAALKA')) ?></small>
              <span class="pill"><?= count($stocks) ?> <?= h(t('groups', 'nooc')) ?></span>
            </div>
            <?php if (!$stocks): ?>
              <p class="note" style="margin:0"><?= h(t('Not yet updated', 'Weli lama gelin')) ?></p>
            <?php else: ?>
              <div class="hb-grid">
                <?php foreach ($stocks as $st): ?>
                  <div class="hb-tile <?= (int)$st['units'] > 0 ? '' : 'zero' ?>">
                    <b><?= h($st['blood_group']) ?></b>
                    <span><?= (int)$st['units'] ?> <?= h(t('u', 'cutub')) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="hosp-panel-box">
            <div class="hosp-panel-head">
              <small><?= h(t('BLOOD NEEDED BY HOSPITAL', 'DHIIGGA UU ISBITAALKU U BAAHAN YAHAY')) ?></small>
              <span class="pill <?= $needs ? 'pending' : 'accepted' ?>"><?= count($needs) ?></span>
            </div>
            <?php if (!$needs): ?>
              <p class="note" style="margin:0"><?= h(t('No urgent shortage declared', 'Baahi degdeg ah ma jirto')) ?></p>
            <?php else: ?>
              <div class="hn-list">
                <?php foreach ($needs as $nd): ?>
                  <div class="hn-item <?= h($nd['urgency']) ?>">
                    <div>
                      <span class="blood-badge" style="min-width:38px;height:28px;font-size:13px"><?= h($nd['blood_group']) ?></span>
                      <b style="margin-left:8px;color:var(--navy)"><?= (int)$nd['units_needed'] ?> <?= h(t('units needed', 'cutub la rabo')) ?></b>
                    </div>
                    <span class="pill <?= h($nd['urgency']) ?>"><?= h(urgency_text($nd['urgency'])) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </article>
  <?php endforeach; ?>
</section>

<!-- PUBLIC BLOOD DONORS -->
<section class="section">
  <div class="headrow">
    <div>
      <div class="eyebrow"><?= h(t('OPEN DONOR DIRECTORY', 'DHIIG-BIXIYEYAASHA — QOF WALBA WUU ARKAA')) ?></div>
      <h2><?= h(t('Blood Donors Available to Contact', 'Dhiig-bixiyeyaasha Diyaarka ah & Xogtooda Oo Dhan')) ?></h2>
    </div>
    <div class="inline">
      <a class="btn sm" href="find_donors.php#offer-blood-form">+ <?= h(t('Post Your Donor Details', 'Soo Bandhig Xogtaada')) ?></a>
      <a class="btn sm light" href="find_donors.php"><?= h(t('View All Donors', 'Eeg Dhammaan')) ?></a>
    </div>
  </div>
  <div class="cards">
    <?php foreach ($donorOffers as $do): ?>
      <article class="card">
        <div class="headrow" style="margin-bottom:8px">
          <span class="blood-badge"><?= h($do['blood_group']) ?></span>
          <span class="pill accepted"><?= h(t('Donor Offer', 'Dhiig-bixiye')) ?></span>
        </div>
        <h3><?= h($do['donor_name']) ?></h3>
        <p class="note">📍 <?= h(($do['district'] ? $do['district'] . ', ' : '') . $do['city']) ?></p>
        <p class="note">👤 <?= h(($do['gender'] ?: '—') . ($do['age'] ? ' · ' . $do['age'] . ' yrs' : '')) ?></p>
        <p style="margin:6px 0">☎ <a href="tel:<?= h($do['donor_phone']) ?>"><b><?= h($do['donor_phone']) ?></b></a></p>
      </article>
    <?php endforeach; ?>
    <?php foreach ($regDonors as $rd): ?>
      <article class="card">
        <div class="headrow" style="margin-bottom:8px">
          <span class="blood-badge"><?= h($rd['blood_group']) ?></span>
          <span class="pill accepted"><?= h(t('Registered Donor', 'Diiwaangashan')) ?></span>
        </div>
        <h3><?= h($rd['full_name']) ?></h3>
        <p class="note">📍 <?= h($rd['city']) ?><?= !empty($rd['address']) ? ' · ' . h($rd['address']) : '' ?></p>
        <p class="note">👤 <?= h(($rd['gender'] ?: '—') . (!empty($rd['age']) ? ' · ' . $rd['age'] . ' yrs' : '')) ?></p>
        <p style="margin:6px 0">☎ <a href="tel:<?= h($rd['phone']) ?>"><b><?= h($rd['phone']) ?></b></a></p>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<!-- PUBLIC BOARD -->
<section class="section" id="public-board">
  <div class="headrow">
    <div>
      <div class="eyebrow"><?= h(t('PUBLIC BLOOD REQUESTS & STAFF ALERTS', 'CODSIYADA GUUD & FARIIMAHA SHAQAALAHA')) ?></div>
      <h2><?= h(t('Patients & Hospitals Currently Requesting Blood', 'Dadka & Isbitaalada Hadda Dhiigga Dalbanaya')) ?></h2>
    </div>
    <a class="btn sm navy" href="create_request.php">+ <?= h(t('Post Blood Request', 'Soo Bandhig Codsi')) ?></a>
  </div>
  <?php if ($broadcasts): ?>
    <div class="cards" style="margin-bottom:18px">
      <?php foreach ($broadcasts as $bc): ?>
        <article class="card">
          <span class="pill <?= $bc['broadcast_type'] === 'hospital_stock' ? 'accepted' : 'pending' ?>"><?= h($bc['broadcast_type']) ?><?= $bc['blood_group'] ? ' · ' . h($bc['blood_group']) : '' ?></span>
          <h3><?= h($bc['title']) ?></h3>
          <p><?= h($bc['message']) ?></p>
          <?php if ($bc['location']): ?><p class="note">📍 <?= h($bc['location']) ?></p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($publicRequests): ?>
    <div class="cards">
      <?php foreach ($publicRequests as $pr):
          $rawReqImg = is_safe_image_url((string)($pr['hospital_image'] ?? '')) ? $pr['hospital_image'] : ($pr['hosp_img'] ?? null);
          $imgSrc = hospital_photo_src($rawReqImg, $pr['hospital'], trim(($pr['hospital_district'] ? $pr['hospital_district'] . ', ' : '') . $pr['city']));
          ?>
        <article class="card">
          <img src="<?= h($imgSrc) ?>" alt="<?= h($pr['hospital']) ?>" style="width:100%;height:130px;object-fit:cover;border-radius:10px;margin-bottom:10px">
          <span class="pill <?= $pr['urgency'] === 'emergency' ? 'declined' : 'pending' ?>"><?= h($pr['blood_group']) ?> · <?= (int)$pr['units'] ?>u · <?= h(urgency_text($pr['urgency'])) ?></span>
          <h3><?= h($pr['hospital']) ?></h3>
          <p class="note" style="margin:4px 0">📍 <?= h($pr['location'] ?: ($pr['hospital'] . ', ' . $pr['city'])) ?></p>
          <p class="note" style="margin:4px 0">🩺 <?= h($pr['reason'] ?: ($pr['notes'] ?: '—')) ?></p>
          <p style="margin:8px 0 0"><b><?= h($pr['requester_name']) ?></b> · <a href="tel:<?= h($pr['requester_phone']) ?>"><?= h($pr['requester_phone']) ?></a></p>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="section panel" style="margin-top:42px">
  <div class="eyebrow"><?= h(t('IMPORTANT HEALTH NOTICE', 'OGAYSIIS CAAFIMAAD OO MUHIIM AH')) ?></div>
  <h2><?= h(t('Medical teams protect patients.', 'Kooxaha caafimaadku waxay ilaaliyaan bukaannada.')) ?></h2>
  <p class="lead"><?= h(t('SOMALI NATIONAL BLOOD is a blood donation connection platform. Qualified healthcare professionals and hospital laboratory testing must confirm blood compatibility, donor eligibility, and safety before transfusion.', 'SOMALI NATIONAL BLOOD waa nidaam isku-xir. Dhakhaatiirta iyo shaybaarka isbitaalka ayaa mar walba xaqiijinaya is-waafajinta iyo badqabka dhiigga ka hor dhiig-shubidda.')) ?></p>
</section>

<?php include 'includes/footer.php'; ?>

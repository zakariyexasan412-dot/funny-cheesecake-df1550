<?php
if (!defined('SNBDS_DASH_LOADED') || $u['role'] !== 'hospital') {
    http_response_code(403);
    exit('Access denied');
}

$hid = (int)$u['hospital_id'];
$hStmt = $pdo->prepare('SELECT * FROM hospitals WHERE id=?');
$hStmt->execute([$hid]);
$hosp = $hStmt->fetch();

if (!$hosp): ?>
  <div class="alert"><?= h(t('Hospital profile record not found. Contact the System Owner.', 'Xogta isbitaalka lama helin. La xiriir maamulka sare.')) ?></div>
  <?php return;
endif;

$section = $_GET['section'] ?? 'overview';
$validSections = ['overview', 'stock', 'needs', 'donors', 'orders', 'transactions', 'profile'];
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

$counts = $pdo->prepare(
    "SELECT
        (SELECT COALESCE(SUM(units),0) FROM hospital_blood_stock WHERE hospital_id=?) AS total_units,
        (SELECT COUNT(*) FROM hospital_blood_needs WHERE hospital_id=? AND units_needed>0) AS need_cnt,
        (SELECT COUNT(*) FROM hospital_donations WHERE hospital_id=? AND status IN ('pending','confirmed')) AS pending_don,
        (SELECT COUNT(*) FROM hospital_patient_requests WHERE hospital_id=? AND status IN ('pending','approved','partial')) AS active_ord,
        (SELECT COUNT(*) FROM hospital_patient_requests WHERE hospital_id=? AND status IN ('partial','fulfilled') AND units_given>0) AS fulfilled_ord"
);
$counts->execute([$hid, $hid, $hid, $hid, $hid]);
$hc = $counts->fetch();

$stockMap = array_fill_keys($groups, 0);
$stAllStmt = $pdo->prepare('SELECT blood_group, units, updated_at FROM hospital_blood_stock WHERE hospital_id=? ORDER BY blood_group');
$stAllStmt->execute([$hid]);
$stockRowsAll = $stAllStmt->fetchAll();
foreach ($stockRowsAll as $sr) {
    $stockMap[$sr['blood_group']] = (int)$sr['units'];
}
$methodsList = array_filter(array_map('trim', explode(',', (string)($hosp['issuing_methods'] ?? ''))));

$navItems = [
    'overview'     => [t('Overview', 'Guudmar'), ''],
    'stock'        => [t('Blood Stock', 'Keydka Dhiigga'), ''],
    'needs'        => [t('Blood Needs', 'Baahida Dhiigga'), (int)$hc['need_cnt']],
    'donors'       => [t('Incoming Donors', 'Dhiig-bixiyeyaasha'), (int)$hc['pending_don']],
    'orders'       => [t('Patient Orders', 'Dalabyada Bukaannada'), (int)$hc['active_ord']],
    'transactions' => [t('Stock Transactions', 'Diiwaanka Keydka'), ''],
    'profile'      => [t('Hospital Profile & Hours', 'Xogta & Saacadaha'), ''],
];
?>
<button type="button" class="btn sm light dash-sidebar-toggle" onclick="document.getElementById('dashSidebar').classList.toggle('open')">
  ☰ <?= h(t('Hospital Menu', 'Liiska Isbitaalka')) ?>
</button>
<div class="dash-shell">
  <aside class="dash-sidebar" id="dashSidebar">
    <div class="dash-role-badge">
      <div>
        <small><?= h(t('HOSPITAL BLOOD BANK', 'BANGIGA DHIIGGA ISBITAALKA')) ?></small>
        <b><?= h($hosp['name']) ?></b>
      </div>
    </div>
    <nav class="dash-nav">
      <?php foreach ($navItems as $sk => [$label, $badge]): ?>
        <a href="dashboard.php?section=<?= h($sk) ?>" class="<?= $section === $sk ? 'active' : '' ?>">
          <span><?= h($label) ?></span>
          <?php if ($badge !== '' && (int)$badge > 0): ?>
            <span class="badge"><?= (int)$badge ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
      <hr style="border:0;border-top:1px solid var(--line);margin:8px 0">
      <a href="hospital_blood.php#h-<?= $hid ?>"><?= h(t('Public Hospital Page', 'Bogga Guud ee Isbitaalka')) ?> →</a>
      <a href="questions.php"><?= h(t('Questions & Support', 'Su\'aalo & Taageero')) ?> →</a>
    </nav>
  </aside>

  <div class="dash-main">
    <div class="headrow">
      <div>
        <div class="eyebrow"><?= h($hosp['name']) ?> · <?= h(t('BLOOD BANK MANAGEMENT', 'MAAMULKA BANGIGA DHIIGGA')) ?></div>
        <h1 class="title" style="margin:2px 0"><?= h($navItems[$section][0]) ?></h1>
      </div>
      <a class="btn sm outline" href="hospital_blood.php#h-<?= $hid ?>"><?= h(t('View Public Card', 'Eeg Bogga Guud')) ?></a>
    </div>

    <?php if ($section === 'overview'):
        $recentOrders = $pdo->prepare("SELECT * FROM hospital_patient_requests WHERE hospital_id=? AND status IN ('pending','approved','partial') ORDER BY FIELD(urgency,'emergency','urgent','routine'), created_at DESC LIMIT 5");
        $recentOrders->execute([$hid]);
        $rOrders = $recentOrders->fetchAll();

        $recentNeeds = $pdo->prepare("SELECT * FROM hospital_blood_needs WHERE hospital_id=? AND units_needed>0 ORDER BY FIELD(urgency,'emergency','urgent','routine') LIMIT 6");
        $recentNeeds->execute([$hid]);
        $rNeeds = $recentNeeds->fetchAll();
        ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= (int)$hc['total_units'] ?></strong><span><?= h(t('Total blood units in stock', 'Wadarta dhiigga yaalla')) ?></span></div>
          <div class="stat"><strong><?= (int)$hc['need_cnt'] ?></strong><span><?= h(t('Blood groups needed', 'Noocyada la rabo')) ?></span></div>
          <div class="stat"><strong><?= (int)$hc['pending_don'] ?></strong><span><?= h(t('Pending donor deposits', 'Dhiig-bixiye sugaya')) ?></span></div>
          <div class="stat"><strong><?= (int)$hc['active_ord'] ?></strong><span><?= h(t('Active patient orders', 'Dalabyada furan')) ?></span></div>
        </div>

        <div class="panel" style="margin-top:20px">
          <div class="headrow">
            <h3 style="margin:0"><?= h(t('Live Stock by Blood Group', 'Keydka Noocyada Dhiigga')) ?></h3>
            <a class="btn sm light" href="dashboard.php?section=stock"><?= h(t('Update Stock', 'Cusbooneysii Keydka')) ?></a>
          </div>
          <div class="stock-grid" style="margin-top:10px;margin-bottom:0">
            <?php foreach ($stockMap as $bgKey => $bgUnits): ?>
              <div class="stock-tile <?= $bgUnits === 0 ? 'empty-stock' : ($bgUnits < 3 ? 'low' : '') ?>">
                <b><?= h($bgKey) ?></b>
                <span class="pill <?= $bgUnits > 0 ? 'accepted' : 'declined' ?>"><?= $bgUnits ?>u</span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="grid-2 section" style="padding-top:20px">
          <div class="panel">
            <div class="headrow">
              <h3 style="margin:0"><?= h(t('Pending / Partial Patient Orders', 'Dalabyada Bukaanka ee Furan')) ?></h3>
              <a class="btn sm light" href="dashboard.php?section=orders"><?= h(t('Manage Orders', 'Maamul')) ?></a>
            </div>
            <?php if (!$rOrders): ?>
              <div class="empty"><?= h(t('No open patient orders right now.', 'Dalabyo furan hadda ma jiraan.')) ?></div>
            <?php else: ?>
              <div class="table-wrap"><table style="min-width:100%">
                <tr><th><?= h(t('Patient', 'Bukaan')) ?></th><th><?= h(t('Blood / Given', 'Dhiig / Siiyey')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th></tr>
                <?php foreach ($rOrders as $ro): ?>
                  <tr>
                    <td><b><?= h($ro['patient_name']) ?></b><br><span class="note"><?= h($ro['patient_phone']) ?></span></td>
                    <td><b><?= h($ro['blood_group']) ?></b> · <?= (int)$ro['units_given'] ?>/<?= (int)$ro['units'] ?>u</td>
                    <td><span class="pill <?= h($ro['status']) ?>"><?= h(status_text($ro['status'])) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </table></div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="headrow">
              <h3 style="margin:0"><?= h(t('Active Blood Shortages', 'Baahida Dhiigga Isbitaalka')) ?></h3>
              <a class="btn sm light" href="dashboard.php?section=needs"><?= h(t('Manage Needs', 'Maamul')) ?></a>
            </div>
            <?php if (!$rNeeds): ?>
              <div class="empty"><?= h(t('No urgent needs declared.', 'Baahi degdeg ah hadda ma jirto.')) ?></div>
            <?php else: ?>
              <div class="table-wrap"><table style="min-width:100%">
                <tr><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Needed', 'Baahida')) ?></th><th><?= h(t('Urgency', 'Heerka')) ?></th></tr>
                <?php foreach ($rNeeds as $rn): ?>
                  <tr><td><b><?= h($rn['blood_group']) ?></b></td><td><span class="pill pending"><?= (int)$rn['units_needed'] ?>u</span></td><td><span class="pill <?= h($rn['urgency']) ?>"><?= h(urgency_text($rn['urgency'])) ?></span></td></tr>
                <?php endforeach; ?>
              </table></div>
            <?php endif; ?>
          </div>
        </div>

    <?php elseif ($section === 'stock'): ?>
        <div class="stock-grid">
          <?php foreach ($stockMap as $bgKey => $bgUnits): ?>
            <div class="stock-tile <?= $bgUnits === 0 ? 'empty-stock' : ($bgUnits < 3 ? 'low' : '') ?>">
              <b><?= h($bgKey) ?></b>
              <span class="pill <?= $bgUnits > 0 ? 'accepted' : 'declined' ?>"><?= $bgUnits ?> <?= h(t('units', 'cutub')) ?></span>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="grid-2">
          <div class="panel">
            <h3>+ <?= h(t('Add Received Blood Units to Existing Stock', 'Ku dar Dhiig Cusub Keydkii Hore')) ?></h3>
            <p class="note"><?= h(t('Protected by atomic row locking and duplicate-submission prevention.', 'Waxaa ilaaliya lock atomic ah si aan tiradu isku khaldin.')) ?></p>
            <form method="post" class="form-grid">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="form_nonce" value="<?= h(form_nonce()) ?>">
              <input type="hidden" name="action" value="add_stock">
              <label class="field"><?= h(t('Blood group *', 'Nooca dhiigga *')) ?>
                <select name="blood_group" required><?php foreach ($groups as $g): ?><option value="<?= $g ?>"><?= $g ?></option><?php endforeach; ?></select>
              </label>
              <label class="field"><?= h(t('Units to add (+) *', 'Cutubyada lagu darayo (+) *')) ?>
                <input type="number" name="units" min="1" max="100000" required>
              </label>
              <label class="field full"><?= h(t('Source / Note (optional)', 'Isha / Faahfaahin (ikhtiyaari)')) ?>
                <input name="tx_notes" placeholder="<?= h(t('e.g. Walk-in donor batch, transfer', 'Tusaale: Dhiig-bixiye yimid...')) ?>">
              </label>
              <div class="form-actions full"><button class="btn sm">+ <?= h(t('Add to Existing Stock', 'Ku dar Keydka')) ?></button></div>
            </form>
          </div>

          <div class="panel">
            <h3><?= h(t('Set Exact Total Stock Count', 'Deji Tirada Guud ee Saxda ah')) ?></h3>
            <p class="note"><?= h(t('Negative values are blocked. Every adjustment is recorded in Stock Transactions.', 'Tiro taban lama oggola. Isbeddel kasta waa la diiwaangeliyaa.')) ?></p>
            <form method="post" class="form-grid" onsubmit="return confirm('<?= h(t('Set exact total stock units for this blood group?', 'Ma hubtaa inaad dejiso tirada guud ee noocan?')) ?>')">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="form_nonce" value="<?= h(form_nonce()) ?>">
              <input type="hidden" name="action" value="update_stock">
              <label class="field"><?= h(t('Blood group *', 'Nooca dhiigga *')) ?>
                <select name="blood_group" required><?php foreach ($groups as $g): ?><option value="<?= $g ?>"><?= $g ?></option><?php endforeach; ?></select>
              </label>
              <label class="field"><?= h(t('Exact total units (>= 0) *', 'Tirada guud ee saxda ah *')) ?>
                <input type="number" name="units" min="0" max="100000" required>
              </label>
              <label class="field full"><?= h(t('Reason / Note (optional)', 'Sababta / Faahfaahin')) ?>
                <input name="tx_notes" placeholder="<?= h(t('Physical inventory reconciliation', 'Tirakoobka shaybaarka')) ?>">
              </label>
              <div class="form-actions full"><button class="btn sm navy"><?= h(t('Save Exact Total', 'Kaydi Tirada Guud')) ?></button></div>
            </form>
          </div>
        </div>

    <?php elseif ($section === 'needs'):
        $needsStmt = $pdo->prepare("SELECT * FROM hospital_blood_needs WHERE hospital_id=? AND units_needed>0 ORDER BY FIELD(urgency,'emergency','urgent','routine'), blood_group");
        $needsStmt->execute([$hid]);
        $needs = $needsStmt->fetchAll();
        ?>
        <div class="grid-2">
          <div class="panel">
            <h3><?= h(t('Add or Update Blood Need', 'Ku dar ama Cusbooneysii Baahida Dhiigga')) ?></h3>
            <form method="post" class="form-grid">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="update_need">
              <label class="field"><?= h(t('Blood group *', 'Nooca dhiigga *')) ?>
                <select name="blood_group" required><?php foreach ($groups as $g): ?><option value="<?= $g ?>"><?= $g ?></option><?php endforeach; ?></select>
              </label>
              <label class="field"><?= h(t('Units needed (0 clears) *', 'Cutubyada loo baahan yahay *')) ?>
                <input type="number" name="units_needed" min="0" max="10000" required>
              </label>
              <label class="field"><?= h(t('Priority *', 'Heerka *')) ?>
                <select name="urgency">
                  <option value="emergency"><?= h(urgency_text('emergency')) ?></option>
                  <option value="urgent" selected><?= h(urgency_text('urgent')) ?></option>
                  <option value="routine"><?= h(urgency_text('routine')) ?></option>
                </select>
              </label>
              <label class="field"><?= h(t('Ward / Reason Note', 'Qolka / Sababta')) ?>
                <input name="notes" placeholder="<?= h(t('Surgical ward, maternity...', 'Qalliinka, hooyada...')) ?>">
              </label>
              <div class="form-actions full"><button class="btn sm navy"><?= h(t('Save Blood Need', 'Kaydi Baahida')) ?></button></div>
            </form>
          </div>

          <div class="panel">
            <h3><?= h(t('Current Hospital Blood Needs', 'Baahiyaha Hadda Yaalla')) ?></h3>
            <?php if (!$needs): ?>
              <div class="empty"><?= h(t('No urgent needs declared right now.', 'Baahi dhiig hadda lama diiwaangelin.')) ?></div>
            <?php else: ?>
              <div class="table-wrap"><table style="min-width:100%">
                <tr><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Needed', 'Baahida')) ?></th><th><?= h(t('Priority', 'Heerka')) ?></th><th><?= h(t('Remove', 'Ka Saar')) ?></th></tr>
                <?php foreach ($needs as $nd): ?>
                  <tr>
                    <td><b><?= h($nd['blood_group']) ?></b></td>
                    <td><span class="pill pending"><?= (int)$nd['units_needed'] ?>u</span></td>
                    <td><span class="pill <?= h($nd['urgency']) ?>"><?= h(urgency_text($nd['urgency'])) ?></span><?= $nd['notes'] ? '<br><span class="note">' . h($nd['notes']) . '</span>' : '' ?></td>
                    <td>
                      <form method="post" onsubmit="return confirm('<?= h(t('Remove completed blood need?', 'Ma ka saartaa baahidan dhammaatay?')) ?>')">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="action" value="update_need">
                        <input type="hidden" name="blood_group" value="<?= h($nd['blood_group']) ?>">
                        <input type="hidden" name="units_needed" value="0">
                        <input type="hidden" name="urgency" value="routine">
                        <button class="btn sm light"><?= h(t('Clear', 'Tirtir')) ?></button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </table></div>
            <?php endif; ?>
          </div>
        </div>

    <?php elseif ($section === 'donors'):
        $dSt = $_GET['status'] ?? '';
        $dBg = $_GET['blood_group'] ?? '';
        $dQ = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;

        $where = ' WHERE hospital_id = ?';
        $args = [$hid];
        if (in_array($dSt, ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
            $where .= ' AND status = ?';
            $args[] = $dSt;
        }
        if (in_array($dBg, $groups, true)) {
            $where .= ' AND blood_group = ?';
            $args[] = $dBg;
        }
        if ($dQ !== '') {
            $where .= ' AND (donor_name LIKE ? OR donor_phone LIKE ?)';
            $like = '%' . $dQ . '%';
            array_push($args, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM hospital_donations $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $donStmt = $pdo->prepare("SELECT * FROM hospital_donations $where ORDER BY FIELD(status,'pending','confirmed','completed','cancelled'), created_at DESC LIMIT $perPage OFFSET $offset");
        $donStmt->execute($args);
        $donations = $donStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="donors">
          <input name="q" value="<?= h($dQ) ?>" placeholder="<?= h(t('Search donor name or phone...', 'Raadi magaca dhiig-bixiyaha ama telefoon...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $dBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <select name="status">
            <option value=""><?= h(t('All statuses', 'Dhammaan xaaladaha')) ?></option>
            <?php foreach (['pending', 'confirmed', 'completed', 'cancelled'] as $st): ?><option value="<?= $st ?>" <?= $dSt === $st ? 'selected' : '' ?>><?= h(status_text($st)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=donors"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>

        <div class="panel">
          <p class="note"><?= h(t('Marking a donation Completed adds its blood units to your stock ONCE (guarded by database locks and stock_credited lock).', 'Marka dhiig-dhigista la dhigo Dhammaystiran, dhiigga hal mar oo keliya ayaa keydka lagu daraa si aan loo labanlaabin.')) ?></p>
          <?php if (!$donations): ?>
            <div class="empty"><?= h(t('No donor deposits match your filter.', 'Dhiig-bixiye lama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Donor Details', 'Xogta Dhiig-bixiyaha')) ?></th><th><?= h(t('Blood / Units', 'Dhiig / Cutubyo')) ?></th><th><?= h(t('Date & Notes', 'Taariikh / Faahfaahin')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th><th><?= h(t('Actions', 'Tallaabo')) ?></th></tr>
              <?php foreach ($donations as $dn): ?>
                <tr>
                  <td>
                    <b><?= h($dn['donor_name']) ?></b><br>
                    <a href="tel:<?= h($dn['donor_phone']) ?>"><?= h($dn['donor_phone']) ?></a>
                    <?= !empty($dn['donor_email']) ? '<br><span class="note">' . h($dn['donor_email']) . '</span>' : '' ?>
                    <?= !empty($dn['donor_city']) || !empty($dn['donor_address']) ? '<br><span class="note">' . h(trim(($dn['donor_address'] ?? '') . ' ' . ($dn['donor_city'] ?? ''))) . '</span>' : '' ?>
                  </td>
                  <td>
                    <b><?= h($dn['blood_group']) ?></b> · <?= (int)$dn['units'] ?>u
                    <?php if ((int)$dn['stock_credited'] === 1): ?>
                      <br><span class="pill accepted"><?= h(t('Added to Stock', 'Keydka Lagu Daray')) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?= h($dn['preferred_date']) ?><?= $dn['notes'] ? '<br><span class="note">' . h($dn['notes']) . '</span>' : '' ?></td>
                  <td><span class="pill <?= h($dn['status']) ?>"><?= h(status_text($dn['status'])) ?></span></td>
                  <td>
                    <?php if ($dn['status'] === 'completed' || $dn['status'] === 'cancelled'): ?>
                      <span class="note"><?= h(t('Locked', 'Xiran')) ?></span>
                    <?php else: ?>
                      <form method="post" class="inline">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="form_nonce" value="<?= h(form_nonce()) ?>">
                        <input type="hidden" name="action" value="donation_status">
                        <input type="hidden" name="donation_id" value="<?= (int)$dn['id'] ?>">
                        <?php if ($dn['status'] === 'pending'): ?>
                          <button class="btn sm light" name="status" value="confirmed"><?= h(t('Confirm', 'Aqbal')) ?></button>
                        <?php endif; ?>
                        <button class="btn sm" name="status" value="completed" onclick="return confirm('<?= h(t('Mark completed and credit +units to blood stock?', 'Ma dhammaystirtaa dhiig-dhigista oo keydka ma lagu daraa?')) ?>')"><?= h(t('Complete & Add Stock', 'Dhammaystir')) ?></button>
                        <button class="btn sm danger" name="status" value="cancelled" onclick="return confirm('<?= h(t('Cancel this donor deposit?', 'Ma joojisaa ballantan?')) ?>')">✕</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'donors', 'q' => $dQ, 'blood_group' => $dBg, 'status' => $dSt]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'orders'):
        $oSt = $_GET['status'] ?? '';
        $oBg = $_GET['blood_group'] ?? '';
        $oQ = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;

        $where = ' WHERE hospital_id = ?';
        $args = [$hid];
        if (in_array($oSt, ['pending', 'approved', 'partial', 'fulfilled', 'declined', 'cancelled'], true)) {
            $where .= ' AND status = ?';
            $args[] = $oSt;
        }
        if (in_array($oBg, $groups, true)) {
            $where .= ' AND blood_group = ?';
            $args[] = $oBg;
        }
        if ($oQ !== '') {
            $where .= ' AND (patient_name LIKE ? OR patient_phone LIKE ? OR reason LIKE ?)';
            $like = '%' . $oQ . '%';
            array_push($args, $like, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM hospital_patient_requests $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $prStmt = $pdo->prepare("SELECT * FROM hospital_patient_requests $where ORDER BY FIELD(status,'pending','approved','partial','fulfilled','declined','cancelled'), FIELD(urgency,'emergency','urgent','routine'), created_at DESC LIMIT $perPage OFFSET $offset");
        $prStmt->execute($args);
        $patientOrders = $prStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="orders">
          <input name="q" value="<?= h($oQ) ?>" placeholder="<?= h(t('Search patient name, phone or reason...', 'Raadi bukaanka, telefoon ama sabab...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $oBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <select name="status">
            <option value=""><?= h(t('All statuses', 'Dhammaan xaaladaha')) ?></option>
            <?php foreach (['pending', 'approved', 'partial', 'fulfilled', 'declined', 'cancelled'] as $st): ?><option value="<?= $st ?>" <?= $oSt === $st ? 'selected' : '' ?>><?= h(status_text($st)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=orders"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>

        <div class="panel">
          <p class="note"><?= h(t('Supply partial or full units below. Stock is deducted atomically for the exact delta supplied and repeated deductions are automatically blocked.', 'Halkan ku caddee cutubyada dhabta ah ee la siiyey (qayb ama dhan). Keydka si toos ah ayaa looga jaraa inta cusub oo keliya.')) ?></p>
          <?php if (!$patientOrders): ?>
            <div class="empty"><?= h(t('No patient blood orders match your filter.', 'Dalabyo bukaan lagama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr>
                <th><?= h(t('Patient / Location', 'Bukaan / Goobta')) ?></th>
                <th><?= h(t('Blood & Progress', 'Dhiigga & Horumarka')) ?></th>
                <th><?= h(t('Method / Date', 'Qaabka / Taariikhda')) ?></th>
                <th><?= h(t('Status', 'Xaalad')) ?></th>
                <th><?= h(t('Supply Blood / Decide', 'Bixi Dhiig / Go\'aan')) ?></th>
              </tr>
              <?php foreach ($patientOrders as $po): ?>
                <tr>
                  <td>
                    <b><?= h($po['patient_name']) ?></b>
                    <?= (int)$po['is_private'] === 1 ? '<span class="pill" style="margin-left:4px">' . h(t('Private', 'Gaar ah')) . '</span>' : '' ?><br>
                    <a href="tel:<?= h($po['patient_phone']) ?>"><?= h($po['patient_phone']) ?></a>
                    <?= !empty($po['patient_address']) ? '<br><span class="note">' . h($po['patient_address']) . '</span>' : '' ?>
                    <?= !empty($po['reason']) ? '<br><span class="note">' . h($po['reason']) . '</span>' : '' ?>
                  </td>
                  <td>
                    <b><?= h($po['blood_group']) ?></b> · <?= (int)$po['units'] ?> <?= h(t('requested', 'la dalbaday')) ?><br>
                    <span class="pill <?= (int)$po['units_given'] > 0 ? 'accepted' : '' ?>"><?= (int)$po['units_given'] ?> / <?= (int)$po['units'] ?> <?= h(t('supplied', 'la siiyey')) ?></span><br>
                    <span class="note"><?= h(t('Stock:', 'Keydka:')) ?> <b><?= $stockMap[$po['blood_group']] ?? 0 ?>u</b></span>
                  </td>
                  <td><?= h($issuingOpts[$po['issuing_method']] ?? ($po['issuing_method'] ?: '—')) ?><br><span class="note"><?= h($po['needed_date']) ?> · </span><span class="pill <?= h($po['urgency']) ?>"><?= h(urgency_text($po['urgency'])) ?></span></td>
                  <td><span class="pill <?= h($po['status']) ?>"><?= h(status_text($po['status'])) ?></span><?= $po['confirmed_at'] ? '<br><span class="note">' . h($po['confirmed_at']) . '</span>' : '' ?></td>
                  <td>
                    <?php if (in_array($po['status'], ['declined', 'cancelled'], true)): ?>
                      <span class="note"><?= h(t('Closed', 'Xiran')) ?></span>
                    <?php else: ?>
                      <form method="post" class="inline" style="margin-bottom:6px">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="form_nonce" value="<?= h(form_nonce()) ?>">
                        <input type="hidden" name="action" value="confirm_blood_given">
                        <input type="hidden" name="patient_req_id" value="<?= (int)$po['id'] ?>">
                        <input type="number" name="units_given" min="1" max="<?= (int)$po['units'] ?>" value="<?= (int)($po['units_given'] > 0 ? $po['units_given'] : $po['units']) ?>" style="width:68px;padding:6px">
                        <button class="btn sm"><?= h(t('Confirm Supplied', 'Xaqiiji Bixinta')) ?></button>
                      </form>
                      <?php if ((int)$po['units_given'] === 0): ?>
                        <form method="post" class="inline">
                          <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                          <input type="hidden" name="action" value="patient_req_status">
                          <input type="hidden" name="patient_req_id" value="<?= (int)$po['id'] ?>">
                          <?php if ($po['status'] === 'pending'): ?>
                            <button class="btn sm light" name="status" value="approved"><?= h(t('Approve', 'Oggolow')) ?></button>
                          <?php endif; ?>
                          <button class="btn sm danger" name="status" value="declined" onclick="return confirm('<?= h(t('Decline this blood order?', 'Ma diiddaa dalabkan dhiigga?')) ?>')"><?= h(t('Decline', 'Diid')) ?></button>
                        </form>
                      <?php endif; ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'orders', 'q' => $oQ, 'blood_group' => $oBg, 'status' => $oSt]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'transactions'):
        $txBg = $_GET['blood_group'] ?? '';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 15;
        $where = ' WHERE bst.hospital_id = ?';
        $args = [$hid];
        if (in_array($txBg, $groups, true)) {
            $where .= ' AND bst.blood_group = ?';
            $args[] = $txBg;
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM blood_stock_transactions bst $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $txStmt = $pdo->prepare(
            "SELECT bst.*, u.full_name AS actor_name
             FROM blood_stock_transactions bst
             LEFT JOIN users u ON u.id = bst.performed_by
             $where
             ORDER BY bst.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $txStmt->execute($args);
        $txRows = $txStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="transactions">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $txBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=transactions"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$txRows): ?>
            <div class="empty"><?= h(t('No stock transactions recorded yet.', 'Weli wax diiwaan keyd ah lama qorin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Date', 'Taariikh')) ?></th><th><?= h(t('Type', 'Nooca')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Change', 'Isbeddel')) ?></th><th><?= h(t('Balance', 'Haraa')) ?></th><th><?= h(t('Notes / By', 'Faahfaahin')) ?></th></tr>
              <?php foreach ($txRows as $tx): ?>
                <tr>
                  <td class="note"><?= h($tx['created_at']) ?></td>
                  <td><code><?= h($tx['tx_type']) ?></code></td>
                  <td><b><?= h($tx['blood_group']) ?></b></td>
                  <td><span class="pill <?= (int)$tx['change_units'] >= 0 ? 'accepted' : 'declined' ?>"><?= (int)$tx['change_units'] >= 0 ? '+' . (int)$tx['change_units'] : (int)$tx['change_units'] ?></span></td>
                  <td><b><?= (int)$tx['balance_after'] ?>u</b></td>
                  <td><?= h($tx['notes'] ?: '—') ?><br><span class="note"><?= h($tx['actor_name'] ?: 'System') ?></span></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'transactions', 'blood_group' => $txBg]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'profile'): ?>
        <div class="panel">
          <h3><?= h(t('Hospital Information, Operating Hours & Issuing Methods', 'Xogta Isbitaalka, Saacadaha Shaqada & Qaababka Bixinta')) ?></h3>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="update_methods">
            <label class="field"><?= h(t('Hospital Name *', 'Magaca Isbitaalka *')) ?>
              <input name="hospital_name" value="<?= h($hosp['name']) ?>" required>
            </label>
            <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
              <input name="city" value="<?= h($hosp['city']) ?>" required>
            </label>
            <label class="field"><?= h(t('District / Area', 'Degmada / Aagga')) ?>
              <input name="district" value="<?= h($hosp['district'] ?? '') ?>">
            </label>
            <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?>
              <input name="phone" value="<?= h($hosp['phone'] ?? '') ?>" required>
            </label>
            <label class="field"><?= h(t('Address / Street', 'Cinwaanka')) ?>
              <input name="address" value="<?= h($hosp['address'] ?? '') ?>">
            </label>
            <label class="field"><?= h(t('Hospital Photo URL (optional)', 'Link-ga Sawirka Isbitaalka')) ?>
              <input name="image_url" value="<?= h($hosp['image_url'] ?? '') ?>" placeholder="https://... or assets/...">
            </label>
            <label class="field"><?= h(t('Operating Hours *', 'Saacadaha Shaqada *')) ?>
              <input name="working_hours" value="<?= h($hosp['working_hours'] ?? '') ?>" required>
            </label>
            <label class="field"><?= h(t('People Given Blood (Recent Years)', 'Tirada Dadka Dhiigga La Siiyey Sanadihii Dambe')) ?>
              <input name="yearly_served_stats" value="<?= h($hosp['yearly_served_stats'] ?? '') ?>">
            </label>
            <div class="field full">
              <span><?= h(t('Blood Issuing Methods', 'Qaababka Dhiigga Loo Bixiyo')) ?></span>
              <div class="kv-grid" style="margin:6px 0">
                <?php foreach ($issuingOpts as $ov => $ol): ?>
                  <label style="display:flex;gap:8px;align-items:center;font-weight:600;background:var(--soft);padding:10px;border-radius:8px;cursor:pointer">
                    <input type="checkbox" name="issuing_methods[]" value="<?= h($ov) ?>" style="width:auto" <?= in_array($ov, $methodsList, true) ? 'checked' : '' ?>>
                    <span><?= h($ol) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <label class="field full"><?= h(t('Instructions for Patients', 'Tilmaamaha Bukaannada')) ?>
              <textarea name="issuing_notes" rows="3"><?= h($hosp['issuing_notes'] ?? '') ?></textarea>
            </label>
            <div class="form-actions full">
              <button class="btn"><?= h(t('Save Hospital Profile', 'Kaydi Xogta Isbitaalka')) ?></button>
            </div>
          </form>
        </div>
    <?php endif; ?>
  </div>
</div>

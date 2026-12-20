<?php
if (!defined('SNBDS_DASH_LOADED') || !is_staff_or_above()) {
    http_response_code(403);
    exit('Access denied');
}

$section = $_GET['section'] ?? 'overview';
$validSections = ['overview', 'alerts', 'shortages', 'stock', 'requests'];
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

$stCounts = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM hospital_blood_needs WHERE units_needed > 0) AS needs_cnt,
        (SELECT COUNT(*) FROM hospital_blood_stock WHERE units > 0) AS stock_cnt,
        (SELECT COUNT(*) FROM blood_requests WHERE is_private=0 AND status='pending') AS pub_reqs,
        (SELECT COUNT(*) FROM staff_broadcasts WHERE is_active=1) AS active_alerts"
)->fetch();

$hospitalsList = $pdo->query('SELECT id, name, city FROM hospitals ORDER BY name')->fetchAll();

$navItems = [
    'overview'  => [t('Overview & Emergency Alert', 'Guudmar & Fariin Degdeg ah'), ''],
    'alerts'    => [t('Public Announcements', 'Fariimaha Dadweynaha'), (int)$stCounts['active_alerts']],
    'shortages' => [t('Hospital Blood Shortages', 'Baahida Dhiigga Isbitaalada'), (int)$stCounts['needs_cnt']],
    'stock'     => [t('Available Hospital Stock', 'Keydka Dhiigga Isbitaalada'), ''],
    'requests'  => [t('Patient Blood Requests', 'Codsiyada Bukaannada'), (int)$stCounts['pub_reqs']],
];
?>
<button type="button" class="btn sm light dash-sidebar-toggle" onclick="document.getElementById('dashSidebar').classList.toggle('open')">
  ☰ <?= h(t('Staff Menu', 'Liiska Shaqaalaha')) ?>
</button>
<div class="dash-shell">
  <aside class="dash-sidebar" id="dashSidebar">
    <div class="dash-role-badge">
      <div>
        <small><?= h(t('BLOOD COORDINATION STAFF', 'SHAQAALAHA DHIIGGA')) ?></small>
        <b><?= h($u['full_name']) ?></b>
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
      <a href="create_request.php">+ <?= h(t('Post Blood Request', 'Diiwaangeli Codsi Dhiig')) ?></a>
      <a href="hospital_blood.php"><?= h(t('Hospital Directory', 'Bangiyada Dhiigga')) ?> →</a>
      <a href="profile.php"><?= h(t('My Profile', 'Xogtayda')) ?> →</a>
    </nav>
  </aside>

  <div class="dash-main">
    <div class="headrow">
      <div>
        <div class="eyebrow"><?= h(t('STAFF COORDINATION', 'ISKU-XIRKA SHAQAALAHA')) ?></div>
        <h1 class="title" style="margin:2px 0"><?= h($navItems[$section][0]) ?></h1>
      </div>
      <a class="btn sm navy" href="create_request.php">+ <?= h(t('Post Patient Blood Request', 'Dir Codsi Dhiig')) ?></a>
    </div>

    <?php if ($section === 'overview'):
        $hospNeedsTop = $pdo->query(
            "SELECT h.name AS hospital_name, h.city, hbn.*
             FROM hospital_blood_needs hbn
             JOIN hospitals h ON h.id = hbn.hospital_id
             WHERE hbn.units_needed > 0
             ORDER BY FIELD(hbn.urgency,'emergency','urgent','routine'), hbn.updated_at DESC
             LIMIT 6"
        )->fetchAll();
        $hospStockTop = $pdo->query(
            "SELECT h.name AS hospital_name, h.city, hbs.*
             FROM hospital_blood_stock hbs
             JOIN hospitals h ON h.id = hbs.hospital_id
             WHERE hbs.units > 0
             ORDER BY hbs.units DESC
             LIMIT 6"
        )->fetchAll();
        ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= (int)$stCounts['needs_cnt'] ?></strong><span><?= h(t('Hospital blood shortages', 'Baahiyaha isbitaalada')) ?></span></div>
          <div class="stat"><strong><?= (int)$stCounts['stock_cnt'] ?></strong><span><?= h(t('Available hospital stocks', 'Keydka isbitaalada')) ?></span></div>
          <div class="stat"><strong><?= (int)$stCounts['pub_reqs'] ?></strong><span><?= h(t('Open patient requests', 'Codsiyada furan')) ?></span></div>
          <div class="stat"><strong><?= (int)$stCounts['active_alerts'] ?></strong><span><?= h(t('Active public alerts', 'Fariimaha muuqda')) ?></span></div>
        </div>

        <div class="grid-2 section" style="padding-top:24px">
          <div class="panel">
            <h3><?= h(t('Publish Blood Emergency Alert / Announcement', 'Soo Bandhig Fariin Degdeg ah ama Ogeysiis')) ?></h3>
            <form method="post" class="form-grid">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="create_broadcast">
              <label class="field"><?= h(t('Alert Type', 'Nooca Fariinta')) ?>
                <select name="broadcast_type">
                  <option value="hospital_need"><?= h(t('Hospital Needs Blood', 'Isbitaal Dhiig U Baahan')) ?></option>
                  <option value="hospital_stock"><?= h(t('Hospital Has Blood Available', 'Isbitaal Dhiig Haya')) ?></option>
                  <option value="patient_request"><?= h(t('Patient Needs Blood', 'Qof Dhiig U Baahan')) ?></option>
                  <option value="general"><?= h(t('General Notice', 'Ogeysiis Guud')) ?></option>
                </select>
              </label>
              <label class="field"><?= h(t('Hospital (optional)', 'Isbitaalka')) ?>
                <select name="hospital_id">
                  <option value="">—</option>
                  <?php foreach ($hospitalsList as $hl): ?>
                    <option value="<?= (int)$hl['id'] ?>"><?= h($hl['name']) ?> (<?= h($hl['city']) ?>)</option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="field"><?= h(t('Blood Group', 'Nooca Dhiigga')) ?>
                <select name="blood_group">
                  <option value=""><?= h(t('All', 'Dhammaan')) ?></option>
                  <?php foreach ($groups as $g): ?><option value="<?= $g ?>"><?= $g ?></option><?php endforeach; ?>
                </select>
              </label>
              <label class="field"><?= h(t('Location *', 'Halka la joogo *')) ?>
                <input name="location" required placeholder="<?= h(t('City, District, Hospital', 'Magaalo, Degmo, Isbitaal')) ?>">
              </label>
              <label class="field full"><?= h(t('Alert Title *', 'Cinwaanka Fariinta *')) ?>
                <input name="title" required placeholder="<?= h(t('e.g. Digfeer Hospital urgently needs O- blood', 'Tusaale: Isbitaalka Digfeer wuxuu u baahan yahay O-')) ?>">
              </label>
              <label class="field full"><?= h(t('Why Needed / Reason *', 'Sababta Loogu Baahan Yahay *')) ?>
                <input name="reason" required placeholder="<?= h(t('Surgery, trauma ward stock...', 'Qalliin, keydka degdegga...')) ?>">
              </label>
              <label class="field full"><?= h(t('Message for Visitors *', 'Fariinta Dadka *')) ?>
                <textarea name="message" rows="2" required></textarea>
              </label>
              <div class="form-actions"><button class="btn"><?= h(t('Publish Alert', 'Soo Bandhig Fariinta')) ?></button></div>
            </form>
          </div>

          <div class="panel">
            <h3><?= h(t('Urgent Shortages & Available Stock', 'Baahida Degdegga ah & Keydka Yaalla')) ?></h3>
            <div class="table-wrap" style="margin-bottom:14px"><table style="min-width:100%">
              <tr><th><?= h(t('Hospital Needing', 'Isbitaal U Baahan')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Need', 'Baahi')) ?></th><th><?= h(t('Urgency', 'Heerka')) ?></th></tr>
              <?php foreach ($hospNeedsTop as $hn): ?>
                <tr><td><b><?= h($hn['hospital_name']) ?></b><br><span class="note"><?= h($hn['city']) ?></span></td><td><b><?= h($hn['blood_group']) ?></b></td><td><?= (int)$hn['units_needed'] ?>u</td><td><span class="pill <?= h($hn['urgency']) ?>"><?= h(urgency_text($hn['urgency'])) ?></span></td></tr>
              <?php endforeach; ?>
            </table></div>
            <div class="table-wrap"><table style="min-width:100%">
              <tr><th><?= h(t('Hospital With Stock', 'Isbitaal Dhiig Haya')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Available', 'Yaalla')) ?></th></tr>
              <?php foreach ($hospStockTop as $hs): ?>
                <tr><td><b><?= h($hs['hospital_name']) ?></b></td><td><b><?= h($hs['blood_group']) ?></b></td><td><span class="pill accepted"><?= (int)$hs['units'] ?>u</span></td></tr>
              <?php endforeach; ?>
            </table></div>
          </div>
        </div>

    <?php elseif ($section === 'alerts'):
        $aType = $_GET['type'] ?? '';
        $aQ = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;
        $where = ' WHERE 1=1';
        $args = [];
        if (in_array($aType, ['hospital_need', 'hospital_stock', 'patient_request', 'general'], true)) {
            $where .= ' AND sb.broadcast_type = ?';
            $args[] = $aType;
        }
        if ($aQ !== '') {
            $where .= ' AND (sb.title LIKE ? OR sb.message LIKE ? OR sb.location LIKE ?)';
            $like = '%' . $aQ . '%';
            array_push($args, $like, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM staff_broadcasts sb $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $bcStmt = $pdo->prepare(
            "SELECT sb.*, h.name AS hospital_name
             FROM staff_broadcasts sb
             LEFT JOIN hospitals h ON h.id = sb.hospital_id
             $where
             ORDER BY sb.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $bcStmt->execute($args);
        $broadcasts = $bcStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="alerts">
          <input name="q" value="<?= h($aQ) ?>" placeholder="<?= h(t('Search title, location, message...', 'Raadi cinwaan, goob, fariin...')) ?>">
          <select name="type">
            <option value=""><?= h(t('All types', 'Dhammaan noocyada')) ?></option>
            <option value="hospital_need" <?= $aType === 'hospital_need' ? 'selected' : '' ?>>Hospital Need</option>
            <option value="hospital_stock" <?= $aType === 'hospital_stock' ? 'selected' : '' ?>>Hospital Stock</option>
            <option value="patient_request" <?= $aType === 'patient_request' ? 'selected' : '' ?>>Patient Request</option>
            <option value="general" <?= $aType === 'general' ? 'selected' : '' ?>>General</option>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=alerts"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$broadcasts): ?>
            <div class="empty"><?= h(t('No announcements match your search.', 'Fariimo lagama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Title & Message', 'Cinwaan & Fariin')) ?></th><th><?= h(t('Type / Blood', 'Nooc / Dhiig')) ?></th><th><?= h(t('Location & Reason', 'Goob & Sabab')) ?></th><th><?= h(t('Visibility', 'Muuqaalka')) ?></th><th><?= h(t('Action', 'Tallaabo')) ?></th></tr>
              <?php foreach ($broadcasts as $bc): ?>
                <tr>
                  <td><b><?= h($bc['title']) ?></b><br><span class="note"><?= h($bc['message']) ?></span></td>
                  <td><span class="pill"><?= h($bc['broadcast_type']) ?></span> <?= h($bc['blood_group'] ?? '') ?></td>
                  <td><?= h($bc['location'] ?? '—') ?><br><span class="note"><?= h($bc['reason'] ?? '') ?></span></td>
                  <td><span class="pill <?= $bc['is_active'] ? 'accepted' : 'declined' ?>"><?= $bc['is_active'] ? h(t('Visible', 'Muuqda')) : h(t('Hidden', 'Qarsoon')) ?></span></td>
                  <td>
                    <form method="post" class="inline">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="broadcast_id" value="<?= (int)$bc['id'] ?>">
                      <button class="btn sm light" name="action" value="toggle_broadcast"><?= $bc['is_active'] ? h(t('Hide', 'Qari')) : h(t('Show', 'Muuji')) ?></button>
                      <button class="btn sm danger" name="action" value="delete_broadcast" onclick="return confirm('<?= h(t('Delete this announcement?', 'Ma tirtirtaa ogeysiiskan?')) ?>')"><?= h(t('Delete', 'Tirtir')) ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'alerts', 'q' => $aQ, 'type' => $aType]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'shortages'):
        $sHosp = (int)($_GET['hospital_id'] ?? 0);
        $sCity = trim($_GET['city'] ?? '');
        $sBg = $_GET['blood_group'] ?? '';
        $sUrg = $_GET['urgency'] ?? '';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $where = ' WHERE hbn.units_needed > 0';
        $args = [];
        if ($sHosp > 0) { $where .= ' AND hbn.hospital_id = ?'; $args[] = $sHosp; }
        if ($sCity !== '') { $where .= ' AND h.city LIKE ?'; $args[] = '%' . $sCity . '%'; }
        if (in_array($sBg, $groups, true)) { $where .= ' AND hbn.blood_group = ?'; $args[] = $sBg; }
        if (in_array($sUrg, ['routine', 'urgent', 'emergency'], true)) { $where .= ' AND hbn.urgency = ?'; $args[] = $sUrg; }

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM hospital_blood_needs hbn JOIN hospitals h ON h.id=hbn.hospital_id $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $nStmt = $pdo->prepare(
            "SELECT hbn.*, h.name AS hospital_name, h.city, h.phone
             FROM hospital_blood_needs hbn
             JOIN hospitals h ON h.id = hbn.hospital_id
             $where
             ORDER BY FIELD(hbn.urgency,'emergency','urgent','routine'), h.name
             LIMIT $perPage OFFSET $offset"
        );
        $nStmt->execute($args);
        $needsRows = $nStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="shortages">
          <select name="hospital_id">
            <option value=""><?= h(t('All hospitals', 'Dhammaan isbitaalada')) ?></option>
            <?php foreach ($hospitalsList as $hl): ?><option value="<?= (int)$hl['id'] ?>" <?= $sHosp === (int)$hl['id'] ? 'selected' : '' ?>><?= h($hl['name']) ?></option><?php endforeach; ?>
          </select>
          <input name="city" value="<?= h($sCity) ?>" placeholder="<?= h(t('City...', 'Magaalo...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $sBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <select name="urgency">
            <option value=""><?= h(t('All urgencies', 'Heer kasta')) ?></option>
            <?php foreach (['emergency', 'urgent', 'routine'] as $ug): ?><option value="<?= $ug ?>" <?= $sUrg === $ug ? 'selected' : '' ?>><?= h(urgency_text($ug)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=shortages"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$needsRows): ?>
            <div class="empty"><?= h(t('No hospital shortages match your search.', 'Baahi dhiig lagama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Units Needed', 'Baahida')) ?></th><th><?= h(t('Urgency', 'Heerka')) ?></th><th><?= h(t('Note', 'Faahfaahin')) ?></th></tr>
              <?php foreach ($needsRows as $nr): ?>
                <tr>
                  <td><b><?= h($nr['hospital_name']) ?></b><br><span class="note"><?= h($nr['city']) ?> · <?= h($nr['phone']) ?></span></td>
                  <td><b><?= h($nr['blood_group']) ?></b></td>
                  <td><span class="pill pending"><?= (int)$nr['units_needed'] ?>u</span></td>
                  <td><span class="pill <?= h($nr['urgency']) ?>"><?= h(urgency_text($nr['urgency'])) ?></span></td>
                  <td class="note"><?= h($nr['notes'] ?: '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'shortages', 'hospital_id' => $sHosp, 'city' => $sCity, 'blood_group' => $sBg, 'urgency' => $sUrg]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'stock'):
        $sHosp = (int)($_GET['hospital_id'] ?? 0);
        $sCity = trim($_GET['city'] ?? '');
        $sBg = $_GET['blood_group'] ?? '';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $where = ' WHERE hbs.units > 0';
        $args = [];
        if ($sHosp > 0) { $where .= ' AND hbs.hospital_id = ?'; $args[] = $sHosp; }
        if ($sCity !== '') { $where .= ' AND h.city LIKE ?'; $args[] = '%' . $sCity . '%'; }
        if (in_array($sBg, $groups, true)) { $where .= ' AND hbs.blood_group = ?'; $args[] = $sBg; }

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM hospital_blood_stock hbs JOIN hospitals h ON h.id=hbs.hospital_id $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stkStmt = $pdo->prepare(
            "SELECT hbs.*, h.name AS hospital_name, h.city, h.phone
             FROM hospital_blood_stock hbs
             JOIN hospitals h ON h.id = hbs.hospital_id
             $where
             ORDER BY h.name, hbs.blood_group
             LIMIT $perPage OFFSET $offset"
        );
        $stkStmt->execute($args);
        $stockRows = $stkStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="stock">
          <select name="hospital_id">
            <option value=""><?= h(t('All hospitals', 'Dhammaan isbitaalada')) ?></option>
            <?php foreach ($hospitalsList as $hl): ?><option value="<?= (int)$hl['id'] ?>" <?= $sHosp === (int)$hl['id'] ? 'selected' : '' ?>><?= h($hl['name']) ?></option><?php endforeach; ?>
          </select>
          <input name="city" value="<?= h($sCity) ?>" placeholder="<?= h(t('City...', 'Magaalo...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $sBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=stock"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$stockRows): ?>
            <div class="empty"><?= h(t('No available hospital blood stock matches your search.', 'Keyd dhiig lagama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Blood Group', 'Nooca Dhiigga')) ?></th><th><?= h(t('Units', 'Cutubyo')) ?></th><th><?= h(t('Updated', 'La cusbooneysiiyey')) ?></th></tr>
              <?php foreach ($stockRows as $sr): ?>
                <tr>
                  <td><b><?= h($sr['hospital_name']) ?></b><br><span class="note"><?= h($sr['city']) ?> · <?= h($sr['phone']) ?></span></td>
                  <td><b><?= h($sr['blood_group']) ?></b></td>
                  <td><span class="pill accepted"><?= (int)$sr['units'] ?>u</span></td>
                  <td class="note"><?= h($sr['updated_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'stock', 'hospital_id' => $sHosp, 'city' => $sCity, 'blood_group' => $sBg]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'requests'):
        $rHosp = trim($_GET['hospital'] ?? '');
        $rCity = trim($_GET['city'] ?? '');
        $rBg = $_GET['blood_group'] ?? '';
        $rUrg = $_GET['urgency'] ?? '';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $where = ' WHERE br.is_private = 0';
        $args = [];
        if ($rHosp !== '') { $where .= ' AND br.hospital LIKE ?'; $args[] = '%' . $rHosp . '%'; }
        if ($rCity !== '') { $where .= ' AND br.city LIKE ?'; $args[] = '%' . $rCity . '%'; }
        if (in_array($rBg, $groups, true)) { $where .= ' AND br.blood_group = ?'; $args[] = $rBg; }
        if (in_array($rUrg, ['routine', 'urgent', 'emergency'], true)) { $where .= ' AND br.urgency = ?'; $args[] = $rUrg; }

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM blood_requests br $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $sysStmt = $pdo->prepare(
            "SELECT br.*, u.full_name AS patient_name, u.phone AS patient_phone
             FROM blood_requests br
             JOIN users u ON u.id = br.patient_id
             $where
             ORDER BY FIELD(br.urgency,'emergency','urgent','routine'), br.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $sysStmt->execute($args);
        $sysRequests = $sysStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="requests">
          <input name="hospital" value="<?= h($rHosp) ?>" placeholder="<?= h(t('Hospital...', 'Isbitaal...')) ?>">
          <input name="city" value="<?= h($rCity) ?>" placeholder="<?= h(t('City...', 'Magaalo...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $rBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <select name="urgency">
            <option value=""><?= h(t('All urgencies', 'Heer kasta')) ?></option>
            <?php foreach (['emergency', 'urgent', 'routine'] as $ug): ?><option value="<?= $ug ?>" <?= $rUrg === $ug ? 'selected' : '' ?>><?= h(urgency_text($ug)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=requests"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$sysRequests): ?>
            <div class="empty"><?= h(t('No patient blood requests match your search.', 'Codsiyo dhiig lagama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Requester', 'Dalbadaha')) ?></th><th><?= h(t('Blood / Units', 'Dhiig / Cutub')) ?></th><th><?= h(t('Hospital & Location', 'Isbitaal & Goob')) ?></th><th><?= h(t('Urgency / Status', 'Heerka / Xaalad')) ?></th><th><?= h(t('Public Board', 'Muuqaalka')) ?></th></tr>
              <?php foreach ($sysRequests as $sr): ?>
                <tr>
                  <td><b><?= h($sr['patient_name']) ?></b><br><span class="note"><?= h($sr['patient_phone']) ?></span></td>
                  <td><b><?= h($sr['blood_group']) ?></b> · <?= (int)$sr['units'] ?>u</td>
                  <td><b><?= h($sr['hospital']) ?></b><br><span class="note"><?= h($sr['location'] ?: $sr['city']) ?> · <?= h($sr['reason'] ?: '—') ?></span></td>
                  <td><span class="pill <?= h($sr['urgency']) ?>"><?= h(urgency_text($sr['urgency'])) ?></span> <span class="pill <?= h($sr['status']) ?>"><?= h(status_text($sr['status'])) ?></span></td>
                  <td>
                    <form method="post" class="inline">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="action" value="toggle_req_publish">
                      <input type="hidden" name="request_id" value="<?= (int)$sr['id'] ?>">
                      <button class="btn sm <?= $sr['published_by_staff'] ? 'accepted' : 'light' ?>"><?= $sr['published_by_staff'] ? h(t('Visible on Board', 'Wuu Muuqdaa')) : h(t('Hidden (Show)', 'Qarsoon (Muuji)')) ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'requests', 'hospital' => $rHosp, 'city' => $rCity, 'blood_group' => $rBg, 'urgency' => $rUrg]) ?>
          <?php endif; ?>
        </div>
    <?php endif; ?>
  </div>
</div>

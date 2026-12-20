<?php
if (!defined('SNBDS_DASH_LOADED') || $u['role'] !== 'donor') {
    http_response_code(403);
    exit('Access denied');
}

$section = $_GET['section'] ?? 'overview';
$validSections = ['overview', 'offers', 'deposits', 'requests', 'history', 'questions'];
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

$matchCountStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM blood_requests b
     LEFT JOIN request_responses rr ON rr.request_id = b.id AND rr.donor_id = ?
     WHERE b.status='pending' AND b.is_private=0 AND b.blood_group=? AND LOWER(b.city)=LOWER(?) AND b.needed_date >= CURDATE() AND rr.id IS NULL"
);
$matchCountStmt->execute([(int)$u['id'], (string)($u['blood_group'] ?? ''), (string)$u['city']]);
$matchCnt = (int)$matchCountStmt->fetchColumn();

$donCountsStmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM donor_offers WHERE donor_user_id=? AND is_active=1) AS active_offers,
        (SELECT COUNT(*) FROM hospital_donations WHERE donor_user_id=?) AS dep_cnt,
        (SELECT COUNT(*) FROM request_responses WHERE donor_id=? AND response='accepted') AS accepted_cnt"
);
$donCountsStmt->execute([(int)$u['id'], (int)$u['id'], (int)$u['id']]);
$dc = $donCountsStmt->fetch();

$navItems = [
    'overview'  => [t('Overview & Profile', 'Guudmar & Xogtayda'), ''],
    'offers'    => [t('Public Blood Offers', 'Deeqaha Website-ka'), (int)$dc['active_offers']],
    'deposits'  => [t('Hospital Donations', 'Dhiig-dhigista Isbitaalada'), (int)$dc['dep_cnt']],
    'requests'  => [t('Matching Requests', 'Codsiyada Kula Midka ah'), $matchCnt],
    'history'   => [t('Response History', 'Taariikhda Jawaabaha'), ''],
    'questions' => [t('My Questions', 'Su\'aalahayga'), ''],
];
?>
<button type="button" class="btn sm light dash-sidebar-toggle" onclick="document.getElementById('dashSidebar').classList.toggle('open')">
  ☰ <?= h(t('Donor Menu', 'Liiska Dhiig-bixiyaha')) ?>
</button>
<div class="dash-shell">
  <aside class="dash-sidebar" id="dashSidebar">
    <div class="dash-role-badge">
      <div>
        <small><?= h(t('BLOOD DONOR', 'DHIIG-BIXIYE')) ?> · <?= h($u['blood_group'] ?: '—') ?></small>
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
      <a href="profile.php"><?= h(t('Edit Profile & Password', 'Wax ka beddel Xogta')) ?> →</a>
      <a href="hospital_blood.php"><?= h(t('Browse Hospitals', 'Eeg Isbitaalada')) ?> →</a>
    </nav>
  </aside>

  <div class="dash-main">
    <div class="headrow">
      <div>
        <div class="eyebrow"><?= h(t('DONOR WORKSPACE', 'QAYBTA DHIIG-BIXIYAHA')) ?></div>
        <h1 class="title" style="margin:2px 0"><?= h($navItems[$section][0]) ?></h1>
      </div>
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="action" value="toggle_availability">
        <button class="btn sm <?= (int)$u['available'] === 1 ? 'accepted' : 'light' ?>">
          <?= (int)$u['available'] === 1 ? h(t('Status: Available (Click to Pause)', 'Xaalad: Diyaar ah (Riix si aad u hakiso)')) : h(t('Status: Unavailable (Click to Activate)', 'Xaalad: Ma diyaar aha (Riix si aad u furto)')) ?>
        </button>
      </form>
    </div>

    <?php if ($section === 'overview'): ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= h($u['blood_group'] ?: '—') ?></strong><span><?= h(t('Your blood group', 'Nooca dhiiggaaga')) ?></span></div>
          <div class="stat"><strong><?= (int)$dc['active_offers'] ?></strong><span><?= h(t('Active public offers', 'Deeqaha website-ka')) ?></span></div>
          <div class="stat"><strong><?= (int)$dc['dep_cnt'] ?></strong><span><?= h(t('Hospital donation offers', 'Ballamaha isbitaalada')) ?></span></div>
          <div class="stat"><strong><?= $matchCnt ?></strong><span><?= h(t('Matching urgent requests', 'Codsiyada kula midka ah')) ?></span></div>
        </div>

        <div class="panel" style="margin-top:20px">
          <div class="headrow">
            <h3 style="margin:0"><?= h(t('Your Donor Profile Information', 'Xogtaada Dhiig-bixiyaha')) ?></h3>
            <a class="btn sm navy" href="profile.php"><?= h(t('Edit Profile', 'Wax ka beddel')) ?></a>
          </div>
          <div class="kv-grid">
            <div class="kv"><small><?= h(t('Full Name', 'Magac')) ?></small><b><?= h($u['full_name']) ?></b></div>
            <div class="kv"><small><?= h(t('Phone', 'Telefoon')) ?></small><b><?= h($u['phone']) ?></b></div>
            <div class="kv"><small><?= h(t('City & Address', 'Magaalo & Cinwaan')) ?></small><b><?= h($u['city']) ?><?= !empty($u['address']) ? ' · ' . h($u['address']) : '' ?></b></div>
            <div class="kv"><small><?= h(t('Availability', 'Diyaar ahaansho')) ?></small><b><?= (int)$u['available'] === 1 ? h(t('Available', 'Diyaar ah')) : h(t('Unavailable', 'Ma diyaar aha')) ?></b></div>
          </div>
        </div>

        <div class="panel" style="margin-top:20px">
          <h3><?= h(t('Notifications & Matching Alerts', 'Ogeysiisyada & Codsiyada Ku Khuseeya')) ?></h3>
          <?php if (!(int)$u['available']): ?>
            <div class="empty"><?= h(t('Your availability is currently paused. Activate it above to receive matching blood requests.', 'Diyaar ahaanshahaagu hadda wuu xiran yahay. Ka fur kor si aad u hesho codsiyo.')) ?></div>
          <?php elseif ($matchCnt === 0): ?>
            <div class="empty"><?= h(t('No urgent matching requests in your city right now. You can publish a public offer or schedule a hospital donation anytime.', 'Hadda ma jiraan codsiyo kula mid ah magaaladaada.')) ?></div>
          <?php else: ?>
            <div class="alert success"><?= h(t("There are $matchCnt pending blood request(s) needing {$u['blood_group']} in {$u['city']}!", "Waxaa jira $matchCnt codsi oo u baahan {$u['blood_group']} gudaha {$u['city']}!")) ?> <a href="dashboard.php?section=requests" class="btn sm" style="margin-left:8px"><?= h(t('Respond Now', 'Hadda Jawaab')) ?></a></div>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'offers'):
        $myOffersStmt = $pdo->prepare('SELECT * FROM donor_offers WHERE donor_user_id=? ORDER BY created_at DESC');
        $myOffersStmt->execute([(int)$u['id']]);
        $myOffers = $myOffersStmt->fetchAll();
        ?>
        <div class="panel" style="margin-bottom:20px">
          <h3><?= h(t('Publish Public Donation Offer on Website', 'Ku Soo Bandhig Deeq Dhiig Website-ka')) ?></h3>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="donor_publish_offer">
            <input type="hidden" name="offer_scope" value="public">
            <label class="field"><?= h(t('Full Name *', 'Magaca Buuxa *')) ?><input name="donor_name" value="<?= h($u['full_name']) ?>" required></label>
            <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?><input name="donor_phone" value="<?= h($u['phone']) ?>" required></label>
            <label class="field">Email<input type="email" name="donor_email" value="<?= h($u['email']) ?>"></label>
            <label class="field"><?= h(t('Blood Group *', 'Nooca Dhiigga *')) ?>
              <select name="blood_group" required><?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $u['blood_group'] === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?></select>
            </label>
            <label class="field"><?= h(t('City *', 'Magaalo *')) ?><input name="city" value="<?= h($u['city']) ?>" required></label>
            <label class="field"><?= h(t('District / Area', 'Degmada / Aagga')) ?><input name="district" value="<?= h($u['address'] ?? '') ?>" placeholder="Hodan, Wadajir..."></label>
            <label class="field full"><?= h(t('Availability Notes', 'Faahfaahin & Waqtiga aad Diyaar tahay')) ?>
              <input name="notes" placeholder="<?= h(t('Ready to donate anytime, call directly.', 'Diyaar baan ahay waqti kasta.')) ?>">
            </label>
            <div class="form-actions full"><button class="btn"><?= h(t('Publish Public Offer', 'Soo Bandhig Website-ka')) ?></button></div>
          </form>
        </div>

        <div class="panel">
          <h3><?= h(t('My Public Donation Offers', 'Deeqahayga Website-ka Ku Jira')) ?></h3>
          <?php if (!$myOffers): ?>
            <div class="empty"><?= h(t('You have not published any public offers yet.', 'Weli wax deeq ah kuma soo bandhigin website-ka.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Location', 'Goobta')) ?></th><th><?= h(t('Contact', 'Xiriir')) ?></th><th><?= h(t('Status', 'Muuqaalka')) ?></th><th><?= h(t('Actions', 'Tallaabo')) ?></th></tr>
              <?php foreach ($myOffers as $mo): ?>
                <tr>
                  <td><b><?= h($mo['blood_group']) ?></b></td>
                  <td><?= h(($mo['district'] ? $mo['district'] . ', ' : '') . $mo['city']) ?></td>
                  <td><?= h($mo['donor_phone']) ?></td>
                  <td><span class="pill <?= $mo['is_active'] ? 'accepted' : 'declined' ?>"><?= $mo['is_active'] ? h(t('Visible', 'Muuqda')) : h(t('Hidden', 'Qarsoon')) ?></span></td>
                  <td class="inline">
                    <form method="post" class="inline">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="offer_id" value="<?= (int)$mo['id'] ?>">
                      <button class="btn sm light" name="action" value="toggle_donor_offer"><?= $mo['is_active'] ? h(t('Hide', 'Qari')) : h(t('Show', 'Muuji')) ?></button>
                      <button class="btn sm danger" name="action" value="delete_donor_offer" onclick="return confirm('<?= h(t('Delete this public offer?', 'Ma tirtirtaa deeqdan?')) ?>')">✕</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'deposits'):
        $allHospitalsList = $pdo->query('SELECT id, name, city, district FROM hospitals ORDER BY name')->fetchAll();
        $hdStmt = $pdo->prepare('SELECT hd.*, h.name AS hospital_name, h.city AS hospital_city, h.phone AS hospital_phone FROM hospital_donations hd JOIN hospitals h ON h.id=hd.hospital_id WHERE hd.donor_user_id=? ORDER BY hd.created_at DESC');
        $hdStmt->execute([(int)$u['id']]);
        $hospDeposits = $hdStmt->fetchAll();
        ?>
        <div class="panel" style="margin-bottom:20px">
          <h3><?= h(t('Schedule Direct Hospital Blood Donation', 'U Dir Dhiig-dhigis Isbitaalka aad Rabto')) ?></h3>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="donor_publish_offer">
            <input type="hidden" name="offer_scope" value="hospital">
            <label class="field full"><?= h(t('Choose Hospital *', 'Dooro Isbitaalka *')) ?>
              <select name="hospital_id" required>
                <option value=""><?= h(t('-- Select Hospital --', '-- Dooro Isbitaal --')) ?></option>
                <?php foreach ($allHospitalsList as $hl): ?>
                  <option value="<?= (int)$hl['id'] ?>"><?= h($hl['name']) ?> (<?= h(($hl['district'] ? $hl['district'] . ', ' : '') . $hl['city']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="field"><?= h(t('Blood Group *', 'Nooca Dhiigga *')) ?>
              <select name="blood_group" required><?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $u['blood_group'] === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?></select>
            </label>
            <label class="field"><?= h(t('Units *', 'Cutubyada *')) ?><input type="number" name="units" min="1" max="5" value="1" required></label>
            <label class="field"><?= h(t('Preferred Date *', 'Taariikhda *')) ?><input type="date" name="preferred_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></label>
            <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?><input name="donor_phone" value="<?= h($u['phone']) ?>" required></label>
            <label class="field full"><?= h(t('Notes', 'Faahfaahin')) ?><input name="notes" placeholder="Morning / Afternoon slot..."></label>
            <input type="hidden" name="donor_name" value="<?= h($u['full_name']) ?>">
            <input type="hidden" name="donor_email" value="<?= h($u['email']) ?>">
            <input type="hidden" name="city" value="<?= h($u['city']) ?>">
            <div class="form-actions full"><button class="btn"><?= h(t('Schedule Hospital Donation', 'Dir Ballanta Isbitaalka')) ?></button></div>
          </form>
        </div>

        <div class="panel">
          <h3><?= h(t('My Hospital Donation Offers', 'Ballamahayga Isbitaalada')) ?></h3>
          <?php if (!$hospDeposits): ?>
            <div class="empty"><?= h(t('No hospital blood deposits scheduled yet.', 'Weli isbitaal ballan kama aadan qabsan.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Blood / Units', 'Dhiig / Cutub')) ?></th><th><?= h(t('Date', 'Taariikh')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th><th><?= h(t('Action', 'Tallaabo')) ?></th></tr>
              <?php foreach ($hospDeposits as $hd): ?>
                <tr>
                  <td><b><?= h($hd['hospital_name']) ?></b><br><span class="note"><?= h($hd['hospital_city']) ?> · <?= h($hd['hospital_phone'] ?? '') ?></span></td>
                  <td><b><?= h($hd['blood_group']) ?></b> · <?= (int)$hd['units'] ?>u</td>
                  <td><?= h($hd['preferred_date']) ?></td>
                  <td><span class="pill <?= h($hd['status']) ?>"><?= h(status_text($hd['status'])) ?></span></td>
                  <td>
                    <?php if (in_array($hd['status'], ['pending', 'confirmed'], true)): ?>
                      <form method="post" onsubmit="return confirm('<?= h(t('Cancel this donation appointment?', 'Ma joojisaa ballantan?')) ?>')">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="action" value="cancel_my_deposit">
                        <input type="hidden" name="donation_id" value="<?= (int)$hd['id'] ?>">
                        <button class="btn sm light"><?= h(t('Cancel', 'Jooji')) ?></button>
                      </form>
                    <?php else: ?>
                      —
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'requests'):
        $rs = [];
        if (!empty($u['blood_group']) && (int)$u['available'] === 1) {
            $s = $pdo->prepare(
                "SELECT b.*, p.full_name AS patient
                 FROM blood_requests b
                 JOIN users p ON p.id = b.patient_id
                 LEFT JOIN request_responses rr ON rr.request_id = b.id AND rr.donor_id = ?
                 WHERE b.status = 'pending'
                   AND b.is_private = 0
                   AND b.blood_group = ?
                   AND LOWER(b.city) = LOWER(?)
                   AND b.needed_date >= CURDATE()
                   AND rr.id IS NULL
                 ORDER BY FIELD(b.urgency,'emergency','urgent','routine'), b.created_at DESC"
            );
            $s->execute([(int)$u['id'], $u['blood_group'], $u['city']]);
            $rs = $s->fetchAll();
        }
        ?>
        <div class="panel">
          <?php if (!(int)$u['available']): ?>
            <div class="empty"><?= h(t('Your status is currently set to Unavailable. Enable availability above to respond.', 'Xaaladdaadu waa "Ma diyaar aha". Fur si aad u jawaabto.')) ?></div>
          <?php elseif (!$rs): ?>
            <div class="empty"><?= h(t('No matching pending blood requests at this time.', 'Ma jiraan codsiyo kula mid ah hadda.')) ?></div>
          <?php else: ?>
            <div class="cards">
              <?php foreach ($rs as $r): ?>
                <article class="card">
                  <span class="pill <?= h($r['urgency']) ?>"><?= h($r['blood_group']) ?> · <?= h(urgency_text($r['urgency'])) ?></span>
                  <h3><?= h($r['hospital']) ?></h3>
                  <p class="note"><?= h($r['city']) ?> · <?= h(t('Needed', 'La rabo')) ?> <?= h($r['needed_date']) ?> · <?= (int)$r['units'] ?>u</p>
                  <?php if ($r['reason'] || $r['notes']): ?><p class="note"><?= h($r['reason'] ?: $r['notes']) ?></p><?php endif; ?>
                  <form class="inline" method="post" action="respond.php" style="margin-top:10px">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                    <button class="btn sm" name="response" value="accepted"><?= h(t('Accept', 'Aqbal')) ?></button>
                    <button class="btn sm light" name="response" value="declined" onclick="return confirm('<?= h(t('Decline this blood request?', 'Ma diiddaa codsigan?')) ?>')"><?= h(t('Decline', 'Diid')) ?></button>
                  </form>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'history'):
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM request_responses WHERE donor_id=?');
        $cntStmt->execute([(int)$u['id']]);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $histStmt = $pdo->prepare(
            "SELECT rr.response, rr.responded_at, b.blood_group, b.units, b.hospital, b.city, b.needed_date, b.status,
                    p.full_name AS patient_name, p.phone AS patient_phone
             FROM request_responses rr
             JOIN blood_requests b ON b.id = rr.request_id
             JOIN users p ON p.id = b.patient_id
             WHERE rr.donor_id = ?
             ORDER BY rr.responded_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $histStmt->execute([(int)$u['id']]);
        $history = $histStmt->fetchAll();
        ?>
        <div class="panel">
          <?php if (!$history): ?>
            <div class="empty"><?= h(t('You have not responded to any requests yet.', 'Weli kama aadan jawaabin wax codsi ah.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital & City', 'Isbitaal & Magaalo')) ?></th><th><?= h(t('Blood / Units', 'Dhiig / Cutub')) ?></th><th><?= h(t('Date', 'Taariikh')) ?></th><th><?= h(t('Your Response', 'Jawaabtaada')) ?></th><th><?= h(t('Request Status', 'Xaalad')) ?></th><th><?= h(t('Patient Contact', 'Xiriirka Bukaanka')) ?></th></tr>
              <?php foreach ($history as $hRow): ?>
                <tr>
                  <td><?= h($hRow['hospital']) ?> (<?= h($hRow['city']) ?>)</td>
                  <td><b><?= h($hRow['blood_group']) ?></b> · <?= (int)$hRow['units'] ?>u</td>
                  <td><?= h($hRow['needed_date']) ?></td>
                  <td><span class="pill <?= h($hRow['response']) ?>"><?= h(status_text($hRow['response'])) ?></span></td>
                  <td><span class="pill <?= h($hRow['status']) ?>"><?= h(status_text($hRow['status'])) ?></span></td>
                  <td><?= $hRow['response'] === 'accepted' ? '<b>' . h($hRow['patient_name']) . '</b><br><a href="tel:' . h($hRow['patient_phone']) . '">' . h($hRow['patient_phone']) . '</a>' : '—' ?></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'history']) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'questions'):
        $myQStmt = $pdo->prepare('SELECT * FROM user_questions WHERE user_id=? ORDER BY created_at DESC');
        $myQStmt->execute([(int)$u['id']]);
        $myQs = $myQStmt->fetchAll();
        ?>
        <div class="panel">
          <div class="headrow">
            <h3 style="margin:0"><?= h(t('My Questions & Answers', 'Su\'aalahayga & Jawaabaha')) ?></h3>
            <a class="btn sm" href="questions.php"><?= h(t('Ask New Question', 'Weydii Su\'aal Cusub')) ?></a>
          </div>
          <?php if (!$myQs): ?>
            <div class="empty"><?= h(t('No questions submitted yet.', 'Weli su\'aal ma dirin.')) ?></div>
          <?php else: ?>
            <div class="qa-list">
              <?php foreach ($myQs as $q): ?>
                <div class="qa-card">
                  <div class="qa-head"><strong><?= h($q['subject']) ?></strong><span class="pill <?= h($q['status']) ?>"><?= h(status_text($q['status'])) ?></span></div>
                  <div class="qa-question"><?= h($q['question']) ?></div>
                  <?php if ($q['admin_reply']): ?><div class="qa-reply"><small><?= h(t('Admin Reply', 'Jawaabta Maamulka')) ?></small><?= h($q['admin_reply']) ?></div><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
    <?php endif; ?>
  </div>
</div>

<?php
if (!defined('SNBDS_DASH_LOADED') || $u['role'] !== 'patient') {
    http_response_code(403);
    exit('Access denied');
}

$section = $_GET['section'] ?? 'overview';
$validSections = ['overview', 'orders', 'requests', 'questions'];
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

$pStatsStmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM hospital_patient_requests WHERE patient_user_id=?) AS orders_total,
        (SELECT COUNT(*) FROM hospital_patient_requests WHERE patient_user_id=? AND status IN ('pending','approved','partial')) AS orders_open,
        (SELECT COUNT(*) FROM blood_requests WHERE patient_id=?) AS reqs_total,
        (SELECT COUNT(*) FROM user_questions WHERE user_id=? AND status='answered') AS q_answered"
);
$pStatsStmt->execute([(int)$u['id'], (int)$u['id'], (int)$u['id'], (int)$u['id']]);
$ps = $pStatsStmt->fetch();

$navItems = [
    'overview'  => [t('Overview', 'Guudmar'), ''],
    'orders'    => [t('My Hospital Orders', 'Dalabyadayda Isbitaalada'), (int)$ps['orders_open']],
    'requests'  => [t('My Donor Requests', 'Codsiyadayda Dhiig-bixiyeyaasha'), ''],
    'questions' => [t('Questions & Answers', 'Su\'aalaha & Jawaabaha'), ''],
];
?>
<button type="button" class="btn sm light dash-sidebar-toggle" onclick="document.getElementById('dashSidebar').classList.toggle('open')">
  ☰ <?= h(t('Patient Menu', 'Liiska Bukaanka')) ?>
</button>
<div class="dash-shell">
  <aside class="dash-sidebar" id="dashSidebar">
    <div class="dash-role-badge">
      <div>
        <small><?= h(t('PATIENT PORTAL', 'QAYBTA BUKAANKA')) ?></small>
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
      <a href="create_request.php">+ <?= h(t('New Blood Request', 'Codsi Dhiig Cusub')) ?></a>
      <a href="hospital_blood.php"><?= h(t('Order from Hospital', 'Ka Dalbo Isbitaal')) ?></a>
      <a href="profile.php"><?= h(t('Edit Profile', 'Xogtayda')) ?> →</a>
    </nav>
  </aside>

  <div class="dash-main">
    <div class="headrow">
      <div>
        <div class="eyebrow"><?= h(t('PATIENT WORKSPACE', 'QAYBTA BUKAANKA')) ?></div>
        <h1 class="title" style="margin:2px 0"><?= h($navItems[$section][0]) ?></h1>
      </div>
      <div class="inline">
        <a class="btn sm" href="create_request.php">+ <?= h(t('New Blood Request', 'Codsi Cusub')) ?></a>
        <a class="btn sm navy" href="hospital_blood.php"><?= h(t('Order from Hospital', 'Ka Dalbo Isbitaal')) ?></a>
      </div>
    </div>

    <?php if ($section === 'overview'): ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= (int)$ps['orders_total'] ?></strong><span><?= h(t('Total hospital blood orders', 'Wadarta dalabyada isbitaalada')) ?></span></div>
          <div class="stat"><strong><?= (int)$ps['orders_open'] ?></strong><span><?= h(t('Active hospital orders', 'Dalabyada furan')) ?></span></div>
          <div class="stat"><strong><?= (int)$ps['reqs_total'] ?></strong><span><?= h(t('Donor requests posted', 'Codsiyada dhiig-bixiyeyaasha')) ?></span></div>
          <div class="stat"><strong><?= (int)$ps['q_answered'] ?></strong><span><?= h(t('Answered questions', 'Su\'aalaha la jawaabay')) ?></span></div>
        </div>

        <div class="panel" style="margin-top:20px">
          <h3><?= h(t('Quick Actions', 'Tallaabooyin Degdeg ah')) ?></h3>
          <p class="note"><?= h(t('Need blood at a hospital? You can submit a private request directly to one hospital or publish a request with hospital photo so volunteer donors can call you.', 'Dhiig ma u baahan tahay? Si gaar ah uga dalbo isbitaal ama ku soo bandhig website-ka si dhiig-bixiyeyaasha kuula soo xiriiraan.')) ?></p>
          <div class="inline" style="margin-top:10px">
            <a class="btn sm" href="create_request.php"><?= h(t('Create Public / Private Blood Request', 'Samee Codsi Dhiig')) ?></a>
            <a class="btn sm navy" href="hospital_blood.php"><?= h(t('Browse Hospital Blood Banks', 'Eeg Bangiyada Dhiigga')) ?></a>
            <a class="btn sm light" href="find_donors.php"><?= h(t('Find Available Donors', 'Raadi Dhiig-bixiye')) ?></a>
          </div>
        </div>

    <?php elseif ($section === 'orders'):
        $hprStmt = $pdo->prepare(
            'SELECT hpr.*, h.name AS hospital_name, h.phone AS hospital_phone, h.address AS hospital_address, h.working_hours
             FROM hospital_patient_requests hpr
             JOIN hospitals h ON h.id = hpr.hospital_id
             WHERE hpr.patient_user_id = ?
             ORDER BY hpr.created_at DESC'
        );
        $hprStmt->execute([(int)$u['id']]);
        $hospOrders = $hprStmt->fetchAll();
        ?>
        <div class="panel">
          <?php if (!$hospOrders): ?>
            <div class="empty"><?= h(t('You have not placed any direct hospital blood orders yet.', 'Weli si toos ah ugama dalban dhiig isbitaal.')) ?> <a href="hospital_blood.php"><?= h(t('Browse Hospitals', 'Eeg Isbitaalada')) ?></a></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital & Contact', 'Isbitaalka & Xiriirka')) ?></th><th><?= h(t('Blood / Requested', 'Dhiig / La Dalbaday')) ?></th><th><?= h(t('Supplied Progress', 'Inta La Siiyey')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th><th><?= h(t('Manage', 'Maamul')) ?></th></tr>
              <?php foreach ($hospOrders as $ho): ?>
                <tr>
                  <td>
                    <b><?= h($ho['hospital_name']) ?></b>
                    <?= (int)$ho['is_private'] === 1 ? '<span class="pill" style="margin-left:4px">' . h(t('Private', 'Gaar ah')) . '</span>' : '' ?><br>
                    <?php if (!empty($ho['hospital_phone'])): ?><a href="tel:<?= h($ho['hospital_phone']) ?>"><?= h($ho['hospital_phone']) ?></a><br><?php endif; ?>
                    <span class="note"><?= h($ho['working_hours'] ?: '') ?></span>
                  </td>
                  <td><b><?= h($ho['blood_group']) ?></b> · <?= (int)$ho['units'] ?>u<br><span class="note"><?= h($ho['needed_date']) ?></span></td>
                  <td><?= (int)$ho['units_given'] > 0 ? '<span class="pill accepted">' . (int)$ho['units_given'] . ' / ' . (int)$ho['units'] . ' ' . h(t('supplied', 'la siiyey')) . '</span>' : '—' ?></td>
                  <td><span class="pill <?= h($ho['status']) ?>"><?= h(status_text($ho['status'])) ?></span><?= !empty($ho['confirmed_at']) ? '<br><span class="note">' . h($ho['confirmed_at']) . '</span>' : '' ?></td>
                  <td>
                    <?php if (in_array($ho['status'], ['pending', 'approved'], true) && (int)$ho['units_given'] === 0): ?>
                      <form method="post" action="request_action.php" onsubmit="return confirm('<?= h(t('Cancel this hospital blood order?', 'Ma joojisaa dalabkan isbitaalka?')) ?>')">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="action" value="cancel_hospital_order">
                        <input type="hidden" name="order_id" value="<?= (int)$ho['id'] ?>">
                        <button class="btn sm light"><?= h(t('Cancel Order', 'Jooji')) ?></button>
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
        $s = $pdo->prepare('SELECT * FROM blood_requests WHERE patient_id=? ORDER BY created_at DESC');
        $s->execute([(int)$u['id']]);
        $rs = $s->fetchAll();
        ?>
        <div class="panel">
          <?php if (!$rs): ?>
            <div class="empty"><?= h(t('You have not submitted a donor blood request yet.', 'Weli ma aadan dirin wax codsi ah.')) ?> <a href="create_request.php"><?= h(t('Create one', 'Samee mid')) ?></a>.</div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Blood / Units', 'Dhiig / Cutubyo')) ?></th><th><?= h(t('Hospital & City', 'Isbitaal & Magaalo')) ?></th><th><?= h(t('Date needed', 'Taariikhda')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th><th><?= h(t('Accepted Donor Contact', 'Xiriirka Dhiig-bixiyaha')) ?></th><th><?= h(t('Manage', 'Maamul')) ?></th></tr>
              <?php foreach ($rs as $r): ?>
                <tr>
                  <td><b><?= h($r['blood_group']) ?></b> · <?= (int)$r['units'] ?>u</td>
                  <td><?= h($r['hospital']) ?><br><span class="note"><?= h($r['city']) ?></span></td>
                  <td><?= h($r['needed_date']) ?></td>
                  <td><span class="pill <?= h($r['status']) ?>"><?= h(status_text($r['status'])) ?></span></td>
                  <td>
                    <?php
                    $a = $pdo->prepare("SELECT u.full_name, u.phone FROM request_responses rr JOIN users u ON u.id = rr.donor_id WHERE rr.request_id = ? AND rr.response = 'accepted'");
                    $a->execute([(int)$r['id']]);
                    $ds = $a->fetchAll();
                    if ($ds):
                        foreach ($ds as $d): ?>
                          <b><?= h($d['full_name']) ?></b><br><a href="tel:<?= h($d['phone']) ?>"><?= h($d['phone']) ?></a><br>
                        <?php endforeach;
                    else:
                        echo h(t('Waiting for donor', 'Sugaya dhiig-bixiye'));
                    endif;
                    ?>
                  </td>
                  <td>
                    <?php if (in_array($r['status'], ['pending', 'accepted'], true)): ?>
                      <form method="post" action="request_action.php" class="inline">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                        <?php if ($r['status'] === 'accepted'): ?>
                          <button class="btn sm" name="status" value="completed"><?= h(t('Mark Completed', 'Dhammaystir')) ?></button>
                        <?php endif; ?>
                        <button class="btn sm light" name="status" value="cancelled" onclick="return confirm('<?= h(t('Cancel this blood request?', 'Ma joojisaa codsigan?')) ?>')"><?= h(t('Cancel', 'Jooji')) ?></button>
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

    <?php elseif ($section === 'questions'):
        $myQStmt = $pdo->prepare('SELECT * FROM user_questions WHERE user_id=? ORDER BY created_at DESC');
        $myQStmt->execute([(int)$u['id']]);
        $myQs = $myQStmt->fetchAll();
        ?>
        <div class="panel">
          <div class="headrow">
            <h3 style="margin:0"><?= h(t('My Questions & Answers', 'Su\'aalahayga & Jawaabaha')) ?></h3>
            <a class="btn sm" href="questions.php"><?= h(t('Ask Question', 'Weydii Su\'aal')) ?></a>
          </div>
          <?php if (!$myQs): ?>
            <div class="empty"><?= h(t('Have a question? Visit the Questions & Answers page anytime.', 'Ma qabtaa su\'aal? Booqo bogga Su\'aalaha wakhti kasta.')) ?></div>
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

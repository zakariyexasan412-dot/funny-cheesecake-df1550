<?php
if (!defined('SNBDS_DASH_LOADED') || !is_admin_or_owner()) {
    http_response_code(403);
    exit('Access denied');
}

$section = $_GET['section'] ?? 'overview';
$validSections = ['overview', 'users', 'hospitals', 'requests', 'questions'];
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users WHERE role='donor') AS donors,
        (SELECT COUNT(*) FROM users WHERE role='patient') AS patients,
        (SELECT COUNT(*) FROM hospitals) AS hospitals,
        (SELECT COUNT(*) FROM blood_requests WHERE status='pending') AS open_reqs,
        (SELECT COUNT(*) FROM hospital_patient_requests WHERE status IN ('pending','approved','partial')) AS active_orders,
        (SELECT COUNT(*) FROM user_questions WHERE status='pending') AS open_q"
)->fetch();

$navItems = [
    'overview'  => [t('Overview', 'Guudmar'), ''],
    'users'     => [t('Users, Donors & Patients', 'Dadka, Dhiig-bixiye & Bukaan'), ''],
    'hospitals' => [t('Hospitals Management', 'Maamulka Isbitaalada'), ''],
    'requests'  => [t('Blood Requests', 'Codsiyada Dhiigga'), (int)$stats['open_reqs']],
    'questions' => [t('Questions & Answers', 'Su\'aalaha & Jawaabaha'), (int)$stats['open_q']],
];
?>
<button type="button" class="btn sm light dash-sidebar-toggle" onclick="document.getElementById('dashSidebar').classList.toggle('open')">
  ☰ <?= h(t('Admin Menu', 'Liiska Admin-ka')) ?>
</button>
<div class="dash-shell">
  <aside class="dash-sidebar" id="dashSidebar">
    <div class="dash-role-badge">
      <div>
        <small><?= h(t('ADMIN WORKSPACE', 'MAAMULKA NIDAAMKA')) ?></small>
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
      <a href="admin_users.php?tab=register">+ <?= h(t('Register Person / Staff', 'Diiwaangeli Qof / Shaqaale')) ?></a>
      <a href="admin_users.php"><?= h(t('Full People Directory', 'Liiska Dadka Oo Dhan')) ?> →</a>
      <a href="hospital_blood.php"><?= h(t('Public Hospital View', 'Bogga Isbitaalada')) ?> →</a>
      <a href="questions.php"><?= h(t('Open Q&A Center', 'Fur Xarunta Su\'aalaha')) ?> →</a>
    </nav>
  </aside>

  <div class="dash-main">
    <div class="headrow">
      <div>
        <div class="eyebrow"><?= h(t('ADMINISTRATION', 'MAAMULKA')) ?></div>
        <h1 class="title" style="margin:2px 0"><?= h($navItems[$section][0]) ?></h1>
      </div>
      <div class="inline">
        <a class="btn sm" href="admin_users.php?tab=register">+ <?= h(t('Register Person', 'Diiwaangeli Qof')) ?></a>
        <a class="btn sm navy" href="hospital_blood.php"><?= h(t('Hospital Directory', 'Bangiyada Dhiigga')) ?></a>
      </div>
    </div>

    <?php if ($section === 'overview'):
        $recentUsers = $pdo->query(
            "SELECT id, full_name, email, phone, role, city, blood_group, available, created_at
             FROM users
             WHERE role IN ('donor','patient','hospital','staff')
             ORDER BY created_at DESC
             LIMIT 8"
        )->fetchAll();
        $recentReqs = $pdo->query(
            "SELECT b.*, u.full_name AS patient_name
             FROM blood_requests b
             JOIN users u ON u.id = b.patient_id
             ORDER BY b.created_at DESC
             LIMIT 8"
        )->fetchAll();
        ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= (int)$stats['donors'] ?></strong><span><?= h(t('Registered donors', 'Dhiig-bixiyeyaasha')) ?></span></div>
          <div class="stat"><strong><?= (int)$stats['patients'] ?></strong><span><?= h(t('Registered patients', 'Bukaannada')) ?></span></div>
          <div class="stat"><strong><?= (int)$stats['hospitals'] ?></strong><span><?= h(t('Registered hospitals', 'Isbitaalada')) ?></span></div>
          <div class="stat"><strong><?= (int)$stats['open_q'] ?></strong><span><?= h(t('Pending questions', 'Su\'aalaha sugaya')) ?></span></div>
        </div>

        <div class="grid-2 section" style="padding-top:24px">
          <div class="panel">
            <div class="headrow">
              <h3 style="margin:0"><?= h(t('Latest Blood Requests', 'Codsiyada Ugu Dambeeyey')) ?></h3>
              <a class="btn sm light" href="dashboard.php?section=requests"><?= h(t('Manage All', 'Maamul')) ?></a>
            </div>
            <?php if (!$recentReqs): ?>
              <div class="empty"><?= h(t('No requests yet.', 'Codsiyo ma jiraan.')) ?></div>
            <?php else: ?>
              <div class="table-wrap"><table style="min-width:100%">
                <tr><th><?= h(t('Patient', 'Bukaan')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th></tr>
                <?php foreach ($recentReqs as $rr): ?>
                  <tr>
                    <td><b><?= h($rr['patient_name']) ?></b></td>
                    <td><b><?= h($rr['blood_group']) ?></b> · <?= (int)$rr['units'] ?>u</td>
                    <td><?= h($rr['hospital']) ?></td>
                    <td><span class="pill <?= h($rr['status']) ?>"><?= h(status_text($rr['status'])) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </table></div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="headrow">
              <h3 style="margin:0"><?= h(t('Recently Registered Users', 'Dadkii Ugu Dambeeyey')) ?></h3>
              <a class="btn sm light" href="dashboard.php?section=users"><?= h(t('All Users', 'Dhammaan')) ?></a>
            </div>
            <div class="table-wrap"><table style="min-width:100%">
              <tr><th><?= h(t('Name', 'Magac')) ?></th><th><?= h(t('Role', 'Doorka')) ?></th><th><?= h(t('City', 'Magaalo')) ?></th><th></th></tr>
              <?php foreach ($recentUsers as $ru): ?>
                <tr>
                  <td><b><?= h($ru['full_name']) ?></b><br><span class="note"><?= h($ru['phone']) ?></span></td>
                  <td><span class="pill"><?= h($ru['role']) ?></span> <?= $ru['blood_group'] ? '<b>' . h($ru['blood_group']) . '</b>' : '' ?></td>
                  <td><?= h($ru['city']) ?></td>
                  <td><a class="btn sm navy" href="admin_users.php?view=<?= (int)$ru['id'] ?>"><?= h(t('View', 'Eeg')) ?></a></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
          </div>
        </div>

    <?php elseif ($section === 'users'):
        $uq = trim($_GET['q'] ?? '');
        $uRole = $_GET['role'] ?? '';
        $uGroup = $_GET['blood_group'] ?? '';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $where = " WHERE role != 'owner'";
        $args = [];
        if ($uq !== '') {
            $where .= ' AND (full_name LIKE ? OR email LIKE ? OR phone LIKE ? OR city LIKE ?)';
            $like = '%' . $uq . '%';
            array_push($args, $like, $like, $like, $like);
        }
        if (in_array($uRole, ['donor', 'patient', 'staff', 'hospital', 'admin'], true)) {
            $where .= ' AND role = ?';
            $args[] = $uRole;
        }
        if (in_array($uGroup, $groups, true)) {
            $where .= ' AND blood_group = ?';
            $args[] = $uGroup;
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $uStmt = $pdo->prepare("SELECT * FROM users $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
        $uStmt->execute($args);
        $uRows = $uStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="users">
          <input name="q" value="<?= h($uq) ?>" placeholder="<?= h(t('Search name, phone, email, city...', 'Raadi magac, telefoon, email, magaalo...')) ?>">
          <select name="role">
            <option value=""><?= h(t('All roles', 'Dhammaan noocyada')) ?></option>
            <?php foreach (['donor', 'patient', 'staff', 'hospital', 'admin'] as $rk): ?>
              <option value="<?= $rk ?>" <?= $uRole === $rk ? 'selected' : '' ?>><?= h(ucfirst($rk)) ?></option>
            <?php endforeach; ?>
          </select>
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan noocyada dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $uGroup === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=users"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$uRows): ?>
            <div class="empty"><?= h(t('No accounts match your filter.', 'Cidna lagama helin raadintaada.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Name', 'Magac')) ?></th><th><?= h(t('Role & Blood', 'Doorka & Dhiigga')) ?></th><th><?= h(t('Contact', 'Xiriir')) ?></th><th><?= h(t('City', 'Magaalo')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th><th><?= h(t('Manage', 'Maamul')) ?></th></tr>
              <?php foreach ($uRows as $ur): ?>
                <tr>
                  <td><b><?= h($ur['full_name']) ?></b></td>
                  <td><span class="pill"><?= h($ur['role']) ?></span> <?= $ur['blood_group'] ? '<b>' . h($ur['blood_group']) . '</b>' : '' ?></td>
                  <td><?= h($ur['phone']) ?><br><span class="note"><?= h($ur['email']) ?></span></td>
                  <td><?= h($ur['city']) ?></td>
                  <td><span class="pill <?= $ur['available'] ? 'accepted' : 'declined' ?>"><?= $ur['available'] ? h(t('Active', 'Diyaar')) : h(t('Inactive', 'Ma diyaar aha')) ?></span></td>
                  <td class="inline">
                    <a class="btn sm navy" href="admin_users.php?view=<?= (int)$ur['id'] ?>"><?= h(t('View / Edit', 'Eeg / Beddel')) ?></a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'users', 'q' => $uq, 'role' => $uRole, 'blood_group' => $uGroup]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'hospitals'):
        $hQ = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;
        $where = ' WHERE 1=1';
        $args = [];
        if ($hQ !== '') {
            $where .= ' AND (h.name LIKE ? OR h.city LIKE ? OR h.district LIKE ?)';
            $like = '%' . $hQ . '%';
            array_push($args, $like, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM hospitals h $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $hListStmt = $pdo->prepare(
            "SELECT h.*,
                    (SELECT COALESCE(SUM(units),0) FROM hospital_blood_stock s WHERE s.hospital_id=h.id) AS total_stock,
                    (SELECT COUNT(*) FROM hospital_blood_needs n WHERE n.hospital_id=h.id AND n.units_needed>0) AS need_count
             FROM hospitals h
             $where
             ORDER BY h.name
             LIMIT $perPage OFFSET $offset"
        );
        $hListStmt->execute($args);
        $hRows = $hListStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="hospitals">
          <input name="q" value="<?= h($hQ) ?>" placeholder="<?= h(t('Search hospital name or city...', 'Raadi magaca isbitaalka ama magaalada...')) ?>">
          <button class="btn"><?= h(t('Search', 'Raadi')) ?></button>
          <a class="btn sm outline" href="hospital_blood.php">+ <?= h(t('Add / Edit Hospitals', 'Ku dar / Maamul')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$hRows): ?>
            <div class="empty"><?= h(t('No hospitals found.', 'Isbitaal lama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Location & Hours', 'Goobta & Saacadaha')) ?></th><th><?= h(t('Stock Units', 'Dhiigga Yaalla')) ?></th><th><?= h(t('Shortages', 'Baahida')) ?></th><th><?= h(t('Page', 'Bogga')) ?></th></tr>
              <?php foreach ($hRows as $hr): ?>
                <tr>
                  <td><b><?= h($hr['name']) ?></b><br><span class="note"><?= h($hr['phone'] ?: '—') ?></span></td>
                  <td><?= h(($hr['district'] ? $hr['district'] . ', ' : '') . $hr['city']) ?><br><span class="note"><?= h($hr['working_hours'] ?: 'Open 24/7') ?></span></td>
                  <td><span class="pill accepted"><?= (int)$hr['total_stock'] ?>u</span></td>
                  <td><span class="pill <?= (int)$hr['need_count'] > 0 ? 'pending' : 'accepted' ?>"><?= (int)$hr['need_count'] ?></span></td>
                  <td><a class="btn sm navy" href="hospital_blood.php#h-<?= (int)$hr['id'] ?>"><?= h(t('Manage', 'Maamul')) ?></a></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'hospitals', 'q' => $hQ]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'requests'):
        $reqFilter = $_GET['req_status'] ?? '';
        $reqBg = $_GET['blood_group'] ?? '';
        $reqUrg = $_GET['urgency'] ?? '';
        $reqQ = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $where = ' WHERE 1=1';
        $args = [];
        if (in_array($reqFilter, ['pending', 'accepted', 'declined', 'completed', 'cancelled'], true)) {
            $where .= ' AND b.status = ?';
            $args[] = $reqFilter;
        }
        if (in_array($reqBg, $groups, true)) {
            $where .= ' AND b.blood_group = ?';
            $args[] = $reqBg;
        }
        if (in_array($reqUrg, ['routine', 'urgent', 'emergency'], true)) {
            $where .= ' AND b.urgency = ?';
            $args[] = $reqUrg;
        }
        if ($reqQ !== '') {
            $where .= ' AND (u.full_name LIKE ? OR b.hospital LIKE ? OR b.city LIKE ?)';
            $like = '%' . $reqQ . '%';
            array_push($args, $like, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM blood_requests b JOIN users u ON u.id=b.patient_id $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $reqStmt = $pdo->prepare(
            "SELECT b.*, u.full_name AS patient, u.phone AS patient_phone
             FROM blood_requests b
             JOIN users u ON u.id = b.patient_id
             $where
             ORDER BY b.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $reqStmt->execute($args);
        $rs = $reqStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="requests">
          <input name="q" value="<?= h($reqQ) ?>" placeholder="<?= h(t('Search patient, hospital or city...', 'Raadi bukaan, isbitaal ama magaalo...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan dhiigga')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $reqBg === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <select name="urgency">
            <option value=""><?= h(t('Any urgency', 'Heer kasta')) ?></option>
            <?php foreach (['emergency', 'urgent', 'routine'] as $ug): ?><option value="<?= $ug ?>" <?= $reqUrg === $ug ? 'selected' : '' ?>><?= h(urgency_text($ug)) ?></option><?php endforeach; ?>
          </select>
          <select name="req_status">
            <option value=""><?= h(t('All statuses', 'Dhammaan xaaladaha')) ?></option>
            <?php foreach (['pending', 'accepted', 'declined', 'completed', 'cancelled'] as $st): ?><option value="<?= $st ?>" <?= $reqFilter === $st ? 'selected' : '' ?>><?= h(status_text($st)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=requests"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>

        <div class="panel">
          <?php if (!$rs): ?>
            <div class="empty"><?= h(t('No blood requests match your search.', 'Codsiyo dhiig lama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr>
                <th><?= h(t('Patient', 'Bukaan')) ?></th>
                <th><?= h(t('Blood / Units', 'Dhiig / Cutubyo')) ?></th>
                <th><?= h(t('Hospital & City', 'Isbitaal & Magaalo')) ?></th>
                <th><?= h(t('Needed / Urgency', 'Taariikh / Degdeg')) ?></th>
                <th><?= h(t('Status', 'Xaalad')) ?></th>
                <th><?= h(t('Update', 'Cusbooneysii')) ?></th>
              </tr>
              <?php foreach ($rs as $r): ?>
                <tr>
                  <td><a href="admin_users.php?view=<?= (int)$r['patient_id'] ?>"><b><?= h($r['patient']) ?></b></a><br><span class="note"><?= h($r['patient_phone']) ?></span></td>
                  <td><b><?= h($r['blood_group']) ?></b> · <?= (int)$r['units'] ?></td>
                  <td><?= h($r['hospital']) ?><br><span class="note"><?= h($r['city']) ?></span></td>
                  <td><?= h($r['needed_date']) ?><br><span class="pill <?= h($r['urgency']) ?>"><?= h(urgency_text($r['urgency'])) ?></span></td>
                  <td><span class="pill <?= h($r['status']) ?>"><?= h(status_text($r['status'])) ?></span></td>
                  <td>
                    <form class="inline" method="post" action="admin_action.php">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                      <select name="status">
                        <?php foreach (['pending', 'accepted', 'declined', 'completed', 'cancelled'] as $x): ?>
                          <option value="<?= $x ?>" <?= $r['status'] === $x ? 'selected' : '' ?>><?= h(status_text($x)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button class="btn sm"><?= h(t('Save', 'Kaydi')) ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'requests', 'q' => $reqQ, 'blood_group' => $reqBg, 'urgency' => $reqUrg, 'req_status' => $reqFilter]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'questions'):
        $qSt = $_GET['q_status'] ?? 'pending';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 8;
        $where = in_array($qSt, ['pending', 'answered'], true) ? ' WHERE q.status = ?' : ' WHERE 1=1';
        $args = in_array($qSt, ['pending', 'answered'], true) ? [$qSt] : [];

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_questions q $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $qStmt = $pdo->prepare(
            "SELECT q.*, u.role AS user_role, u.blood_group AS user_blood
             FROM user_questions q
             LEFT JOIN users u ON u.id = q.user_id
             $where
             ORDER BY FIELD(q.status,'pending','answered'), q.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $qStmt->execute($args);
        $qRows = $qStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="questions">
          <select name="q_status" onchange="this.form.submit()">
            <option value=""><?= h(t('All Questions', 'Dhammaan Su\'aalaha')) ?></option>
            <option value="pending" <?= $qSt === 'pending' ? 'selected' : '' ?>><?= h(t('Pending Answer', 'Sugaya Jawaab')) ?></option>
            <option value="answered" <?= $qSt === 'answered' ? 'selected' : '' ?>><?= h(t('Answered', 'La Jawaabay')) ?></option>
          </select>
          <a class="btn sm light" href="questions.php"><?= h(t('Open Full Q&A Center', 'Fur Xarunta Su\'aalaha')) ?></a>
        </form>
        <?php if (!$qRows): ?>
          <div class="empty"><?= h(t('No questions found.', 'Su\'aalo lama helin.')) ?></div>
        <?php else: ?>
          <div class="qa-list">
            <?php foreach ($qRows as $q): ?>
              <div class="qa-card">
                <div class="qa-head">
                  <div>
                    <strong><?= h($q['subject']) ?></strong>
                    <div class="qa-meta">
                      <b><?= h($q['sender_name']) ?></b>
                      <?php if ($q['sender_phone']): ?><span>☎ <?= h($q['sender_phone']) ?></span><?php endif; ?>
                      <span>· <?= h($q['created_at']) ?></span>
                    </div>
                  </div>
                  <div class="inline">
                    <span class="pill <?= h($q['status']) ?>"><?= h(status_text($q['status'])) ?></span>
                    <?php if ($q['user_id']): ?>
                      <a class="btn sm navy" href="admin_users.php?view=<?= (int)$q['user_id'] ?>"><?= h(t('View User', 'Eeg Qofka')) ?></a>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="qa-question"><?= h($q['question']) ?></div>
                <?php if ($q['admin_reply']): ?>
                  <div class="qa-reply"><small><?= h(t('Current Answer', 'Jawaabta')) ?></small><?= h($q['admin_reply']) ?></div>
                <?php endif; ?>
                <form method="post" action="questions.php" class="inline" style="margin-top:10px">
                  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                  <input type="hidden" name="action" value="reply">
                  <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                  <input type="text" name="admin_reply" required value="<?= h($q['admin_reply'] ?? '') ?>" placeholder="<?= h(t('Write answer...', 'Qor jawaabta...')) ?>" style="flex:1;min-width:220px">
                  <button class="btn sm"><?= h(t('Send Answer', 'Dir Jawaabta')) ?></button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'questions', 'q_status' => $qSt]) ?>
        <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

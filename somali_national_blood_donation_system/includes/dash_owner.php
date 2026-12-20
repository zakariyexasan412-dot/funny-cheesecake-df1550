<?php
if (!defined('SNBDS_DASH_LOADED') || !is_owner()) {
    http_response_code(403);
    exit('Access denied');
}

$section = $_GET['section'] ?? 'overview';
$validSections = ['overview', 'stock', 'hospitals', 'donations', 'questions', 'logs', 'settings'];
if (!in_array($section, $validSections, true)) {
    $section = 'overview';
}

$overviewStats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM hospitals) AS total_hospitals,
        (SELECT COUNT(*) FROM users WHERE role='donor') AS total_donors,
        (SELECT COUNT(*) FROM users WHERE role='patient') AS total_patients,
        (SELECT COUNT(*) FROM blood_requests) AS total_sys_requests,
        (SELECT COUNT(*) FROM hospital_patient_requests) AS total_hosp_orders,
        (SELECT COALESCE(SUM(units),0) FROM hospital_blood_stock) AS total_stock_units,
        (SELECT COUNT(*) FROM hospital_donations WHERE status='completed') AS completed_deposits,
        (SELECT COUNT(*) FROM user_questions WHERE status='pending') AS pending_q"
)->fetch();

$navItems = [
    'overview'  => [t('Overview', 'Guudmar'), ''],
    'stock'     => [t('Blood Stock Across Hospitals', 'Keydka Dhiigga Isbitaalada'), ''],
    'hospitals' => [t('Hospital Accounts & Resets', 'Akoonnada & Beddelka Password'), ''],
    'donations' => [t('Donation Activity', 'Dhaqdhaqaaqa Deeqda'), ''],
    'questions' => [t('Pending Questions', 'Su\'aalaha Sugaya'), (int)$overviewStats['pending_q']],
    'logs'      => [t('System Activity Logs', 'Diiwaanka Dhaqdhaqaaqa'), ''],
    'settings'  => [t('Owner Settings & Hero Photo', 'Akoonka Owner & Sawirka'), ''],
];
?>
<button type="button" class="btn sm light dash-sidebar-toggle" onclick="document.getElementById('dashSidebar').classList.toggle('open')">
  ☰ <?= h(t('Owner Menu', 'Liiska Owner-ka')) ?>
</button>
<div class="dash-shell">
  <aside class="dash-sidebar" id="dashSidebar">
    <div class="dash-role-badge">
      <div>
        <small><?= h(t('SYSTEM OWNER / CEO', 'MILKIILAHA SYSTEM-KA')) ?></small>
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
      <a href="admin_users.php"><?= h(t('People Directory', 'Diiwaanka Dadka')) ?> →</a>
      <a href="hospital_blood.php"><?= h(t('Hospital Directory', 'Bangiyada Dhiigga')) ?> →</a>
      <a href="questions.php"><?= h(t('Q&A Center', 'Xarunta Su\'aalaha')) ?> →</a>
    </nav>
  </aside>

  <div class="dash-main">
    <div class="headrow">
      <div>
        <div class="eyebrow"><?= h(t('OWNER / CEO WORKSPACE', 'QAYBTA MILKIILAHA / CEO-GA')) ?></div>
        <h1 class="title" style="margin:2px 0"><?= h($navItems[$section][0]) ?></h1>
      </div>
      <div class="inline">
        <a class="btn sm" href="dashboard.php?section=settings#hero-photo-panel">🖼 <?= h(t('Website Hero Photo', 'Sawirka Website-ka')) ?></a>
        <a class="btn sm light" href="admin_users.php?tab=register">+ <?= h(t('Add User / Staff', 'Ku dar Qof / Shaqaale')) ?></a>
        <a class="btn sm navy" href="hospital_register.php">+ <?= h(t('Register Hospital', 'Diiwaangeli Isbitaal')) ?></a>
      </div>
    </div>

    <?php if ($section === 'overview'):
        $recentLogs = $pdo->query(
            "SELECT al.*, u.full_name AS actor_name
             FROM activity_logs al
             LEFT JOIN users u ON u.id = al.actor_user_id
             ORDER BY al.created_at DESC
             LIMIT 8"
        )->fetchAll();
        $recentTxs = $pdo->query(
            "SELECT bst.*, h.name AS hospital_name
             FROM blood_stock_transactions bst
             JOIN hospitals h ON h.id = bst.hospital_id
             ORDER BY bst.created_at DESC
             LIMIT 8"
        )->fetchAll();
        ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= (int)$overviewStats['total_users'] ?></strong><span><?= h(t('Total user accounts', 'Wadarta akoonnada')) ?></span></div>
          <div class="stat"><strong><?= (int)$overviewStats['total_hospitals'] ?></strong><span><?= h(t('Registered hospitals', 'Isbitaalada diiwaangashan')) ?></span></div>
          <div class="stat"><strong><?= (int)$overviewStats['total_donors'] ?></strong><span><?= h(t('Registered donors', 'Dhiig-bixiyeyaasha')) ?></span></div>
          <div class="stat"><strong><?= (int)$overviewStats['total_patients'] ?></strong><span><?= h(t('Registered patients', 'Bukaannada')) ?></span></div>
        </div>
        <div class="dashboard-grid cols-4" style="margin-top:16px">
          <div class="stat"><strong><?= (int)$overviewStats['total_sys_requests'] + (int)$overviewStats['total_hosp_orders'] ?></strong><span><?= h(t('Total blood requests & orders', 'Wadarta codsiyada & dalabyada')) ?></span></div>
          <div class="stat"><strong><?= (int)$overviewStats['total_stock_units'] ?></strong><span><?= h(t('Total units in stock (all hospitals)', 'Wadarta dhiigga yaalla')) ?></span></div>
          <div class="stat"><strong><?= (int)$overviewStats['completed_deposits'] ?></strong><span><?= h(t('Completed hospital donations', 'Deeqaha la dhammaystiray')) ?></span></div>
          <div class="stat"><strong><?= (int)$overviewStats['pending_q'] ?></strong><span><?= h(t('Questions waiting answer', 'Su\'aalaha sugaya jawaab')) ?></span></div>
        </div>

        <div class="panel" style="margin-top:20px;border:2px solid var(--navy)">
          <div class="headrow">
            <div>
              <div class="eyebrow"><?= h(t('WEBSITE HOMEPAGE HERO PHOTO', 'SAWIRKA BOGGA HORE EE WEBSITE-KA')) ?></div>
              <h3 style="margin:2px 0"><?= h(t('Put or Change Website Photo from Owner Panel', 'Saar ama Beddel Sawirka Website-ka')) ?></h3>
            </div>
            <a class="btn sm light" href="index.php"><?= h(t('View Public Homepage', 'Eeg Website-ka')) ?> →</a>
          </div>
          <?php $curHeroOverview = get_site_setting($pdo, 'hero_photo', ''); ?>
          <?php if ($curHeroOverview !== ''): ?>
            <div style="margin:10px 0"><img src="<?= h($curHeroOverview) ?>" alt="Hero" style="max-width:300px;height:150px;object-fit:cover;border-radius:10px;border:1px solid var(--line)"></div>
          <?php endif; ?>
          <form method="post" enctype="multipart/form-data" class="form-grid" style="margin-top:8px">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="update_hero_photo">
            <input type="hidden" name="ret_section" value="overview">
            <label class="field"><?= h(t('Upload Image File (JPG, PNG, WEBP)', 'Soo Geli Fayl Sawir ah')) ?>
              <input type="file" name="hero_photo_file" accept="image/jpeg,image/png,image/webp,image/gif">
            </label>
            <label class="field"><?= h(t('Or Image URL / Path', 'Ama Link / Path Sawir')) ?>
              <input name="hero_photo_url" value="<?= h($curHeroOverview) ?>" placeholder="assets/hero-blood-donation.jpg">
            </label>
            <div class="form-actions full">
              <button class="btn sm" type="submit"><?= h(t('Save Website Photo', 'Saar Sawirka Website-ka')) ?></button>
              <?php if (is_file(__DIR__ . '/../assets/hero-blood-donation.jpg')): ?>
                <button class="btn sm navy" type="submit" name="use_ready_hero_photo" value="1"><?= h(t('Use Ready Hero Photo', 'Saar Sawirka Diyaarka ah')) ?></button>
              <?php endif; ?>
              <?php if ($curHeroOverview !== ''): ?>
                <button class="btn sm light" type="submit" name="clear_hero_photo" value="1" onclick="return confirm('<?= h(t('Remove homepage hero photo?', 'Ma ka saartaa sawirka bogga hore?')) ?>')"><?= h(t('Remove Photo', 'Ka Saar Sawirka')) ?></button>
              <?php endif; ?>
            </div>
          </form>
        </div>

        <div class="grid-2 section" style="padding-top:24px">
          <div class="panel">
            <div class="headrow">
              <h3 style="margin:0"><?= h(t('Recent Blood Stock Transactions', 'Dhaqdhaqaaqii Ugu Dambeeyey ee Keydka')) ?></h3>
              <a class="btn sm light" href="dashboard.php?section=stock"><?= h(t('View All Stock', 'Eeg Keydka')) ?></a>
            </div>
            <?php if (!$recentTxs): ?>
              <div class="empty"><?= h(t('No stock transactions recorded yet.', 'Weli wax dhaqdhaqaaq keyd ah lama diiwaangelin.')) ?></div>
            <?php else: ?>
              <div class="table-wrap"><table style="min-width:100%">
                <tr><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Change', 'Isbeddel')) ?></th><th><?= h(t('Balance', 'Haraa')) ?></th></tr>
                <?php foreach ($recentTxs as $tx): ?>
                  <tr>
                    <td><b><?= h($tx['hospital_name']) ?></b><br><span class="note"><?= h($tx['tx_type']) ?> · <?= h($tx['created_at']) ?></span></td>
                    <td><b><?= h($tx['blood_group']) ?></b></td>
                    <td><span class="pill <?= (int)$tx['change_units'] >= 0 ? 'accepted' : 'declined' ?>"><?= (int)$tx['change_units'] >= 0 ? '+' . (int)$tx['change_units'] : (int)$tx['change_units'] ?></span></td>
                    <td><b><?= (int)$tx['balance_after'] ?></b>u</td>
                  </tr>
                <?php endforeach; ?>
              </table></div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <div class="headrow">
              <h3 style="margin:0"><?= h(t('Recent System Activity', 'Dhaqdhaqaaqii Ugu Dambeeyey')) ?></h3>
              <a class="btn sm light" href="dashboard.php?section=logs"><?= h(t('All Logs', 'Dhammaan')) ?></a>
            </div>
            <?php if (!$recentLogs): ?>
              <div class="empty"><?= h(t('No activity logged yet.', 'Weli wax dhaqdhaqaaq ah lama diiwaangelin.')) ?></div>
            <?php else: ?>
              <div class="table-wrap"><table style="min-width:100%">
                <tr><th><?= h(t('Actor', 'Qofka')) ?></th><th><?= h(t('Action & Details', 'Falka & Faahfaahinta')) ?></th></tr>
                <?php foreach ($recentLogs as $lg): ?>
                  <tr>
                    <td><b><?= h($lg['actor_name'] ?: 'System') ?></b><br><span class="pill"><?= h($lg['actor_role'] ?: 'system') ?></span></td>
                    <td><b><?= h($lg['action_type']) ?></b><br><span class="note"><?= h($lg['details']) ?> · <?= h($lg['created_at']) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </table></div>
            <?php endif; ?>
          </div>
        </div>

    <?php elseif ($section === 'stock'):
        $sSearch = trim($_GET['q'] ?? '');
        $sGroup = $_GET['blood_group'] ?? '';
        if (!in_array($sGroup, $groups, true)) {
            $sGroup = '';
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 12;

        $where = ' WHERE 1=1';
        $args = [];
        if ($sSearch !== '') {
            $where .= ' AND (h.name LIKE ? OR h.city LIKE ?)';
            $like = '%' . $sSearch . '%';
            array_push($args, $like, $like);
        }
        if ($sGroup !== '') {
            $where .= ' AND hbs.blood_group = ?';
            $args[] = $sGroup;
        }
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

        $groupTotals = $pdo->query("SELECT blood_group, SUM(units) AS total_units FROM hospital_blood_stock GROUP BY blood_group ORDER BY blood_group")->fetchAll();
        ?>
        <div class="stock-grid">
          <?php foreach ($groupTotals as $gt): ?>
            <div class="stock-tile <?= (int)$gt['total_units'] === 0 ? 'empty-stock' : ((int)$gt['total_units'] < 5 ? 'low' : '') ?>">
              <b><?= h($gt['blood_group']) ?></b>
              <span class="pill <?= (int)$gt['total_units'] > 0 ? 'accepted' : 'declined' ?>"><?= (int)$gt['total_units'] ?> <?= h(t('units', 'cutub')) ?></span>
            </div>
          <?php endforeach; ?>
        </div>

        <form class="filter" method="get">
          <input type="hidden" name="section" value="stock">
          <input name="q" value="<?= h($sSearch) ?>" placeholder="<?= h(t('Search hospital or city...', 'Raadi isbitaal ama magaalo...')) ?>">
          <select name="blood_group">
            <option value=""><?= h(t('All blood groups', 'Dhammaan noocyada')) ?></option>
            <?php foreach ($groups as $g): ?><option value="<?= $g ?>" <?= $sGroup === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?>
          </select>
          <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
          <a class="btn light" href="dashboard.php?section=stock"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>

        <div class="panel">
          <?php if (!$stockRows): ?>
            <div class="empty"><?= h(t('No stock records match your search.', 'Wax keyd ah lagama helin raadintaada.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Hospital', 'Isbitaalka')) ?></th><th><?= h(t('Blood Group', 'Nooca Dhiigga')) ?></th><th><?= h(t('Available Units', 'Cutubyada Yaalla')) ?></th><th><?= h(t('Updated', 'La cusbooneysiiyey')) ?></th></tr>
              <?php foreach ($stockRows as $sr): ?>
                <tr>
                  <td><b><?= h($sr['hospital_name']) ?></b><br><span class="note"><?= h($sr['city']) ?> · <?= h($sr['phone']) ?></span></td>
                  <td><b><?= h($sr['blood_group']) ?></b></td>
                  <td><span class="pill <?= (int)$sr['units'] > 0 ? 'accepted' : 'declined' ?>"><?= (int)$sr['units'] ?> <?= h(t('units', 'cutub')) ?></span></td>
                  <td class="note"><?= h($sr['updated_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'stock', 'q' => $sSearch, 'blood_group' => $sGroup]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'hospitals'):
        $hQ = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;
        $where = " WHERE u.role = 'hospital'";
        $args = [];
        if ($hQ !== '') {
            $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR u.city LIKE ?)';
            $like = '%' . $hQ . '%';
            array_push($args, $like, $like, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users u $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $hospStmt = $pdo->prepare(
            "SELECT u.id AS user_id, u.full_name, u.username, u.email, u.phone, u.city, u.last_login_at,
                    h.id AS hospital_id, h.working_hours,
                    (SELECT COALESCE(SUM(units),0) FROM hospital_blood_stock hbs WHERE hbs.hospital_id=h.id) AS stock_units
             FROM users u
             LEFT JOIN hospitals h ON h.id = u.hospital_id
             $where
             ORDER BY u.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $hospStmt->execute($args);
        $hospAccounts = $hospStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="hospitals">
          <input name="q" value="<?= h($hQ) ?>" placeholder="<?= h(t('Search hospital name, username, email or city...', 'Raadi magaca isbitaalka, username ama email...')) ?>">
          <button class="btn"><?= h(t('Search', 'Raadi')) ?></button>
          <a class="btn light" href="dashboard.php?section=hospitals"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>

        <div class="panel">
          <p class="note"><?= h(t('Security Notice: Original passwords are never stored or displayed in plaintext. Use the secure password reset tool below to issue a new hashed temporary password when a hospital loses access.', 'Ogeysiis Amni: Password-kii hore lama kaydiyo lamana muujiyo. Haddii isbitaal ka lumo password-ku, halkan uga deji password cusub oo siraysan (password_hash).')) ?></p>
          <?php if (!$hospAccounts): ?>
            <div class="empty"><?= h(t('No hospital accounts found.', 'Akoonno isbitaal lama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr>
                <th><?= h(t('Hospital & Contact', 'Isbitaalka & Xiriirka')) ?></th>
                <th><?= h(t('Username / Email', 'Username / Email')) ?></th>
                <th><?= h(t('Stock & Last Login', 'Keydka & Galitaankii')) ?></th>
                <th><?= h(t('Secure Password Reset', 'Dejinta Password Cusub')) ?></th>
              </tr>
              <?php foreach ($hospAccounts as $ha): ?>
                <tr>
                  <td><b><?= h($ha['full_name']) ?></b><br><span class="note"><?= h($ha['city']) ?> · <?= h($ha['phone']) ?></span></td>
                  <td><?= !empty($ha['username']) ? '<b>' . h($ha['username']) . '</b> · ' : '' ?><code><?= h($ha['email']) ?></code></td>
                  <td><span class="pill accepted"><?= (int)$ha['stock_units'] ?> <?= h(t('units', 'cutub')) ?></span><br><span class="note"><?= h($ha['last_login_at'] ?: t('Never logged in', 'Weli ma soo gelin')) ?></span></td>
                  <td>
                    <form method="post" class="inline" onsubmit="return confirm('<?= h(t('Reset password for this hospital account?', 'Ma hubtaa inaad beddesho password-ka isbitaalkan?')) ?>')">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="action" value="reset_hospital_password">
                      <input type="hidden" name="hospital_user_id" value="<?= (int)$ha['user_id'] ?>">
                      <input type="password" name="new_password" minlength="8" placeholder="<?= h(t('New (or blank=auto)', 'Cusub / toos')) ?>" style="width:155px;padding:6px">
                      <button class="btn sm navy"><?= h(t('Reset Password', 'Beddel Password')) ?></button>
                      <a class="btn sm light" href="admin_users.php?view=<?= (int)$ha['user_id'] ?>"><?= h(t('Edit', 'Wax ka beddel')) ?></a>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'hospitals', 'q' => $hQ]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'donations'):
        $depStats = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(status='pending') AS pending,
                SUM(status='confirmed') AS confirmed,
                SUM(status='completed') AS completed,
                COALESCE(SUM(CASE WHEN status='completed' THEN units ELSE 0 END), 0) AS units_completed
             FROM hospital_donations"
        )->fetch();
        $recentDeps = $pdo->query(
            "SELECT hd.*, h.name AS hospital_name
             FROM hospital_donations hd
             JOIN hospitals h ON h.id = hd.hospital_id
             ORDER BY hd.created_at DESC
             LIMIT 15"
        )->fetchAll();
        ?>
        <div class="dashboard-grid cols-4">
          <div class="stat"><strong><?= (int)$depStats['total'] ?></strong><span><?= h(t('Total donation deposits', 'Wadarta ballamaha dhiig-dhigista')) ?></span></div>
          <div class="stat"><strong><?= (int)$depStats['pending'] ?></strong><span><?= h(t('Pending', 'Sugaya')) ?></span></div>
          <div class="stat"><strong><?= (int)$depStats['completed'] ?></strong><span><?= h(t('Completed', 'Dhammaystiran')) ?></span></div>
          <div class="stat"><strong><?= (int)$depStats['units_completed'] ?></strong><span><?= h(t('Units collected via deposits', 'Cutubyada la ururiyey')) ?></span></div>
        </div>
        <div class="panel" style="margin-top:20px">
          <h3><?= h(t('Recent Hospital Donation Deposits', 'Ballamihii Ugu Dambeeyey ee Dhiig-dhigista')) ?></h3>
          <?php if (!$recentDeps): ?>
            <div class="empty"><?= h(t('No donation deposits found.', 'Ballamo lama helin.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Donor', 'Dhiig-bixiye')) ?></th><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Blood / Units', 'Dhiig / Cutub')) ?></th><th><?= h(t('Date', 'Taariikh')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th></tr>
              <?php foreach ($recentDeps as $rd): ?>
                <tr>
                  <td><b><?= h($rd['donor_name']) ?></b><br><span class="note"><?= h($rd['donor_phone']) ?></span></td>
                  <td><?= h($rd['hospital_name']) ?></td>
                  <td><b><?= h($rd['blood_group']) ?></b> · <?= (int)$rd['units'] ?>u</td>
                  <td><?= h($rd['preferred_date']) ?></td>
                  <td><span class="pill <?= h($rd['status']) ?>"><?= h(status_text($rd['status'])) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'questions'):
        $pendingQs = $pdo->query(
            "SELECT q.*, u.role AS user_role, u.blood_group AS user_blood
             FROM user_questions q
             LEFT JOIN users u ON u.id = q.user_id
             WHERE q.status = 'pending'
             ORDER BY q.created_at DESC
             LIMIT 12"
        )->fetchAll();
        ?>
        <div class="panel">
          <div class="headrow">
            <h3 style="margin:0"><?= h(t('Questions Waiting for Answer', 'Su\'aalaha Sugaya Jawaab')) ?></h3>
            <a class="btn sm light" href="questions.php"><?= h(t('Open Full Q&A Center', 'Fur Xarunta Su\'aalaha')) ?></a>
          </div>
          <?php if (!$pendingQs): ?>
            <div class="empty"><?= h(t('All questions have been answered!', 'Dhammaan su\'aalaha waa laga jawaabay!')) ?></div>
          <?php else: ?>
            <div class="qa-list">
              <?php foreach ($pendingQs as $q): ?>
                <div class="qa-card">
                  <div class="qa-head">
                    <div>
                      <strong><?= h($q['subject']) ?></strong>
                      <div class="qa-meta">
                        <b><?= h($q['sender_name']) ?></b>
                        <span><?= h($q['sender_phone'] ?: $q['sender_email']) ?></span>
                        <span>· <?= h($q['created_at']) ?></span>
                      </div>
                    </div>
                    <?php if ($q['user_id']): ?>
                      <a class="btn sm navy" href="admin_users.php?view=<?= (int)$q['user_id'] ?>"><?= h(t('View User Data', 'Eeg Xogta')) ?></a>
                    <?php endif; ?>
                  </div>
                  <div class="qa-question"><?= h($q['question']) ?></div>
                  <form method="post" action="questions.php" class="inline" style="margin-top:10px">
                    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                    <input type="hidden" name="action" value="reply">
                    <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                    <input type="text" name="admin_reply" required placeholder="<?= h(t('Write your answer here...', 'Halkan ku qor jawaabtaada...')) ?>" style="flex:1;min-width:240px">
                    <button class="btn sm"><?= h(t('Send Answer', 'Dir Jawaabta')) ?></button>
                  </form>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'logs'):
        $logSearch = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 15;
        $where = ' WHERE 1=1';
        $args = [];
        if ($logSearch !== '') {
            $where .= ' AND (al.action_type LIKE ? OR al.details LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . $logSearch . '%';
            array_push($args, $like, $like, $like);
        }
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id=al.actor_user_id $where");
        $cntStmt->execute($args);
        $totalRows = (int)$cntStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $logStmt = $pdo->prepare(
            "SELECT al.*, u.full_name AS actor_name
             FROM activity_logs al
             LEFT JOIN users u ON u.id = al.actor_user_id
             $where
             ORDER BY al.created_at DESC
             LIMIT $perPage OFFSET $offset"
        );
        $logStmt->execute($args);
        $logs = $logStmt->fetchAll();
        ?>
        <form class="filter" method="get">
          <input type="hidden" name="section" value="logs">
          <input name="q" value="<?= h($logSearch) ?>" placeholder="<?= h(t('Search action, details, or user...', 'Raadi falka, faahfaahinta ama qofka...')) ?>">
          <button class="btn"><?= h(t('Search', 'Raadi')) ?></button>
          <a class="btn light" href="dashboard.php?section=logs"><?= h(t('Reset', 'Dib u deji')) ?></a>
        </form>
        <div class="panel">
          <?php if (!$logs): ?>
            <div class="empty"><?= h(t('No activity logs match your search.', 'Dhaqdhaqaaq lagama helin raadintaada.')) ?></div>
          <?php else: ?>
            <div class="table-wrap"><table>
              <tr><th><?= h(t('Time', 'Waqtiga')) ?></th><th><?= h(t('Actor', 'Qofka')) ?></th><th><?= h(t('Action', 'Falka')) ?></th><th><?= h(t('Details', 'Faahfaahin')) ?></th><th>IP</th></tr>
              <?php foreach ($logs as $lg): ?>
                <tr>
                  <td class="note"><?= h($lg['created_at']) ?></td>
                  <td><b><?= h($lg['actor_name'] ?: 'System') ?></b><br><span class="pill"><?= h($lg['actor_role'] ?: '—') ?></span></td>
                  <td><code><?= h($lg['action_type']) ?></code></td>
                  <td><?= h($lg['details']) ?></td>
                  <td class="note"><?= h($lg['ip_address'] ?: '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </table></div>
            <?= render_pagination($page, $totalPages, 'dashboard.php', ['section' => 'logs', 'q' => $logSearch]) ?>
          <?php endif; ?>
        </div>

    <?php elseif ($section === 'settings'):
        $curHeroPhoto = get_site_setting($pdo, 'hero_photo', '');
        ?>
        <div class="panel" id="hero-photo-panel" style="margin-bottom:20px">
          <div class="eyebrow"><?= h(t('HOMEPAGE IMAGE SLOT', 'SAWIRKA BOGGA HORE')) ?></div>
          <h2><?= h(t('Upload or Change Homepage Hero Photo', 'Geli ama Beddel Sawirka Bogga Hore')) ?></h2>
          <p class="note"><?= h(t('Upload an image (JPG, PNG, WEBP up to 5MB) or provide an HTTPS image URL.', 'Soo geli sawir (JPG, PNG, WEBP ilaa 5MB) ama geli link sawir oo sax ah.')) ?></p>
          <?php if ($curHeroPhoto !== ''): ?>
            <div style="margin:10px 0"><img src="<?= h($curHeroPhoto) ?>" alt="Hero" style="max-width:340px;height:170px;object-fit:cover;border-radius:12px;border:1px solid var(--line)"></div>
          <?php endif; ?>
          <form method="post" enctype="multipart/form-data" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="update_hero_photo">
            <label class="field"><?= h(t('Upload Image File (JPG, PNG, WEBP)', 'Soo Geli Fayl Sawir ah')) ?>
              <input type="file" name="hero_photo_file" accept="image/jpeg,image/png,image/webp,image/gif">
            </label>
            <label class="field"><?= h(t('Or Image URL / Path', 'Ama Link / Path Sawir')) ?>
              <input name="hero_photo_url" value="<?= h($curHeroPhoto) ?>" placeholder="https://... or assets/photo.jpg">
            </label>
            <div class="form-actions full">
              <button class="btn" type="submit"><?= h(t('Save Hero Photo', 'Kaydi Sawirka')) ?></button>
              <?php if (is_file(__DIR__ . '/../assets/hero-blood-donation.jpg')): ?>
                <button class="btn navy" type="submit" name="use_ready_hero_photo" value="1"><?= h(t('Use Ready Photo (DONATE BLOOD)', 'Saar Sawirka Diyaarka ah')) ?></button>
              <?php endif; ?>
              <?php if ($curHeroPhoto !== ''): ?>
                <button class="btn light" type="submit" name="clear_hero_photo" value="1" onclick="return confirm('<?= h(t('Remove homepage hero photo?', 'Ma ka saartaa sawirka bogga hore?')) ?>')"><?= h(t('Remove Photo', 'Ka Saar Sawirka')) ?></button>
              <?php endif; ?>
            </div>
          </form>
        </div>

        <div class="panel" style="border:2px solid var(--navy)">
          <div class="eyebrow"><?= h(t('OWNER / CEO SIGN-IN CREDENTIALS', 'AKOONKA OWNER-KA (USER & PASSWORD)')) ?></div>
          <h2><?= h(t('Owner Username & Password Settings', 'User-ka & Password-ka Owner-ka ee Sign In')) ?></h2>
          <p class="note"><?= h(t('You can set your real Gmail address as BOTH Owner Username and Owner Email so "Forgot Password?" sends reset links strictly to your Gmail inbox.', 'Waxaad dhigi kartaa Gmail-kaaga rasmiga ah LABADA meeloodba (Owner Username & Owner Email) si "Forgot Password?" uu fariinta kuugu soo diro Gmail-kaaga oo keliya.')) ?></p>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="update_owner_credentials">
            <label class="field"><?= h(t('Owner Username (or Gmail) *', 'Owner Username (ama Gmail) *')) ?>
              <input name="owner_username" value="<?= h($u['username'] ?? '') ?>" placeholder="example@gmail.com" required>
            </label>
            <label class="field"><?= h(t('Owner Recovery Gmail / Email *', 'Gmail-ka Owner-ka ee Forgot Password *')) ?>
              <input type="email" name="owner_email" value="<?= h($u['email']) ?>" placeholder="example@gmail.com" required>
            </label>
            <label class="field"><?= h(t('Current Password (required only if changing password)', 'Password-ka Hadda (kaliya haddii aad beddelayso)')) ?>
              <input type="password" name="current_password">
            </label>
            <label class="field"><?= h(t('New Password (8+ chars, leave blank to keep)', 'Password Cusub (8+ xaraf, bannaanka u daa haddii aad hayso)')) ?>
              <input type="password" name="owner_password" minlength="8" placeholder="8+ chars">
            </label>
            <div class="form-actions full">
              <button class="btn"><?= h(t('Save Owner Credentials', 'Kaydi Xogta Owner-ka')) ?></button>
            </div>
          </form>
        </div>

        <?php
          $curSmtpUser = (string)(getenv('SNBDS_GMAIL_USER') ?: get_site_setting($pdo, 'smtp_gmail_user'));
          $hasSmtpPass = trim((string)(getenv('SNBDS_GMAIL_APP_PASS') ?: get_site_setting($pdo, 'smtp_gmail_app_pass'))) !== '';
        ?>
        <div class="panel" style="margin-top:18px;border:2px solid #0284c7">
          <div class="eyebrow"><?= h(t('GMAIL FORGOT-PASSWORD DELIVERY', 'DIRISTA FARIINTA FORGOT PASSWORD EE GMAIL')) ?></div>
          <h2><?= h(t('Gmail SMTP Settings (Real Inbox Delivery)', 'Habeynta Gmail SMTP (Inbox-kaaga Tooska ah)')) ?></h2>
          <p class="note">
            <?= h(t(
                'Enter your Gmail address and a 16-character Google App Password (from Google Account → Security → 2-Step Verification → App passwords). When set, Forgot Password sends verification codes/links directly to your Gmail inbox.',
                'Geli Gmail-kaaga iyo 16-xaraf Google App Password (ka samee Google Account → Security → 2-Step Verification → App passwords). Marka la kaydiyo, Forgot Password wuxuu fariinta toos ugu soo dirayaa Gmail-kaaga.'
            )) ?>
          </p>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="update_smtp_settings">
            <label class="field"><?= h(t('Sender Gmail Address *', 'Gmail-ka Diraya (Sender) *')) ?>
              <input type="email" name="smtp_gmail_user" value="<?= h($curSmtpUser !== '' ? $curSmtpUser : $u['email']) ?>" placeholder="yourgmail@gmail.com" required>
            </label>
            <label class="field"><?= h(t('Google App Password (16 chars)', 'Google App Password (16 xaraf)')) ?>
              <input type="password" name="smtp_gmail_app_pass" autocomplete="new-password" placeholder="<?= h($hasSmtpPass ? t('Saved — leave blank to keep', 'Waa kaydsan yahay — u daa bannaanka') : 'xxxx xxxx xxxx xxxx') ?>">
            </label>
            <div class="form-actions full">
              <button class="btn navy" type="submit"><?= h(t('Save Gmail SMTP', 'Kaydi Gmail SMTP')) ?></button>
              <?php if ($curSmtpUser !== '' && $hasSmtpPass): ?>
                <button class="btn light" type="submit" name="clear_smtp" value="1" onclick="return confirm('<?= h(t('Clear Gmail SMTP settings?', 'Ma tirtirtaa xogta Gmail SMTP?')) ?>')"><?= h(t('Clear SMTP', 'Tirtir SMTP')) ?></button>
              <?php endif; ?>
            </div>
          </form>
          <?php if ($curSmtpUser !== '' && $hasSmtpPass): ?>
            <form method="post" style="margin-top:12px">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="test_smtp_email">
              <button class="btn sm" type="submit"><?= h(t('Send Test Email to ' . $u['email'], 'Dir Email Tijaabo ah oo Ku Socda ' . $u['email'])) ?></button>
            </form>
          <?php endif; ?>
        </div>
    <?php endif; ?>
  </div>
</div>

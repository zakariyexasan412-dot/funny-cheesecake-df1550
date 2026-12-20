<?php
require 'config.php';
require_role('admin');

$groups = blood_groups();
$tab = $_GET['tab'] ?? 'list';
$viewId = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$err = '';
$form = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'city' => '',
    'role' => 'donor',
    'blood_group' => '',
    'available' => '1',
    'gender' => '',
    'age' => '',
    'address' => '',
    'notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $tab = 'register';
        $form = [
            'full_name' => trim($_POST['full_name'] ?? ''),
            'email' => strtolower(trim($_POST['email'] ?? '')),
            'phone' => trim($_POST['phone'] ?? ''),
            'city' => trim($_POST['city'] ?? ''),
            'role' => $_POST['role'] ?? 'donor',
            'blood_group' => $_POST['blood_group'] ?? '',
            'available' => isset($_POST['available']) ? '1' : '0',
            'gender' => $_POST['gender'] ?? '',
            'age' => trim($_POST['age'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'notes' => trim($_POST['notes'] ?? ''),
        ];
        $pw = $_POST['password'] ?? '';
        $generatedPw = '';

        $ageVal = $form['age'] === '' ? null : (int)$form['age'];
        $genderVal = in_array($form['gender'], ['Male', 'Female', 'Other'], true) ? $form['gender'] : null;
        $bgVal = in_array($form['blood_group'], $groups, true) ? $form['blood_group'] : null;
        $allowedRoles = is_owner() ? ['donor', 'patient', 'staff', 'hospital', 'admin', 'owner'] : ['donor', 'patient', 'staff', 'admin'];

        if (
            !$form['full_name'] ||
            !filter_var($form['email'], FILTER_VALIDATE_EMAIL) ||
            !$form['phone'] ||
            !$form['city'] ||
            !in_array($form['role'], $allowedRoles, true) ||
            ($form['role'] === 'donor' && !$bgVal) ||
            ($pw !== '' && strlen($pw) < 8) ||
            ($ageVal !== null && ($ageVal < 16 || $ageVal > 110))
        ) {
            $err = t(
                'Please fill all required fields. Donors need a blood group, age must be 16-110 if entered, and custom password must be at least 8 characters.',
                'Fadlan buuxi meelaha muhiimka ah. Dhiig-bixiyuhu wuxuu u baahan yahay nooca dhiigga, da\'du waa inay u dhaxaysaa 16-110, erayga sirta ahna ugu yaraan 8 xaraf.'
            );
        } else {
            if ($pw === '') {
                $generatedPw = bin2hex(random_bytes(5)) . 'A1';
                $pw = $generatedPw;
            }
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users(full_name,email,phone,password_hash,role,city,blood_group,available,gender,age,address,notes,registered_by)
                     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'
                );
                $stmt->execute([
                    $form['full_name'],
                    $form['email'],
                    $form['phone'],
                    password_hash($pw, PASSWORD_DEFAULT),
                    $form['role'],
                    $form['city'],
                    $bgVal,
                    (int)$form['available'],
                    $genderVal,
                    $ageVal,
                    $form['address'] !== '' ? $form['address'] : null,
                    $form['notes'] !== '' ? $form['notes'] : null,
                    $_SESSION['user_id'],
                ]);
                $newId = (int)$pdo->lastInsertId();
                log_activity($pdo, (int)$_SESSION['user_id'], $_SESSION['role'] ?? 'admin', 'admin_create_user', 'user', $newId, "Created {$form['role']} account #$newId");
                $msg = t('Person registered successfully.', 'Qofka si guul leh ayaa loo diiwaangeliyey.');
                if ($generatedPw !== '') {
                    $msg .= ' ' . t('Temporary password (shown once):', 'Erayga sirta ku-meel-gaarka ah:') . ' ' . $generatedPw;
                }
                flash('success', $msg);
                go('admin_users.php?view=' . $newId);
            } catch (PDOException $e) {
                $err = t('That email is already registered.', 'Email-kan horay ayaa loo diiwaangeliyey.');
            }
        }
    } elseif ($action === 'update_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $chkStmt = $pdo->prepare('SELECT id, role FROM users WHERE id=?');
        $chkStmt->execute([$uid]);
        $targetUser = $chkStmt->fetch();
        if (!$targetUser || ($targetUser['role'] === 'owner' && !is_owner())) {
            http_response_code(403);
            exit('Access denied');
        }
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $role = $_POST['role'] ?? 'patient';
        $bg = $_POST['blood_group'] ?? '';
        $avail = isset($_POST['available']) ? 1 : 0;
        $gender = $_POST['gender'] ?? '';
        $ageRaw = trim($_POST['age'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $newPw = $_POST['new_password'] ?? '';

        $ageVal = $ageRaw === '' ? null : (int)$ageRaw;
        $genderVal = in_array($gender, ['Male', 'Female', 'Other'], true) ? $gender : null;
        $bgVal = in_array($bg, $groups, true) ? $bg : null;
        $allowedRoles = is_owner() ? ['donor', 'patient', 'staff', 'hospital', 'admin', 'owner'] : ['donor', 'patient', 'staff', 'hospital', 'admin'];

        if (
            !$uid || !$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$phone || !$city ||
            !in_array($role, $allowedRoles, true) ||
            ($role === 'donor' && !$bgVal) ||
            ($newPw !== '' && strlen($newPw) < 8) ||
            ($ageVal !== null && ($ageVal < 16 || $ageVal > 110))
        ) {
            flash('error', t('Invalid user data provided.', 'Xogta la geliyey sax ma aha.'));
            go('admin_users.php?view=' . $uid);
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE users SET full_name=?, email=?, phone=?, role=?, city=?, blood_group=?, available=?, gender=?, age=?, address=?, notes=? WHERE id=?'
            );
            $stmt->execute([
                $name, $email, $phone, $role, $city, $bgVal, $avail,
                $genderVal, $ageVal,
                $address !== '' ? $address : null,
                $notes !== '' ? $notes : null,
                $uid
            ]);
            if ($newPw !== '') {
                $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')
                    ->execute([password_hash($newPw, PASSWORD_DEFAULT), $uid]);
            }
            log_activity($pdo, (int)$_SESSION['user_id'], $_SESSION['role'] ?? 'admin', 'admin_update_user', 'user', $uid, "Updated user #$uid ($role)");
            flash('success', t('User information updated.', 'Xogta qofka waa la cusbooneysiiyey.'));
        } catch (PDOException $e) {
            flash('error', t('Could not update user (email may already exist).', 'Waa la cusbooneysiin kari waayey (email-ka ayaa jiri kara).'));
        }
        go('admin_users.php?view=' . $uid);
    } elseif ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $chkStmt = $pdo->prepare('SELECT id, role FROM users WHERE id=?');
        $chkStmt->execute([$uid]);
        $targetUser = $chkStmt->fetch();
        if ($targetUser && $targetUser['role'] === 'owner' && !is_owner()) {
            http_response_code(403);
            exit('Access denied');
        }
        if ($uid && $uid !== (int)$_SESSION['user_id']) {
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$uid]);
            log_activity($pdo, (int)$_SESSION['user_id'], $_SESSION['role'] ?? 'admin', 'admin_delete_user', 'user', $uid, "Deleted user #$uid");
            flash('success', t('User account deleted.', 'Akoonka qofka waa la tirtiray.'));
            go('admin_users.php');
        }
        flash('error', t('You cannot delete your own active admin account.', 'Ma tirtiri kartid akoonkaaga admin ee furan.'));
        go('admin_users.php?view=' . $uid);
    } elseif ($action === 'reply_question') {
        $qid = (int)($_POST['question_id'] ?? 0);
        $uid = (int)($_POST['user_id'] ?? 0);
        $reply = trim($_POST['admin_reply'] ?? '');
        $isPublic = isset($_POST['is_public']) ? 1 : 0;
        if ($qid && $reply !== '') {
            $stmt = $pdo->prepare(
                "UPDATE user_questions SET admin_reply=?, replied_by=?, replied_at=NOW(), status='answered', is_public=? WHERE id=?"
            );
            $stmt->execute([$reply, $_SESSION['user_id'], $isPublic, $qid]);
            flash('success', t('Answer sent to the user.', 'Jawaabta waa loo diray qofka.'));
        } else {
            flash('error', t('Please write a reply before saving.', 'Fadlan qor jawaabta ka hor intaadan kaydin.'));
        }
        go('admin_users.php?view=' . $uid);
    }
}

$page_title = t('People & Registration', 'Dadka & Diiwaangelinta');
include 'includes/header.php';
?>

<div class="headrow">
  <div>
    <div class="eyebrow"><?= h(t('ADMINISTRATION · PEOPLE DIRECTORY', 'MAAMULKA · DIIWAANKA DADKA')) ?></div>
    <h1 class="title"><?= h(t('Register People & View Full Data', 'Diiwaangeli Dadka & Eeg Xogtooda')) ?></h1>
    <p class="note"><?= h(t('Register new donors or patients, search everyone who signed up, inspect full details, and answer their questions.', 'Diiwaangeli dhiig-bixiyeyaal ama bukaanno cusub, baar dadka is-diiwaangeliyey, eeg xogtooda oo dhan, kana jawaab su\'aalaha ay qabaan.')) ?></p>
  </div>
  <div class="inline">
    <a class="btn <?= $tab === 'list' && !$viewId ? 'navy' : 'light' ?>" href="admin_users.php"><?= h(t('All Registered People', 'Dhammaan Dadka')) ?></a>
    <a class="btn <?= $tab === 'register' ? '' : 'outline' ?>" href="admin_users.php?tab=register">+ <?= h(t('Register New Person', 'Diiwaangeli Qof Cusub')) ?></a>
    <a class="btn light" href="questions.php"><?= h(t('All Questions', 'Dhammaan Su\'aalaha')) ?></a>
  </div>
</div>

<?php if ($viewId > 0):
    $stmt = $pdo->prepare('SELECT u.*, r.full_name AS registrar_name FROM users u LEFT JOIN users r ON r.id = u.registered_by WHERE u.id = ?' . (is_owner() ? '' : " AND u.role != 'owner'"));
    $stmt->execute([$viewId]);
    $person = $stmt->fetch();
    if (!$person): ?>
      <div class="alert"><?= h(t('Person not found.', 'Qofka lama helin.')) ?></div>
      <a class="btn light" href="admin_users.php">← <?= h(t('Back to list', 'Ku noqo liiska')) ?></a>
    <?php else:
      $reqStmt = $pdo->prepare('SELECT * FROM blood_requests WHERE patient_id=? ORDER BY created_at DESC');
      $reqStmt->execute([$viewId]);
      $userRequests = $reqStmt->fetchAll();

      $respStmt = $pdo->prepare(
          'SELECT rr.*, br.blood_group, br.hospital, br.city, br.needed_date, p.full_name AS patient_name, p.phone AS patient_phone
           FROM request_responses rr
           JOIN blood_requests br ON br.id = rr.request_id
           JOIN users p ON p.id = br.patient_id
           WHERE rr.donor_id=?
           ORDER BY rr.responded_at DESC'
      );
      $respStmt->execute([$viewId]);
      $donorResponses = $respStmt->fetchAll();

      $qStmt = $pdo->prepare('SELECT q.*, a.full_name AS replier_name FROM user_questions q LEFT JOIN users a ON a.id = q.replied_by WHERE q.user_id=? ORDER BY q.created_at DESC');
      $qStmt->execute([$viewId]);
      $userQuestions = $qStmt->fetchAll();
      ?>
      <div style="margin-bottom:16px">
        <a class="btn sm light" href="admin_users.php">← <?= h(t('Back to all registered people', 'Ku noqo dhammaan dadka')) ?></a>
      </div>

      <div class="panel">
        <div class="headrow">
          <div>
            <span class="pill"><?= h(strtoupper($person['role'])) ?></span>
            <?php if ($person['blood_group']): ?>
              <span class="pill accepted"><?= h($person['blood_group']) ?></span>
            <?php endif; ?>
            <span class="pill <?= $person['available'] ? 'accepted' : 'declined' ?>">
              <?= $person['available'] ? h(t('Available', 'Diyaar ah')) : h(t('Unavailable', 'Ma diyaar aha')) ?>
            </span>
            <h2 style="margin:8px 0 2px"><?= h($person['full_name']) ?></h2>
            <p class="note">
              ID #<?= (int)$person['id'] ?> ·
              <?= $person['registered_by']
                  ? h(t('Registered by Admin', 'Waxaa diiwaangeliyey Admin')) . ($person['registrar_name'] ? ' (' . h($person['registrar_name']) . ')' : '')
                  : h(t('Self-registered online', 'Isagaa/iyadaa iska diiwaangelisay')) ?>
              · <?= h($person['created_at']) ?>
            </p>
          </div>
          <?php if ((int)$person['id'] !== (int)$_SESSION['user_id']): ?>
            <form method="post" onsubmit="return confirm('<?= h(t('Delete this user account permanently?', 'Ma hubtaa inaad tirtirto akoonkan?')) ?>')">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="delete_user">
              <input type="hidden" name="user_id" value="<?= (int)$person['id'] ?>">
              <button class="btn sm danger"><?= h(t('Delete User', 'Tirtir Qofka')) ?></button>
            </form>
          <?php endif; ?>
        </div>

        <div class="kv-grid">
          <div class="kv"><small><?= h(t('Phone', 'Telefoon')) ?></small><b><a href="tel:<?= h($person['phone']) ?>"><?= h($person['phone']) ?></a></b></div>
          <div class="kv"><small>Email</small><b><?= h($person['email']) ?></b></div>
          <div class="kv"><small><?= h(t('City', 'Magaalo')) ?></small><b><?= h($person['city']) ?></b></div>
          <div class="kv"><small><?= h(t('Address', 'Cinwaan')) ?></small><b><?= h($person['address'] ?: '—') ?></b></div>
          <div class="kv"><small><?= h(t('Gender / Age', 'Jinsi / Da\'da')) ?></small><b><?= h(($person['gender'] ?: '—') . ($person['age'] ? ' · ' . $person['age'] : '')) ?></b></div>
          <div class="kv"><small><?= h(t('Notes', 'Faahfaahin')) ?></small><b><?= h($person['notes'] ?: '—') ?></b></div>
        </div>
      </div>

      <div class="grid-2 section" style="padding-top:24px">
        <div class="panel">
          <h3><?= h(t('Edit Person Details', 'Wax ka beddel Xogta Qofka')) ?></h3>
          <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="action" value="update_user">
            <input type="hidden" name="user_id" value="<?= (int)$person['id'] ?>">
            <label class="field full"><?= h(t('Full name', 'Magaca buuxa')) ?>
              <input name="full_name" value="<?= h($person['full_name']) ?>" required>
            </label>
            <label class="field">Email
              <input type="email" name="email" value="<?= h($person['email']) ?>" required>
            </label>
            <label class="field"><?= h(t('Phone', 'Telefoon')) ?>
              <input name="phone" value="<?= h($person['phone']) ?>" required>
            </label>
            <label class="field"><?= h(t('City', 'Magaalo')) ?>
              <input name="city" value="<?= h($person['city']) ?>" required>
            </label>
            <label class="field"><?= h(t('Role', 'Doorka')) ?>
              <select name="role">
                <?php
                $editRoles = ['donor' => t('Donor', 'Dhiig-bixiye'), 'patient' => t('Patient', 'Bukaan'), 'staff' => t('Blood Staff', 'Shaqaalaha Dhiigga'), 'hospital' => t('Hospital', 'Isbitaal'), 'admin' => 'Admin'];
                if (is_owner()) $editRoles['owner'] = 'Owner / CEO';
                foreach ($editRoles as $rk => $rl): ?>
                  <option value="<?= $rk ?>" <?= $person['role'] === $rk ? 'selected' : '' ?>><?= h($rl) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="field"><?= h(t('Blood group', 'Nooca dhiigga')) ?>
              <select name="blood_group">
                <option value=""><?= h(t('None / Not set', 'Ma jiro')) ?></option>
                <?php foreach ($groups as $g): ?>
                  <option value="<?= $g ?>" <?= $person['blood_group'] === $g ? 'selected' : '' ?>><?= $g ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="field"><?= h(t('Gender', 'Jinsi')) ?>
              <select name="gender">
                <option value="">—</option>
                <?php foreach (['Male', 'Female', 'Other'] as $gn): ?>
                  <option value="<?= $gn ?>" <?= $person['gender'] === $gn ? 'selected' : '' ?>><?= $gn ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="field"><?= h(t('Age', 'Da\'da')) ?>
              <input type="number" name="age" min="16" max="110" value="<?= h($person['age'] ?? '') ?>">
            </label>
            <label class="field full"><?= h(t('Address', 'Cinwaanka')) ?>
              <input name="address" value="<?= h($person['address'] ?? '') ?>">
            </label>
            <label class="field full"><?= h(t('Admin / Medical Notes', 'Xusuusin / Faahfaahin')) ?>
              <textarea name="notes" rows="2"><?= h($person['notes'] ?? '') ?></textarea>
            </label>
            <label class="field full"><?= h(t('New Password (leave blank to keep current)', 'Eray sir cusub (bannaan u daa haddii aan la beddelin)')) ?>
              <input type="password" name="new_password" minlength="8" placeholder="8+ characters">
            </label>
            <label class="field full">
              <span><input type="checkbox" name="available" value="1" style="width:auto" <?= $person['available'] ? 'checked' : '' ?>> <?= h(t('Available for donation / active', 'Diyaar u ah dhiig-bixin / firfircoon')) ?></span>
            </label>
            <div class="form-actions">
              <button class="btn"><?= h(t('Save Changes', 'Kaydi Isbeddelka')) ?></button>
            </div>
          </form>
        </div>

        <div>
          <div class="panel" style="margin-bottom:20px">
            <h3><?= h(t('Questions Asked by This Person', 'Su\'aalaha uu Qofkani Weydiiyey')) ?> (<?= count($userQuestions) ?>)</h3>
            <?php if (!$userQuestions): ?>
              <div class="empty"><?= h(t('This person has not asked any questions yet.', 'Qofkani weli wax su\'aal ah ma weydiin.')) ?></div>
            <?php else: ?>
              <div class="qa-list">
                <?php foreach ($userQuestions as $q): ?>
                  <div class="qa-card">
                    <div class="qa-head">
                      <div>
                        <strong><?= h($q['subject']) ?></strong>
                        <div class="qa-meta">
                          <span><?= h(category_label($q['category'])) ?></span>
                          <span><?= h($q['created_at']) ?></span>
                        </div>
                      </div>
                      <span class="pill <?= h($q['status']) ?>"><?= h(status_text($q['status'])) ?></span>
                    </div>
                    <div class="qa-question"><?= h($q['question']) ?></div>
                    <?php if ($q['admin_reply']): ?>
                      <div class="qa-reply">
                        <small><?= h(t('Admin Reply', 'Jawaabta Maamulka')) ?> · <?= h($q['replied_at']) ?></small>
                        <?= h($q['admin_reply']) ?>
                      </div>
                    <?php endif; ?>
                    <form method="post" style="margin-top:12px">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="action" value="reply_question">
                      <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                      <input type="hidden" name="user_id" value="<?= (int)$person['id'] ?>">
                      <label class="field">
                        <?= h($q['admin_reply'] ? t('Update Answer', 'Cusbooneysii Jawaabta') : t('Write Your Answer', 'Qor Jawaabtaada')) ?>
                        <textarea name="admin_reply" rows="2" required><?= h($q['admin_reply'] ?? '') ?></textarea>
                      </label>
                      <div class="inline" style="margin-top:8px;justify-content:space-between">
                        <label style="font-size:12px;color:var(--muted)"><input type="checkbox" name="is_public" value="1" style="width:auto" <?= $q['is_public'] ? 'checked' : '' ?>> <?= h(t('Show in Public FAQ', 'Muuji su\'aalaha guud')) ?></label>
                        <button class="btn sm"><?= h(t('Send Answer', 'Dir Jawaabta')) ?></button>
                      </div>
                    </form>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="panel" style="margin-bottom:20px">
            <h3><?= h(t('Blood Requests Submitted', 'Codsiyada Dhiigga uu Diray')) ?> (<?= count($userRequests) ?>)</h3>
            <?php if (!$userRequests): ?>
              <div class="empty"><?= h(t('No blood requests submitted.', 'Codsiyo dhiig ma jiraan.')) ?></div>
            <?php else: ?>
              <div class="table-wrap">
                <table>
                  <tr><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Units', 'Cutubyo')) ?></th><th><?= h(t('Date', 'Taariikh')) ?></th><th><?= h(t('Status', 'Xaalad')) ?></th></tr>
                  <?php foreach ($userRequests as $r): ?>
                    <tr>
                      <td><b><?= h($r['blood_group']) ?></b></td>
                      <td><?= h($r['hospital']) ?> (<?= h($r['city']) ?>)</td>
                      <td><?= (int)$r['units'] ?></td>
                      <td><?= h($r['needed_date']) ?></td>
                      <td><span class="pill <?= h($r['status']) ?>"><?= h(status_text($r['status'])) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <div class="panel">
            <h3><?= h(t('Donation Responses', 'Jawaabaha Deeq-bixinta')) ?> (<?= count($donorResponses) ?>)</h3>
            <?php if (!$donorResponses): ?>
              <div class="empty"><?= h(t('No donor responses recorded.', 'Jawaabo deeq-bixin ma jiraan.')) ?></div>
            <?php else: ?>
              <div class="table-wrap">
                <table>
                  <tr><th><?= h(t('Patient', 'Bukaan')) ?></th><th><?= h(t('Blood', 'Dhiig')) ?></th><th><?= h(t('Hospital', 'Isbitaal')) ?></th><th><?= h(t('Response', 'Jawaab')) ?></th></tr>
                  <?php foreach ($donorResponses as $dr): ?>
                    <tr>
                      <td><?= h($dr['patient_name']) ?><br><span class="note"><?= h($dr['patient_phone']) ?></span></td>
                      <td><b><?= h($dr['blood_group']) ?></b></td>
                      <td><?= h($dr['hospital']) ?> (<?= h($dr['city']) ?>)</td>
                      <td><span class="pill <?= h($dr['response']) ?>"><?= h(status_text($dr['response'])) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

<?php elseif ($tab === 'register'): ?>
  <div class="narrow">
    <div class="panel">
      <h2><?= h(t('Register a New Person (Donor / Patient / Admin)', 'Diiwaangeli Qof Cusub (Dhiig-bixiye / Bukaan / Admin)')) ?></h2>
      <p class="note"><?= h(t('Use this form to register walk-in donors, phone callers, or patients directly. Leave password blank to auto-generate a temporary password.', 'Foomkan u isticmaal inaad si toos ah u diiwaangeliso dadka soo waca ama yimaada. Bannaanka u daa erayga sirta haddii aad rabto in si toos ah loo sameeyo.')) ?></p>
      <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="action" value="create_user">
        <label class="field full"><?= h(t('Full name *', 'Magaca buuxa *')) ?>
          <input name="full_name" value="<?= h($form['full_name']) ?>" required>
        </label>
        <label class="field"><?= h(t('Email *', 'Email *')) ?>
          <input type="email" name="email" value="<?= h($form['email']) ?>" required>
        </label>
        <label class="field"><?= h(t('Phone *', 'Telefoon *')) ?>
          <input name="phone" value="<?= h($form['phone']) ?>" required>
        </label>
        <label class="field"><?= h(t('City *', 'Magaalo *')) ?>
          <input name="city" value="<?= h($form['city']) ?>" required>
        </label>
        <label class="field"><?= h(t('Account role *', 'Nooca akoonka *')) ?>
          <select name="role" id="role">
            <option value="donor" <?= $form['role'] === 'donor' ? 'selected' : '' ?>><?= h(t('Donor / Dhiig-bixiye', 'Dhiig-bixiye')) ?></option>
            <option value="patient" <?= $form['role'] === 'patient' ? 'selected' : '' ?>><?= h(t('Patient / Bukaan', 'Bukaan')) ?></option>
            <option value="staff" <?= $form['role'] === 'staff' ? 'selected' : '' ?>><?= h(t('Blood Coordination Staff', 'Shaqaalaha Dhiigga')) ?></option>
            <option value="admin" <?= $form['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
          </select>
        </label>
        <label class="field" id="group"><?= h(t('Blood group (required for donors)', 'Nooca dhiigga (waa muhiim dhiig-bixiyaha)')) ?>
          <select name="blood_group">
            <option value=""><?= h(t('Select group', 'Dooro nooca')) ?></option>
            <?php foreach ($groups as $g): ?>
              <option value="<?= $g ?>" <?= $form['blood_group'] === $g ? 'selected' : '' ?>><?= $g ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><?= h(t('Gender', 'Jinsi')) ?>
          <select name="gender">
            <option value="">—</option>
            <?php foreach (['Male', 'Female', 'Other'] as $gn): ?>
              <option value="<?= $gn ?>" <?= $form['gender'] === $gn ? 'selected' : '' ?>><?= $gn ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field"><?= h(t('Age', 'Da\'da')) ?>
          <input type="number" name="age" min="16" max="110" value="<?= h($form['age']) ?>">
        </label>
        <label class="field"><?= h(t('Password (optional, 8+ chars)', 'Eray sir (ikhtiyaari, 8+ xaraf)')) ?>
          <input type="password" name="password" minlength="8" placeholder="<?= h(t('Auto-generated if empty', 'Si toos ah haddii la dhaafo')) ?>">
        </label>
        <label class="field full"><?= h(t('Address / District', 'Cinwaanka / Degmada')) ?>
          <input name="address" value="<?= h($form['address']) ?>">
        </label>
        <label class="field full"><?= h(t('Notes', 'Faahfaahin dheeraad ah')) ?>
          <textarea name="notes" rows="2"><?= h($form['notes']) ?></textarea>
        </label>
        <label class="field full">
          <span><input type="checkbox" name="available" value="1" style="width:auto" <?= $form['available'] === '1' ? 'checked' : '' ?>> <?= h(t('Available / active immediately', 'Diyaar ah isla markiiba')) ?></span>
        </label>
        <div class="form-actions">
          <button class="btn"><?= h(t('Register Person', 'Diiwaangeli Qofka')) ?></button>
          <a class="btn light" href="admin_users.php"><?= h(t('Cancel', 'Jooji')) ?></a>
        </div>
      </form>
    </div>
  </div>

<?php else:
    $q = trim($_GET['q'] ?? '');
    $roleFilter = $_GET['role'] ?? '';
    $groupFilter = $_GET['blood_group'] ?? '';
    $availFilter = $_GET['available'] ?? '';

    $sql = "SELECT u.*,
                (SELECT COUNT(*) FROM user_questions uq WHERE uq.user_id = u.id) AS q_count,
                (SELECT COUNT(*) FROM user_questions uq WHERE uq.user_id = u.id AND uq.status='pending') AS q_pending,
                (SELECT COUNT(*) FROM blood_requests br WHERE br.patient_id = u.id) AS req_count
            FROM users u WHERE " . (is_owner() ? '1=1' : "u.role != 'owner'");
    $args = [];
    if ($q !== '') {
        $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.city LIKE ?)';
        $like = '%' . $q . '%';
        array_push($args, $like, $like, $like, $like);
    }
    $allowedListRoles = is_owner() ? ['donor', 'patient', 'staff', 'hospital', 'admin', 'owner'] : ['donor', 'patient', 'staff', 'hospital', 'admin'];
    if (in_array($roleFilter, $allowedListRoles, true)) {
        $sql .= ' AND u.role = ?';
        $args[] = $roleFilter;
    }
    if (in_array($groupFilter, $groups, true)) {
        $sql .= ' AND u.blood_group = ?';
        $args[] = $groupFilter;
    }
    if ($availFilter === '1' || $availFilter === '0') {
        $sql .= ' AND u.available = ?';
        $args[] = (int)$availFilter;
    }
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 15;
    $cntSql = str_replace(
        "SELECT u.*,\n                (SELECT COUNT(*) FROM user_questions uq WHERE uq.user_id = u.id) AS q_count,\n                (SELECT COUNT(*) FROM user_questions uq WHERE uq.user_id = u.id AND uq.status='pending') AS q_pending,\n                (SELECT COUNT(*) FROM blood_requests br WHERE br.patient_id = u.id) AS req_count",
        'SELECT COUNT(*)',
        $sql
    );
    $cntStmt = $pdo->prepare($cntSql);
    $cntStmt->execute($args);
    $totalRows = (int)$cntStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql .= " ORDER BY u.created_at DESC LIMIT $perPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    $users = $stmt->fetchAll();

    $counts = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(role='donor') AS donors,
            SUM(role='patient') AS patients,
            SUM(registered_by IS NULL AND role NOT IN ('admin','owner')) AS self_reg
         FROM users"
    )->fetch();
    ?>
    <div class="dashboard-grid cols-4">
      <div class="stat"><strong><?= (int)$counts['total'] ?></strong><span><?= h(t('Total accounts', 'Wadarta akoonnada')) ?></span></div>
      <div class="stat"><strong><?= (int)$counts['donors'] ?></strong><span><?= h(t('Registered donors', 'Dhiig-bixiyeyaasha')) ?></span></div>
      <div class="stat"><strong><?= (int)$counts['patients'] ?></strong><span><?= h(t('Registered patients', 'Bukaannada')) ?></span></div>
      <div class="stat"><strong><?= (int)$counts['self_reg'] ?></strong><span><?= h(t('Self-registered users', 'Dadka is-diiwaangeliyey')) ?></span></div>
    </div>

    <form class="filter" method="get">
      <input name="q" value="<?= h($q) ?>" placeholder="<?= h(t('Search name, phone, email or city...', 'Raadi magac, telefoon, email ama magaalo...')) ?>">
      <select name="role">
        <option value=""><?= h(t('All roles', 'Dhammaan noocyada')) ?></option>
        <option value="donor" <?= $roleFilter === 'donor' ? 'selected' : '' ?>><?= h(t('Donor', 'Dhiig-bixiye')) ?></option>
        <option value="patient" <?= $roleFilter === 'patient' ? 'selected' : '' ?>><?= h(t('Patient', 'Bukaan')) ?></option>
        <option value="staff" <?= $roleFilter === 'staff' ? 'selected' : '' ?>><?= h(t('Staff', 'Shaqaale')) ?></option>
        <option value="hospital" <?= $roleFilter === 'hospital' ? 'selected' : '' ?>><?= h(t('Hospital', 'Isbitaal')) ?></option>
        <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
      </select>
      <select name="blood_group">
        <option value=""><?= h(t('All blood groups', 'Dhammaan noocyada dhiigga')) ?></option>
        <?php foreach ($groups as $g): ?>
          <option value="<?= $g ?>" <?= $groupFilter === $g ? 'selected' : '' ?>><?= $g ?></option>
        <?php endforeach; ?>
      </select>
      <select name="available">
        <option value=""><?= h(t('Any availability', 'Xaalad kasta')) ?></option>
        <option value="1" <?= $availFilter === '1' ? 'selected' : '' ?>><?= h(t('Available', 'Diyaar ah')) ?></option>
        <option value="0" <?= $availFilter === '0' ? 'selected' : '' ?>><?= h(t('Unavailable', 'Ma diyaar aha')) ?></option>
      </select>
      <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
      <a class="btn light" href="admin_users.php"><?= h(t('Reset', 'Dib u deji')) ?></a>
    </form>

    <?php if (!$users): ?>
      <div class="empty"><?= h(t('No registered people match your search.', 'Cidna lagama helin raadintaada.')) ?></div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <tr>
            <th>#</th>
            <th><?= h(t('Full name & Source', 'Magaca & Isha')) ?></th>
            <th><?= h(t('Role', 'Doorka')) ?></th>
            <th><?= h(t('Phone & Email', 'Telefoon & Email')) ?></th>
            <th><?= h(t('City', 'Magaalo')) ?></th>
            <th><?= h(t('Blood', 'Dhiig')) ?></th>
            <th><?= h(t('Questions', 'Su\'aalaha')) ?></th>
            <th><?= h(t('Action', 'Tallaabo')) ?></th>
          </tr>
          <?php foreach ($users as $uRow): ?>
            <tr>
              <td><?= (int)$uRow['id'] ?></td>
              <td>
                <b><?= h($uRow['full_name']) ?></b><br>
                <span class="note">
                  <?= $uRow['registered_by'] ? h(t('Registered by Admin', 'Admin baa diiwaangeliyey')) : h(t('Self-registered', 'Isagaa is-diiwaangeliyey')) ?>
                </span>
              </td>
              <td><span class="pill"><?= h($uRow['role']) ?></span></td>
              <td>
                <a href="tel:<?= h($uRow['phone']) ?>"><?= h($uRow['phone']) ?></a><br>
                <span class="note"><?= h($uRow['email']) ?></span>
              </td>
              <td><?= h($uRow['city']) ?></td>
              <td>
                <b><?= h($uRow['blood_group'] ?? '—') ?></b><br>
                <span class="note"><?= $uRow['available'] ? h(t('Available', 'Diyaar')) : h(t('Unavailable', 'Ma diyaar aha')) ?></span>
              </td>
              <td>
                <?= (int)$uRow['q_count'] ?>
                <?php if ((int)$uRow['q_pending'] > 0): ?>
                  <span class="pill pending"><?= (int)$uRow['q_pending'] ?> <?= h(t('open', 'furan')) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <a class="btn sm navy" href="admin_users.php?view=<?= (int)$uRow['id'] ?>"><?= h(t('View Full Data', 'Eeg Xogta')) ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
      <?= render_pagination($page, $totalPages, 'admin_users.php', ['q' => $q, 'role' => $roleFilter, 'blood_group' => $groupFilter, 'available' => $availFilter]) ?>
    <?php endif; ?>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>

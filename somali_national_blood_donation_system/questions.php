<?php
require 'config.php';

$u = me($pdo);
$isAdmin = $u && is_admin_or_owner();
$categories = question_categories();
$err = '';
$form = [
    'sender_name' => $u['full_name'] ?? '',
    'sender_email' => $u['email'] ?? '',
    'sender_phone' => $u['phone'] ?? '',
    'category' => 'general',
    'subject' => '',
    'question' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'ask';

    if ($action === 'ask') {
        $form = [
            'sender_name' => trim($_POST['sender_name'] ?? ($u['full_name'] ?? '')),
            'sender_email' => strtolower(trim($_POST['sender_email'] ?? ($u['email'] ?? ''))),
            'sender_phone' => trim($_POST['sender_phone'] ?? ($u['phone'] ?? '')),
            'category' => $_POST['category'] ?? 'general',
            'subject' => trim($_POST['subject'] ?? ''),
            'question' => trim($_POST['question'] ?? ''),
        ];
        if (!array_key_exists($form['category'], $categories)) {
            $form['category'] = 'general';
        }

        if (!$form['sender_name'] || (!$form['sender_email'] && !$form['sender_phone']) || !$form['subject'] || !$form['question']) {
            $err = t(
                'Please enter your name, at least a phone or email, a subject, and your question.',
                'Fadlan geli magacaaga, telefoon ama email, cinwaanka su\'aasha, iyo su\'aashaada.'
            );
        } elseif ($form['sender_email'] !== '' && !filter_var($form['sender_email'], FILTER_VALIDATE_EMAIL)) {
            $err = t('Please enter a valid email address.', 'Fadlan geli email sax ah.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO user_questions(user_id, sender_name, sender_email, sender_phone, category, subject, question)
                 VALUES(?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $u ? (int)$u['id'] : null,
                $form['sender_name'],
                $form['sender_email'] !== '' ? $form['sender_email'] : null,
                $form['sender_phone'] !== '' ? $form['sender_phone'] : null,
                $form['category'],
                $form['subject'],
                $form['question'],
            ]);
            flash('success', t('Your question has been submitted! An administrator will answer it soon.', 'Su\'aashaada waa la diray! Maamulka ayaa dhawaan ka jawaabi doona.'));
            go('questions.php');
        }
    } elseif ($action === 'reply' && $isAdmin) {
        $qid = (int)($_POST['question_id'] ?? 0);
        $reply = trim($_POST['admin_reply'] ?? '');
        $isPublic = isset($_POST['is_public']) ? 1 : 0;
        if (!$qid || $reply === '') {
            flash('error', t('Please write an answer before submitting.', 'Fadlan qor jawaabta ka hor intaadan dirin.'));
        } else {
            $stmt = $pdo->prepare(
                "UPDATE user_questions SET admin_reply=?, replied_by=?, replied_at=NOW(), status='answered', is_public=? WHERE id=?"
            );
            $stmt->execute([$reply, (int)$u['id'], $isPublic, $qid]);
            flash('success', t('Answer saved and sent to the user.', 'Jawaabta waa la kaydiyey loona diray qofka.'));
        }
        $retStatus = $_POST['ret_status'] ?? '';
        $retQ = $_POST['ret_q'] ?? '';
        go('questions.php?' . http_build_query(array_filter(['status' => $retStatus, 'q' => $retQ])));
    } elseif ($action === 'delete' && $isAdmin) {
        $qid = (int)($_POST['question_id'] ?? 0);
        if ($qid) {
            $pdo->prepare('DELETE FROM user_questions WHERE id=?')->execute([$qid]);
            flash('success', t('Question removed.', 'Su\'aasha waa la tirtiray.'));
        }
        go('questions.php');
    }
}

$page_title = t('Questions & Answers', 'Su\'aalo & Jawaabo');
include 'includes/header.php';
?>

<div class="headrow">
  <div>
    <div class="eyebrow"><?= h(t('SUPPORT & INQUIRIES', 'TAAGEERO & SU\'AALO')) ?></div>
    <h1 class="title"><?= h(t('Questions & Answers Center', 'Xarunta Su\'aalaha & Jawaabaha')) ?></h1>
    <p class="note">
      <?= $isAdmin
          ? h(t('Review every question asked by registered users or visitors, inspect their profile data, and reply directly.', 'Eeg su\'aal walba oo ay soo weydiiyeen dadka diiwaangashan ama booqdayaasha, hubi xogtooda, si toos ahna uga jawaab.'))
          : h(t('Have a question about donating blood, finding a donor, or your account? Ask our team and track your answers here.', 'Ma qabtaa su\'aal ku saabsan dhiig-bixinta, helitaanka dhiig-bixiye, ama akoonkaaga? Weydii kooxdeenna halkan kana arag jawaabta.')) ?>
    </p>
  </div>
</div>

<?php if ($isAdmin):
    $statusFilter = $_GET['status'] ?? '';
    $qSearch = trim($_GET['q'] ?? '');

    $stats = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(status='pending') AS pending,
                SUM(status='answered') AS answered,
                SUM(is_public=1 AND status='answered') AS pub
         FROM user_questions"
    )->fetch();

    $sql = "SELECT q.*, u.role AS user_role, u.blood_group AS user_blood, u.city AS user_city, a.full_name AS replier_name
            FROM user_questions q
            LEFT JOIN users u ON u.id = q.user_id
            LEFT JOIN users a ON a.id = q.replied_by
            WHERE 1=1";
    $args = [];
    if (in_array($statusFilter, ['pending', 'answered'], true)) {
        $sql .= ' AND q.status = ?';
        $args[] = $statusFilter;
    }
    if ($qSearch !== '') {
        $sql .= ' AND (q.sender_name LIKE ? OR q.sender_email LIKE ? OR q.sender_phone LIKE ? OR q.subject LIKE ? OR q.question LIKE ? OR q.admin_reply LIKE ?)';
        $like = '%' . $qSearch . '%';
        array_push($args, $like, $like, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY FIELD(q.status, 'pending', 'answered'), q.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    $allQuestions = $stmt->fetchAll();
    ?>
    <div class="dashboard-grid cols-4">
      <div class="stat"><strong><?= (int)$stats['total'] ?></strong><span><?= h(t('Total questions', 'Wadarta su\'aalaha')) ?></span></div>
      <div class="stat"><strong><?= (int)$stats['pending'] ?></strong><span><?= h(t('Waiting for answer', 'Sugaya jawaab')) ?></span></div>
      <div class="stat"><strong><?= (int)$stats['answered'] ?></strong><span><?= h(t('Answered', 'La jawaabay')) ?></span></div>
      <div class="stat"><strong><?= (int)$stats['pub'] ?></strong><span><?= h(t('Published in FAQ', 'Ku jira su\'aalaha guud')) ?></span></div>
    </div>

    <form class="filter" method="get">
      <input name="q" value="<?= h($qSearch) ?>" placeholder="<?= h(t('Search by person, phone, subject, or question...', 'Raadi magac, telefoon, cinwaan ama su\'aal...')) ?>">
      <select name="status">
        <option value=""><?= h(t('All statuses', 'Dhammaan xaaladaha')) ?></option>
        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>><?= h(t('Pending reply', 'Sugaya jawaab')) ?></option>
        <option value="answered" <?= $statusFilter === 'answered' ? 'selected' : '' ?>><?= h(t('Answered', 'La jawaabay')) ?></option>
      </select>
      <button class="btn"><?= h(t('Filter', 'Sifee')) ?></button>
      <a class="btn light" href="questions.php"><?= h(t('Reset', 'Dib u deji')) ?></a>
    </form>

    <?php if (!$allQuestions): ?>
      <div class="empty"><?= h(t('No questions found matching your filter.', 'Su\'aalo lagama helin raadintaada.')) ?></div>
    <?php else: ?>
      <div class="qa-list">
        <?php foreach ($allQuestions as $q): ?>
          <div class="qa-card">
            <div class="qa-head">
              <div>
                <h3 style="margin:0 0 4px"><?= h($q['subject']) ?></h3>
                <div class="qa-meta">
                  <b><?= h($q['sender_name']) ?></b>
                  <?php if ($q['user_id']): ?>
                    <span class="pill"><?= h(strtoupper($q['user_role'] ?? 'USER')) ?></span>
                    <?php if ($q['user_blood']): ?><span class="pill accepted"><?= h($q['user_blood']) ?></span><?php endif; ?>
                    <?php if ($q['user_city']): ?><span><?= h($q['user_city']) ?></span><?php endif; ?>
                  <?php else: ?>
                    <span class="pill"><?= h(t('Visitor', 'Booqde')) ?></span>
                  <?php endif; ?>
                  <?php if ($q['sender_phone']): ?><span>☎ <a href="tel:<?= h($q['sender_phone']) ?>"><?= h($q['sender_phone']) ?></a></span><?php endif; ?>
                  <?php if ($q['sender_email']): ?><span>✉ <?= h($q['sender_email']) ?></span><?php endif; ?>
                  <span>· <?= h(category_label($q['category'])) ?></span>
                  <span>· <?= h($q['created_at']) ?></span>
                </div>
              </div>
              <div class="inline">
                <span class="pill <?= h($q['status']) ?>"><?= h(status_text($q['status'])) ?></span>
                <?php if ($q['user_id']): ?>
                  <a class="btn sm navy" href="admin_users.php?view=<?= (int)$q['user_id'] ?>"><?= h(t('View User Data', 'Eeg Xogta Qofka')) ?></a>
                <?php endif; ?>
              </div>
            </div>

            <div class="qa-question"><?= h($q['question']) ?></div>

            <?php if ($q['admin_reply']): ?>
              <div class="qa-reply">
                <small><?= h(t('Current Answer', 'Jawaabta Hadda')) ?><?= $q['replier_name'] ? ' · ' . h($q['replier_name']) : '' ?> · <?= h($q['replied_at']) ?></small>
                <?= h($q['admin_reply']) ?>
              </div>
            <?php endif; ?>

            <form method="post" style="margin-top:12px">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="reply">
              <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
              <input type="hidden" name="ret_status" value="<?= h($statusFilter) ?>">
              <input type="hidden" name="ret_q" value="<?= h($qSearch) ?>">
              <label class="field">
                <?= h($q['admin_reply'] ? t('Edit Answer', 'Wax ka beddel Jawaabta') : t('Write Your Answer', 'Qor Jawaabtaada')) ?>
                <textarea name="admin_reply" rows="3" required placeholder="<?= h(t('Type a clear, helpful answer...', 'Qor jawaab cad oo faahfaahsan...')) ?>"><?= h($q['admin_reply'] ?? '') ?></textarea>
              </label>
              <div class="inline" style="margin-top:10px;justify-content:space-between">
                <label style="font-size:12px;color:var(--muted)">
                  <input type="checkbox" name="is_public" value="1" style="width:auto" <?= $q['is_public'] ? 'checked' : '' ?>>
                  <?= h(t('Publish to Public FAQ so others can also learn from it', 'Ku dar Su\'aalaha Guud si dadka kalena uga faa\'iidaystaan')) ?>
                </label>
                <div class="inline">
                  <button class="btn sm"><?= h($q['admin_reply'] ? t('Update Answer', 'Cusbooneysii Jawaabta') : t('Send Answer', 'Dir Jawaabta')) ?></button>
                </div>
              </div>
            </form>
            <form method="post" style="margin-top:6px;text-align:right" onsubmit="return confirm('<?= h(t('Delete this question?', 'Ma tirtirtaa su\'aashan?')) ?>')">
              <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
              <button class="btn sm light" style="color:#b4233b"><?= h(t('Delete Question', 'Tirtir Su\'aasha')) ?></button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

<?php else: ?>
  <div class="grid-2">
    <div class="panel">
      <h2><?= h(t('Ask a Question', 'Weydii Su\'aal')) ?></h2>
      <p class="note"><?= h(t('Send any question to the SOMALI NATIONAL BLOOD team. You will receive your answer right here and on your dashboard.', 'U dir su\'aal kasta kooxda SOMALI NATIONAL BLOOD. Jawaabtaada waxaad ka arki doontaa halkan iyo boggaaga dashboard-ka.')) ?></p>
      <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="action" value="ask">
        <label class="field full"><?= h(t('Your Name *', 'Magacaaga *')) ?>
          <input name="sender_name" value="<?= h($form['sender_name']) ?>" required>
        </label>
        <label class="field"><?= h(t('Phone', 'Telefoon')) ?>
          <input name="sender_phone" value="<?= h($form['sender_phone']) ?>" placeholder="+252 ...">
        </label>
        <label class="field">Email
          <input type="email" name="sender_email" value="<?= h($form['sender_email']) ?>">
        </label>
        <label class="field full"><?= h(t('Topic / Category', 'Mawduuca Su\'aasha')) ?>
          <select name="category">
            <?php foreach ($categories as $ck => $cl): ?>
              <option value="<?= h($ck) ?>" <?= $form['category'] === $ck ? 'selected' : '' ?>><?= h($cl) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field full"><?= h(t('Subject *', 'Cinwaanka Su\'aasha *')) ?>
          <input name="subject" value="<?= h($form['subject']) ?>" required placeholder="<?= h(t('Short summary of your question', 'Cinwaan kooban')) ?>">
        </label>
        <label class="field full"><?= h(t('Your Question *', 'Su\'aashaada *')) ?>
          <textarea name="question" rows="4" required placeholder="<?= h(t('Write everything you want to ask...', 'Qor wax kasta oo aad rabto inaad weydiiso...')) ?>"><?= h($form['question']) ?></textarea>
        </label>
        <div class="form-actions">
          <button class="btn"><?= h(t('Submit Question', 'Dir Su\'aasha')) ?></button>
        </div>
      </form>
    </div>

    <div>
      <?php if ($u):
          $myStmt = $pdo->prepare('SELECT q.*, a.full_name AS replier_name FROM user_questions q LEFT JOIN users a ON a.id = q.replied_by WHERE q.user_id=? ORDER BY q.created_at DESC');
          $myStmt->execute([(int)$u['id']]);
          $myQuestions = $myStmt->fetchAll();
          ?>
          <div class="panel" style="margin-bottom:20px">
            <h2><?= h(t('My Questions & Answers', 'Su\'aalahayga & Jawaabaha')) ?></h2>
            <?php if (!$myQuestions): ?>
              <div class="empty"><?= h(t('You have not asked any questions yet.', 'Weli wax su\'aal ah ma aadan dirin.')) ?></div>
            <?php else: ?>
              <div class="qa-list">
                <?php foreach ($myQuestions as $q): ?>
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
                        <small><?= h(t('Answer from Admin', 'Jawaabta Maamulka')) ?> · <?= h($q['replied_at']) ?></small>
                        <?= h($q['admin_reply']) ?>
                      </div>
                    <?php else: ?>
                      <p class="note" style="margin:6px 0 0"><?= h(t('Waiting for administrator reply...', 'Waxay sugaysaa jawaabta maamulka...')) ?></p>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
      <?php endif; ?>

      <div class="panel">
        <h2><?= h(t('Frequently Asked Questions', 'Su\'aalaha Badanaa La Isweydiiyo')) ?></h2>
        <div class="qa-list">
          <div class="qa-card">
            <strong><?= h(t('How does donor-patient matching work?', 'Sidee ayay dhiig-bixiyaha iyo bukaanku isku helaan?')) ?></strong>
            <p class="note" style="margin:6px 0 0"><?= h(t('Patients submit a blood request with blood group and city. Matching donors see it on their dashboard and choose Accept or Decline.', 'Bukaanku wuxuu diraa codsi leh nooca dhiigga iyo magaalada. Dhiig-bixiyeyaasha la midka ah ayaa boggaaga ka arka oo doorta Aqbal ama Diid.')) ?></p>
          </div>
          <div class="qa-card">
            <strong><?= h(t('When is a donor\'s phone number visible?', 'Goorma ayaa la arkaa telefoonka dhiig-bixiyaha?')) ?></strong>
            <p class="note" style="margin:6px 0 0"><?= h(t('Phone numbers stay private until a donor accepts a patient\'s request.', 'Lambarrada telefoonku waa qarsoon yihiin ilaa dhiig-bixiyuhu aqbalo codsiga bukaanka.')) ?></p>
          </div>
          <div class="qa-card">
            <strong><?= h(t('Does this system verify blood safety or medical eligibility?', 'Nidaamku ma xaqiijiyaa badqabka dhiigga?')) ?></strong>
            <p class="note" style="margin:6px 0 0"><?= h(t('No. Hospital laboratory testing and qualified medical staff must always perform screening and crossmatching before transfusion.', 'Maya. Shaybaarka isbitaalka iyo dhakhaatiirta ayaa mar walba xaqiijinaya baaritaanka iyo is-waafajinta dhiigga.')) ?></p>
          </div>
          <?php
          $pubFaq = $pdo->query("SELECT subject, question, admin_reply, replied_at FROM user_questions WHERE is_public=1 AND status='answered' ORDER BY replied_at DESC LIMIT 10")->fetchAll();
          foreach ($pubFaq as $pf): ?>
            <div class="qa-card">
              <strong><?= h($pf['subject']) ?></strong>
              <div class="qa-question" style="margin:8px 0"><?= h($pf['question']) ?></div>
              <div class="qa-reply">
                <small><?= h(t('Official Answer', 'Jawaabta Rasmiga ah')) ?> · <?= h($pf['replied_at']) ?></small>
                <?= h($pf['admin_reply']) ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>

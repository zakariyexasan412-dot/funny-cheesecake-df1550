<?php
require 'config.php';
require_role('donor');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('dashboard.php?section=requests');
}
check_csrf();

$rid = (int)($_POST['request_id'] ?? 0);
$resp = $_POST['response'] ?? '';
if (!in_array($resp, ['accepted', 'declined'], true) || $rid <= 0) {
    go('dashboard.php?section=requests');
}

try {
    $pdo->beginTransaction();

    $d = $pdo->prepare("SELECT blood_group, city, available FROM users WHERE id=? AND role='donor'");
    $d->execute([(int)$_SESSION['user_id']]);
    $donor = $d->fetch();

    $q = $pdo->prepare("SELECT id, status FROM blood_requests WHERE id=? AND blood_group=? AND LOWER(city)=LOWER(?) FOR UPDATE");
    $q->execute([$rid, $donor['blood_group'] ?? '', $donor['city'] ?? '']);
    $req = $q->fetch();

    if (!$donor || !$req || $req['status'] !== 'pending' || !(int)$donor['available']) {
        $pdo->rollBack();
        flash('error', t('Request is no longer pending or does not match your donor profile.', 'Codsigan hadda ma furna ama kuma habboona xogtaada.'));
        go('dashboard.php?section=requests');
    }

    $s = $pdo->prepare(
        'INSERT INTO request_responses(request_id,donor_id,response) VALUES(?,?,?)
         ON DUPLICATE KEY UPDATE response=VALUES(response),responded_at=CURRENT_TIMESTAMP'
    );
    $s->execute([$rid, (int)$_SESSION['user_id'], $resp]);

    if ($resp === 'accepted') {
        $pdo->prepare("UPDATE blood_requests SET status='accepted' WHERE id=? AND status='pending'")->execute([$rid]);
        $pdo->commit();
        log_activity($pdo, (int)$_SESSION['user_id'], 'donor', 'donor_accepted_request', 'blood_request', $rid, "Donor accepted blood request #$rid");
        flash('success', t('You accepted the request. The patient can now see your contact details.', 'Waad aqbashay codsiga. Bukaanku hadda wuxuu arki karaa telefoonkaaga.'));
    } else {
        $pdo->commit();
        log_activity($pdo, (int)$_SESSION['user_id'], 'donor', 'donor_declined_request', 'blood_request', $rid, "Donor declined blood request #$rid");
        flash('success', t('You declined the request.', 'Waad diiday codsiga.'));
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('respond.php error: ' . $e->getMessage());
    flash('error', t('Unable to process response right now.', 'Codsiga lama farsamayn karin hadda.'));
}
go('dashboard.php?section=requests');

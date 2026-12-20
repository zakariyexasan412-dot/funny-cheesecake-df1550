<?php
require 'config.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('dashboard.php?section=requests');
}
check_csrf();

$valid = ['pending', 'accepted', 'declined', 'completed', 'cancelled'];
$st = $_POST['status'] ?? '';
$id = (int)($_POST['request_id'] ?? 0);
if (in_array($st, $valid, true) && $id > 0) {
    $s = $pdo->prepare('UPDATE blood_requests SET status=? WHERE id=?');
    $s->execute([$st, $id]);
    if ($s->rowCount() > 0) {
        log_activity($pdo, (int)$_SESSION['user_id'], (string)($_SESSION['role'] ?? 'admin'), 'admin_request_status', 'blood_request', $id, "Set blood request #$id status to $st");
    }
    flash('success', t('Request status updated.', 'Xaaladda codsiga waa la cusbooneysiiyey.'));
}
go('dashboard.php?section=requests');

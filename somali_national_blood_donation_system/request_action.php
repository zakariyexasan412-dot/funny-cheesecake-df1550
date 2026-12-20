<?php
require 'config.php';
require_role('patient');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('dashboard.php');
}
check_csrf();

$action = $_POST['action'] ?? '';
if ($action === 'cancel_hospital_order') {
    $oid = (int)($_POST['order_id'] ?? 0);
    if ($oid > 0) {
        $stmt = $pdo->prepare(
            "UPDATE hospital_patient_requests SET status='cancelled'
             WHERE id=? AND patient_user_id=? AND units_given=0 AND status IN ('pending','approved')"
        );
        $stmt->execute([$oid, (int)$_SESSION['user_id']]);
        if ($stmt->rowCount() > 0) {
            log_activity($pdo, (int)$_SESSION['user_id'], 'patient', 'patient_cancel_order', 'hospital_patient_request', $oid, "Cancelled hospital order #$oid");
            flash('success', t('Hospital blood order cancelled.', 'Dalabkaagii isbitaalka waa la joojiyey.'));
        } else {
            flash('error', t('Order cannot be cancelled after blood units have been supplied.', 'Dalabka lama joojin karo marka dhiig la bixiyey.'));
        }
    }
    go('dashboard.php?section=orders');
}

$rid = (int)($_POST['request_id'] ?? 0);
$newStatus = $_POST['status'] ?? '';

if ($rid > 0 && in_array($newStatus, ['completed', 'cancelled'], true)) {
    $stmt = $pdo->prepare("UPDATE blood_requests SET status = ? WHERE id = ? AND patient_id = ? AND status IN ('pending', 'accepted')");
    $stmt->execute([$newStatus, $rid, (int)$_SESSION['user_id']]);
    if ($stmt->rowCount() > 0) {
        log_activity($pdo, (int)$_SESSION['user_id'], 'patient', 'patient_request_' . $newStatus, 'blood_request', $rid, "Patient marked request #$rid as $newStatus");
        flash('success', t('Your blood request status has been updated.', 'Xaaladda codsigaaga dhiigga waa la cusbooneysiiyey.'));
    } else {
        flash('error', t('Unable to update that request.', 'Codsigaas lama cusbooneysiin karin.'));
    }
}
go('dashboard.php?section=requests');

<?php
require 'config.php';
require_login();
$u = me($pdo);
if (!$u) {
    go('logout.php');
}
$groups = blood_groups();
$issuingOpts = hospital_issuing_options();

if ($u['role'] === 'hospital' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $hid = (int)$u['hospital_id'];
    $action = $_POST['action'] ?? '';
    $retSec = 'overview';

    if ($hid > 0) {
        if ($action === 'add_stock') {
            $retSec = 'stock';
            if (!consume_form_nonce($_POST['form_nonce'] ?? '')) {
                flash('error', t('Duplicate or expired form submission blocked.', 'Diris ku-celcelis ah waa laga hortagay.'));
            } else {
                $bg = $_POST['blood_group'] ?? '';
                $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
                $txNotes = trim($_POST['tx_notes'] ?? '');
                $res = tx_hospital_add_stock($pdo, $hid, $bg, $units === false ? -1 : (int)$units, (int)$u['id'], $u['role'], $txNotes);
                flash($res['ok'] ? 'success' : 'error', $res['msg']);
            }
        } elseif ($action === 'update_stock') {
            $retSec = 'stock';
            if (!consume_form_nonce($_POST['form_nonce'] ?? '')) {
                flash('error', t('Duplicate or expired form submission blocked.', 'Diris ku-celcelis ah waa laga hortagay.'));
            } else {
                $bg = $_POST['blood_group'] ?? '';
                $units = filter_var($_POST['units'] ?? null, FILTER_VALIDATE_INT);
                $txNotes = trim($_POST['tx_notes'] ?? '');
                $res = tx_hospital_set_stock($pdo, $hid, $bg, $units === false ? -1 : (int)$units, (int)$u['id'], $u['role'], $txNotes);
                flash($res['ok'] ? 'success' : 'error', $res['msg']);
            }
        } elseif ($action === 'update_need') {
            $retSec = 'needs';
            $bg = $_POST['blood_group'] ?? '';
            $unitsNeeded = filter_var($_POST['units_needed'] ?? null, FILTER_VALIDATE_INT);
            $urgency = $_POST['urgency'] ?? 'urgent';
            $notes = trim($_POST['notes'] ?? '');
            if (in_array($bg, $groups, true) && $unitsNeeded !== false && $unitsNeeded >= 0 && $unitsNeeded <= 10000 && in_array($urgency, ['routine', 'urgent', 'emergency'], true)) {
                if ($unitsNeeded === 0) {
                    $pdo->prepare('DELETE FROM hospital_blood_needs WHERE hospital_id=? AND blood_group=?')->execute([$hid, $bg]);
                    log_activity($pdo, (int)$u['id'], $u['role'], 'need_cleared', 'hospital', $hid, "Cleared $bg need for hospital #$hid");
                } else {
                    $pdo->prepare(
                        'INSERT INTO hospital_blood_needs(hospital_id,blood_group,units_needed,urgency,notes,updated_at) VALUES(?,?,?,?,?,NOW())
                         ON DUPLICATE KEY UPDATE units_needed=VALUES(units_needed),urgency=VALUES(urgency),notes=VALUES(notes),updated_at=NOW()'
                    )->execute([$hid, $bg, $unitsNeeded, $urgency, $notes !== '' ? $notes : null]);
                    log_activity($pdo, (int)$u['id'], $u['role'], 'need_updated', 'hospital', $hid, "Set $bg need=$unitsNeeded ($urgency) for hospital #$hid");
                }
                flash('success', t('Blood need updated.', 'Baahida dhiigga waa la cusbooneysiiyey.'));
            } else {
                flash('error', t('Invalid blood need values.', 'Xogta baahida dhiigga sax ma aha.'));
            }
        } elseif ($action === 'update_methods') {
            $retSec = 'profile';
            $hName = trim($_POST['hospital_name'] ?? '');
            $hCity = trim($_POST['city'] ?? '');
            $hDist = trim($_POST['district'] ?? '');
            $hAddr = trim($_POST['address'] ?? '');
            $hPhone = trim($_POST['phone'] ?? '');
            $hImg = trim($_POST['image_url'] ?? '');
            $methods = array_values(array_intersect((array)($_POST['issuing_methods'] ?? []), array_keys($issuingOpts)));
            $issuingNotes = trim($_POST['issuing_notes'] ?? '');
            $workingHours = trim($_POST['working_hours'] ?? '');
            $yearlyStats = trim($_POST['yearly_served_stats'] ?? '');

            if ($hImg !== '' && !is_safe_image_url($hImg)) {
                flash('error', t('Invalid hospital photo URL. Use http(s):// or assets/ path.', 'Link-ga sawirku waa khalad.'));
            } elseif (!$hName || !$hCity || !$hPhone || !$workingHours) {
                flash('error', t('Hospital name, city, phone, and operating hours are required.', 'Magaca isbitaalka, magaalada, telefoonka, iyo saacadaha shaqada waa qasab.'));
            } else {
                try {
                    $pdo->prepare('UPDATE hospitals SET name=?, city=?, district=?, address=?, phone=?, image_url=?, issuing_methods=?, issuing_notes=?, working_hours=?, yearly_served_stats=? WHERE id=?')
                        ->execute([
                            $hName, $hCity,
                            $hDist !== '' ? $hDist : null,
                            $hAddr !== '' ? $hAddr : null,
                            $hPhone,
                            $hImg !== '' ? $hImg : null,
                            $methods ? implode(',', $methods) : null,
                            $issuingNotes !== '' ? $issuingNotes : null,
                            $workingHours,
                            $yearlyStats !== '' ? $yearlyStats : null,
                            $hid
                        ]);
                    $pdo->prepare('UPDATE users SET full_name=?, phone=?, city=? WHERE id=?')->execute([$hName, $hPhone, $hCity, (int)$u['id']]);
                    log_activity($pdo, (int)$u['id'], $u['role'], 'hospital_profile_update', 'hospital', $hid, "Updated hospital #$hid profile");
                    flash('success', t('Hospital profile, hours, and issuing methods updated.', 'Xogta isbitaalka, saacadaha, iyo qaababka bixinta waa la cusbooneysiiyey.'));
                } catch (PDOException $e) {
                    flash('error', t('Could not update hospital profile (name may already exist).', 'Waa la cusbooneysiin kari waayey.'));
                }
            }
        } elseif ($action === 'donation_status') {
            $retSec = 'donors';
            if (!consume_form_nonce($_POST['form_nonce'] ?? '')) {
                flash('error', t('Duplicate or expired form submission blocked.', 'Diris ku-celcelis ah waa laga hortagay.'));
            } else {
                $did = (int)($_POST['donation_id'] ?? 0);
                $st = $_POST['status'] ?? '';
                $res = tx_hospital_update_donation($pdo, $hid, $did, $st, (int)$u['id'], $u['role']);
                flash($res['ok'] ? 'success' : 'error', $res['msg']);
            }
        } elseif ($action === 'confirm_blood_given') {
            $retSec = 'orders';
            if (!consume_form_nonce($_POST['form_nonce'] ?? '')) {
                flash('error', t('Duplicate or expired form submission blocked.', 'Diris ku-celcelis ah waa laga hortagay.'));
            } else {
                $prid = (int)($_POST['patient_req_id'] ?? 0);
                $unitsGiven = filter_var($_POST['units_given'] ?? null, FILTER_VALIDATE_INT);
                $res = tx_hospital_issue_order($pdo, $hid, $prid, $unitsGiven === false ? 0 : (int)$unitsGiven, (int)$u['id'], $u['role']);
                flash($res['ok'] ? 'success' : 'error', $res['msg']);
            }
        } elseif ($action === 'patient_req_status') {
            $retSec = 'orders';
            $prid = (int)($_POST['patient_req_id'] ?? 0);
            $st = $_POST['status'] ?? '';
            if ($prid > 0 && in_array($st, ['pending', 'approved', 'declined', 'cancelled'], true)) {
                $stmt = $pdo->prepare('UPDATE hospital_patient_requests SET status=? WHERE id=? AND hospital_id=? AND units_given=0');
                $stmt->execute([$st, $prid, $hid]);
                if ($stmt->rowCount() > 0) {
                    log_activity($pdo, (int)$u['id'], $u['role'], 'order_status', 'hospital_patient_request', $prid, "Order #$prid set to $st");
                    flash('success', t('Patient request status updated.', 'Xaaladda dalabka bukaanka waa la cusbooneysiiyey.'));
                } else {
                    flash('error', t('Cannot change status after units have been supplied.', 'Xaaladda lama beddeli karo marka dhiig horay loo siiyey.'));
                }
            }
        }
    }
    go('dashboard.php?section=' . urlencode($retSec));
}

if ($u['role'] === 'donor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $retSec = 'overview';

    if ($action === 'toggle_availability') {
        $nextAvail = (int)$u['available'] === 1 ? 0 : 1;
        $pdo->prepare('UPDATE users SET available=? WHERE id=?')->execute([$nextAvail, (int)$u['id']]);
        log_activity($pdo, (int)$u['id'], 'donor', 'donor_availability', 'user', (int)$u['id'], "Availability set to $nextAvail");
        flash('success', $nextAvail ? t('You are now Available to donate!', 'Hadda waxaad tahay Diyaar u ah dhiig-bixin!') : t('Availability paused.', 'Diyaar ahaanshahaaga waa la hakiyey.'));
    } elseif ($action === 'donor_publish_offer') {
        $scope = ($_POST['offer_scope'] ?? 'public') === 'hospital' ? 'hospital' : 'public';
        $retSec = $scope === 'hospital' ? 'deposits' : 'offers';
        $dName = trim($_POST['donor_name'] ?? $u['full_name']);
        $dPhone = trim($_POST['donor_phone'] ?? $u['phone']);
        $dEmail = strtolower(trim($_POST['donor_email'] ?? $u['email']));
        $bg = $_POST['blood_group'] ?? ($u['blood_group'] ?? '');
        $city = trim($_POST['city'] ?? $u['city']);
        $district = trim($_POST['district'] ?? '');
        $ageRaw = trim($_POST['age'] ?? ($u['age'] ?? ''));
        $ageVal = $ageRaw === '' ? null : (int)$ageRaw;
        $gender = trim($_POST['gender'] ?? ($u['gender'] ?? ''));
        $address = trim($_POST['address'] ?? ($u['address'] ?? ''));
        $notes = trim($_POST['notes'] ?? '');
        $hid = (int)($_POST['hospital_id'] ?? 0);
        $units = max(1, min(5, (int)($_POST['units'] ?? 1)));
        $prefDate = $_POST['preferred_date'] ?? date('Y-m-d');

        if (!$dName || !$dPhone || !in_array($bg, $groups, true) || !$city) {
            flash('error', t('Name, phone, blood group, and city are required.', 'Magaca, telefoonka, nooca dhiigga, iyo magaalada waa qasab.'));
        } elseif ($scope === 'hospital') {
            if ($hid < 1) {
                flash('error', t('Please select a hospital to send your donation offer.', 'Fadlan dooro isbitaalka aad dhiigga u geynayso.'));
            } else {
                $pdo->prepare(
                    'INSERT INTO hospital_donations(hospital_id,donor_user_id,donor_name,donor_phone,donor_email,donor_city,donor_age,donor_gender,donor_address,blood_group,units,preferred_date,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $hid, (int)$u['id'], $dName, $dPhone, $dEmail ?: null, $city, $ageVal, $gender ?: null,
                    trim($district . ($address ? ' · ' . $address : '')) ?: null, $bg, $units, $prefDate, $notes ?: null
                ]);
                log_activity($pdo, (int)$u['id'], 'donor', 'hospital_deposit_created', 'hospital', $hid, "Donor scheduled {$units}u $bg at hospital #$hid");
                flash('success', t('Your donation offer was sent to the selected hospital!', 'Ballantaada dhiig-dhigista waxaa loo diray isbitaalka aad dooratay!'));
            }
        } else {
            $pdo->prepare(
                'INSERT INTO donor_offers(donor_user_id,donor_name,donor_phone,donor_email,blood_group,city,district,age,gender,address,notes,is_active) VALUES(?,?,?,?,?,?,?,?,?,?,?,1)'
            )->execute([
                (int)$u['id'], $dName, $dPhone, $dEmail ?: null, $bg, $city, $district ?: null,
                $ageVal, $gender ?: null, $address ?: null, $notes ?: null
            ]);
            flash('success', t('Your donor offer is now LIVE on the website!', 'Xogtaada hadda website-ka ayay ku jirtaa!'));
        }
    } elseif ($action === 'toggle_donor_offer') {
        $retSec = 'offers';
        $oid = (int)($_POST['offer_id'] ?? 0);
        if ($oid > 0) {
            $pdo->prepare('UPDATE donor_offers SET is_active = 1 - is_active WHERE id=? AND donor_user_id=?')->execute([$oid, (int)$u['id']]);
            flash('success', t('Offer visibility updated.', 'Muuqaalka deeqdaada waa la beddelay.'));
        }
    } elseif ($action === 'delete_donor_offer') {
        $retSec = 'offers';
        $oid = (int)($_POST['offer_id'] ?? 0);
        if ($oid > 0) {
            $pdo->prepare('DELETE FROM donor_offers WHERE id=? AND donor_user_id=?')->execute([$oid, (int)$u['id']]);
            flash('success', t('Public offer deleted.', 'Deeqdan waa la tirtiray.'));
        }
    } elseif ($action === 'cancel_my_deposit') {
        $retSec = 'deposits';
        $did = (int)($_POST['donation_id'] ?? 0);
        if ($did > 0) {
            $st = $pdo->prepare("UPDATE hospital_donations SET status='cancelled' WHERE id=? AND donor_user_id=? AND status IN ('pending','confirmed')");
            $st->execute([$did, (int)$u['id']]);
            flash($st->rowCount() > 0 ? 'success' : 'error', $st->rowCount() > 0 ? t('Hospital donation appointment cancelled.', 'Ballanta dhiig-dhigista waa la joojiyey.') : t('Cannot cancel a completed donation.', 'Ballan dhammaystiran lama joojin karo.'));
        }
    }
    go('dashboard.php?section=' . urlencode($retSec));
}

if (is_staff_or_above() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $retSec = 'overview';

    if ($action === 'create_broadcast') {
        $retSec = 'alerts';
        $hid = (int)($_POST['hospital_id'] ?? 0) ?: null;
        $bType = $_POST['broadcast_type'] ?? 'hospital_need';
        $bg = $_POST['blood_group'] ?? '';
        $title = trim($_POST['title'] ?? '');
        $msg = trim($_POST['message'] ?? '');
        $loc = trim($_POST['location'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        if (!in_array($bType, ['hospital_need', 'hospital_stock', 'patient_request', 'general'], true)) {
            $bType = 'hospital_need';
        }
        $bgVal = in_array($bg, $groups, true) ? $bg : null;
        if ($title && $msg) {
            $pdo->prepare(
                'INSERT INTO staff_broadcasts(hospital_id,broadcast_type,blood_group,title,message,location,reason,created_by,is_active) VALUES(?,?,?,?,?,?,?,?,1)'
            )->execute([$hid, $bType, $bgVal, $title, $msg, $loc !== '' ? $loc : null, $reason !== '' ? $reason : null, (int)$u['id']]);
            log_activity($pdo, (int)$u['id'], $u['role'], 'broadcast_created', 'staff_broadcast', (int)$pdo->lastInsertId(), "Published alert: $title");
            flash('success', t('Blood alert broadcast published to visitors!', 'Fariinta baahida/keydka dhiigga waa la soo bandhigay!'));
        } else {
            flash('error', t('Title and message are required.', 'Cinwaanka iyo fariinta waa qasab.'));
        }
    } elseif ($action === 'toggle_broadcast') {
        $retSec = 'alerts';
        $bid = (int)($_POST['broadcast_id'] ?? 0);
        if ($bid > 0) {
            $pdo->prepare('UPDATE staff_broadcasts SET is_active = 1 - is_active WHERE id=?')->execute([$bid]);
            flash('success', t('Broadcast visibility updated.', 'Muuqaalka fariinta waa la beddelay.'));
        }
    } elseif ($action === 'delete_broadcast') {
        $retSec = 'alerts';
        $bid = (int)($_POST['broadcast_id'] ?? 0);
        if ($bid > 0) {
            $pdo->prepare('DELETE FROM staff_broadcasts WHERE id=?')->execute([$bid]);
            flash('success', t('Broadcast deleted.', 'Fariinta waa la tirtiray.'));
        }
    } elseif ($action === 'toggle_req_publish') {
        $retSec = 'requests';
        $rid = (int)($_POST['request_id'] ?? 0);
        if ($rid > 0) {
            $pdo->prepare('UPDATE blood_requests SET published_by_staff = 1 - published_by_staff WHERE id=?')->execute([$rid]);
            flash('success', t('Request visibility updated.', 'Muuqaalka codsiga waa la beddelay.'));
        }
    } elseif ($action === 'update_hero_photo' && is_owner()) {
        $retSec = in_array($_POST['ret_section'] ?? '', ['overview', 'settings'], true) ? $_POST['ret_section'] : 'settings';
        $photoUrl = trim($_POST['hero_photo_url'] ?? '');
        if (isset($_POST['clear_hero_photo'])) {
            set_site_setting($pdo, 'hero_photo', '');
            log_activity($pdo, (int)$u['id'], 'owner', 'hero_photo_cleared', 'site_settings', null, 'Cleared homepage hero photo');
            flash('success', t('Hero photo removed.', 'Sawirkii bogga hore waa laga saaray.'));
        } elseif (isset($_POST['use_ready_hero_photo']) && is_file(__DIR__ . '/assets/hero-blood-donation.jpg')) {
            set_site_setting($pdo, 'hero_photo', 'assets/hero-blood-donation.jpg');
            log_activity($pdo, (int)$u['id'], 'owner', 'hero_photo_ready', 'site_settings', null, 'Applied ready hero-blood-donation.jpg photo');
            flash('success', t('Ready hero photo is now live on your website!', 'Sawirkii diyaarka ahaa hadda wuxuu saaran yahay bogga hore ee website-ka!'));
        } elseif (!empty($_FILES['hero_photo_file']['tmp_name']) && is_uploaded_file($_FILES['hero_photo_file']['tmp_name'])) {
            $size = (int)($_FILES['hero_photo_file']['size'] ?? 0);
            $imgInfo = @getimagesize($_FILES['hero_photo_file']['tmp_name']);
            $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $mime = $imgInfo['mime'] ?? '';
            if ($size > 0 && $size <= 5 * 1024 * 1024 && isset($allowedMimes[$mime])) {
                $uploadDir = __DIR__ . '/assets/uploads';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0755, true);
                }
                $destName = 'hero_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
                if (move_uploaded_file($_FILES['hero_photo_file']['tmp_name'], $uploadDir . '/' . $destName)) {
                    set_site_setting($pdo, 'hero_photo', 'assets/uploads/' . $destName);
                    log_activity($pdo, (int)$u['id'], 'owner', 'hero_photo_uploaded', 'site_settings', null, 'Uploaded new hero photo');
                    flash('success', t('Hero photo uploaded and updated!', 'Sawirka bogga hore waa la soo geliyey!'));
                } else {
                    flash('error', t('Could not save uploaded image file.', 'Sawirka lama kaydin karin.'));
                }
            } else {
                flash('error', t('Upload a valid JPG, PNG, WEBP, or GIF image under 5MB.', 'Soo geli sawir sax ah (JPG, PNG, WEBP, GIF) oo ka yar 5MB.'));
            }
        } elseif ($photoUrl !== '') {
            if (!is_safe_image_url($photoUrl)) {
                flash('error', t('Invalid image URL. Use http(s):// or assets/... path.', 'Link-ga sawirku sax ma aha.'));
            } else {
                set_site_setting($pdo, 'hero_photo', $photoUrl);
                log_activity($pdo, (int)$u['id'], 'owner', 'hero_photo_url', 'site_settings', null, 'Updated hero photo URL');
                flash('success', t('Hero photo URL updated!', 'Link-ga sawirka bogga hore waa la kaydiyey!'));
            }
        }
    } elseif ($action === 'update_owner_credentials' && is_owner()) {
        $retSec = 'settings';
        $newUname = strtolower(trim($_POST['owner_username'] ?? ''));
        $newEmail = strtolower(trim($_POST['owner_email'] ?? ''));
        $curPw = $_POST['current_password'] ?? '';
        $newPw = $_POST['owner_password'] ?? '';
        $validUname = (filter_var($newUname, FILTER_VALIDATE_EMAIL) !== false && strlen($newUname) <= 150)
            || preg_match('/^[a-z0-9._-]{3,80}$/', $newUname) === 1;
        if (!$newUname || !$validUname || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            flash('error', t('Valid username or Gmail address and recovery email are required.', 'Username sax ah ama Gmail iyo email waa qasab.'));
        } else {
            try {
                if ($newPw !== '') {
                    if (!password_verify($curPw, $u['password_hash'])) {
                        flash('error', t('Current password is incorrect.', 'Erayga sirta ee hadda jira sax ma aha.'));
                        go('dashboard.php?section=settings');
                    }
                    if (strlen($newPw) < 8) {
                        flash('error', t('New password must be at least 8 characters.', 'Erayga sirta cusub waa inuu ahaadaa ugu yaraan 8 xaraf.'));
                        go('dashboard.php?section=settings');
                    }
                    $pdo->prepare('UPDATE users SET username=?, email=?, password_hash=? WHERE id=?')
                        ->execute([$newUname, $newEmail, password_hash($newPw, PASSWORD_DEFAULT), (int)$u['id']]);
                } else {
                    $pdo->prepare('UPDATE users SET username=?, email=? WHERE id=?')
                        ->execute([$newUname, $newEmail, (int)$u['id']]);
                }
                log_activity($pdo, (int)$u['id'], 'owner', 'owner_credentials_updated', 'user', (int)$u['id'], 'Owner updated sign-in credentials');
                flash('success', t('Owner Sign-In credentials updated!', 'User-ka & Password-ka Owner-ka waa la cusbooneysiiyey!'));
            } catch (PDOException $e) {
                flash('error', t('Username or email is already used by another account.', 'Username-kan ama email-kan akoon kale ayaa isticmaalaya.'));
            }
        }
    } elseif ($action === 'update_smtp_settings' && is_owner()) {
        $retSec = 'settings';
        if (!empty($_POST['clear_smtp'])) {
            set_site_setting($pdo, 'smtp_gmail_user', null);
            set_site_setting($pdo, 'smtp_gmail_app_pass', null);
            log_activity($pdo, (int)$u['id'], 'owner', 'smtp_settings_cleared', 'site_settings', null, 'Owner cleared Gmail SMTP settings');
            flash('success', t('Gmail SMTP settings cleared.', 'Xogta Gmail SMTP waa la tirtiray.'));
        } else {
            $gmailUser = strtolower(trim($_POST['smtp_gmail_user'] ?? ''));
            $appPass = preg_replace('/\s+/', '', (string)($_POST['smtp_gmail_app_pass'] ?? ''));
            if (!filter_var($gmailUser, FILTER_VALIDATE_EMAIL)) {
                flash('error', t('Enter a valid Gmail address for SMTP delivery.', 'Geli cinwaan Gmail sax ah oo fariimaha dira.'));
            } else {
                set_site_setting($pdo, 'smtp_gmail_user', $gmailUser);
                if ($appPass !== '') {
                    set_site_setting($pdo, 'smtp_gmail_app_pass', $appPass);
                }
                log_activity($pdo, (int)$u['id'], 'owner', 'smtp_settings_updated', 'site_settings', null, "Owner updated Gmail SMTP sender ($gmailUser)");
                flash('success', t('Gmail SMTP settings saved! Click "Send Test Email" to verify delivery to your Gmail.', 'Xogta Gmail SMTP waa la kaydiyey! Riix "Send Test Email" si aad u hubiso dirista.'));
            }
        }
    } elseif ($action === 'test_smtp_email' && is_owner()) {
        $retSec = 'settings';
        $testHtml = '<div style="font-family:Arial,sans-serif;padding:18px;border:1px solid #e2e8f0;border-radius:10px">'
            . '<h2 style="color:#10233f;margin-top:0">Somali National Blood System — Gmail SMTP Verified</h2>'
            . '<p>Your Gmail SMTP delivery is working! Forgot Password links and 6-digit verification codes can now be sent directly to your Gmail inbox.</p>'
            . '</div>';
        $res = send_gmail_smtp($pdo, (string)$u['email'], '[SNBDS] Gmail SMTP Test Successful', $testHtml);
        if ($res['ok']) {
            flash('success', t('Test email sent to ' . $u['email'] . '! Check your Gmail inbox.', 'Email tijaabo ah waxaa loo diray ' . $u['email'] . '! Hubi sanduuqa Gmail-kaaga.'));
        } else {
            flash('error', $res['msg']);
        }
    } elseif ($action === 'reset_hospital_password' && is_owner()) {
        $retSec = 'hospitals';
        $uid = (int)($_POST['hospital_user_id'] ?? 0);
        $newPw = (string)($_POST['new_password'] ?? '');
        $wasGenerated = false;
        if (trim($newPw) === '') {
            $newPw = bin2hex(random_bytes(5)) . 'A1';
            $wasGenerated = true;
        }
        if ($uid > 0 && strlen($newPw) >= 8) {
            $st = $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='hospital'");
            $st->execute([password_hash($newPw, PASSWORD_DEFAULT), $uid]);
            if ($st->rowCount() > 0) {
                log_activity($pdo, (int)$u['id'], 'owner', 'hospital_password_reset', 'user', $uid, "Owner reset password for hospital user #$uid");
                flash('success', $wasGenerated
                    ? t("Hospital password reset securely. Share this one-time temporary password once: $newPw", "Password-ka isbitaalka waa la beddelay. Hal mar u sheeg password-kan ku-meel-gaarka ah: $newPw")
                    : t('Hospital password reset securely using password_hash().', 'Password-ka isbitaalka si ammaan ah ayaa loo beddelay.'));
            } else {
                flash('error', t('Hospital user account not found.', 'Akoonka isbitaalka lama helin.'));
            }
        } else {
            flash('error', t('Password must be at least 8 characters.', 'Erayga sirta waa inuu ahaadaa ugu yaraan 8 xaraf.'));
        }
    }
    go('dashboard.php?section=' . urlencode($retSec));
}

$page_title = t('Dashboard', 'Boggaaga');
include 'includes/header.php';
define('SNBDS_DASH_LOADED', true);

if (is_owner()) {
    include __DIR__ . '/includes/dash_owner.php';
} elseif ($u['role'] === 'admin') {
    include __DIR__ . '/includes/dash_admin.php';
} elseif ($u['role'] === 'staff') {
    include __DIR__ . '/includes/dash_staff.php';
} elseif ($u['role'] === 'hospital') {
    include __DIR__ . '/includes/dash_hospital.php';
} elseif ($u['role'] === 'donor') {
    include __DIR__ . '/includes/dash_donor.php';
} else {
    include __DIR__ . '/includes/dash_patient.php';
}

include 'includes/footer.php';

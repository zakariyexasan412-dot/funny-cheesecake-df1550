<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=UTF-8');

function api_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function build_portal_state(PDO $pdo, string $dbHost, string $dbName): array
{
    $meUser = me($pdo);
    $uid = $meUser ? (int)$meUser['id'] : null;
    $role = $meUser ? (string)$meUser['role'] : '';
    $myHospId = ($meUser && !empty($meUser['hospital_id'])) ? (int)$meUser['hospital_id'] : 0;

    // 1. Hospitals + stock + needs
    $hospRows = $pdo->query('SELECT * FROM hospitals ORDER BY id DESC')->fetchAll();
    $stockRows = $pdo->query('SELECT hospital_id, blood_group, units FROM hospital_blood_stock ORDER BY blood_group')->fetchAll();
    $needRows = $pdo->query('SELECT hospital_id, blood_group, units_needed, urgency, notes FROM hospital_blood_needs WHERE units_needed > 0')->fetchAll();

    $stockByHosp = [];
    foreach ($stockRows as $sr) {
        $stockByHosp[(int)$sr['hospital_id']][$sr['blood_group']] = (int)$sr['units'];
    }
    $needsByHosp = [];
    foreach ($needRows as $nr) {
        $needsByHosp[(int)$nr['hospital_id']][$nr['blood_group']] = [
            'units' => (int)$nr['units_needed'],
            'urgency' => (string)$nr['urgency'],
            'notes' => (string)($nr['notes'] ?? ''),
        ];
    }

    $hospitals = [];
    foreach ($hospRows as $hr) {
        $hid = (int)$hr['id'];
        $methodsRaw = trim((string)($hr['issuing_methods'] ?? ''));
        $methodsArr = $methodsRaw !== '' ? array_values(array_filter(array_map('trim', explode(',', $methodsRaw)))) : [];
        $hospitals[] = [
            'id' => $hid,
            'name' => (string)$hr['name'],
            'city' => (string)$hr['city'],
            'district' => (string)($hr['district'] ?? ''),
            'address' => (string)($hr['address'] ?? ''),
            'phone' => (string)($hr['phone'] ?? ''),
            'email' => (string)($hr['email'] ?? ''),
            'image_url' => (string)($hr['image_url'] ?? ''),
            'working_hours' => (string)($hr['working_hours'] ?? ''),
            'yearly_served_stats' => (string)($hr['yearly_served_stats'] ?? ''),
            'issuing_methods' => $methodsArr,
            'issuing_notes' => (string)($hr['issuing_notes'] ?? ''),
            'stock' => (object)($stockByHosp[$hid] ?? []),
            'needs' => (object)($needsByHosp[$hid] ?? []),
        ];
    }

    // 2. People (never expose password_hash!)
    $userRows = $pdo->query(
        'SELECT id, full_name, username, email, phone, role, city, blood_group, available, gender, age, address, hospital_id, created_at
         FROM users ORDER BY id DESC'
    )->fetchAll();
    $people = [];
    foreach ($userRows as $ur) {
        $uRole = (string)$ur['role'];
        $showPrivateContact = is_admin_or_owner() || ($uid !== null && (int)$ur['id'] === $uid) || $uRole === 'donor' || $uRole === 'hospital';
        $sourceLabel = match ($uRole) {
            'owner' => 'System Owner / CEO',
            'staff' => 'System Staff',
            'admin' => 'System Admin',
            'hospital' => 'Hospital Account',
            default => 'Registered User',
        };
        $people[] = [
            'id' => (int)$ur['id'],
            'username' => (string)($ur['username'] ?? ''),
            'name' => (string)$ur['full_name'],
            'email' => $showPrivateContact ? (string)$ur['email'] : '',
            'phone' => $showPrivateContact ? (string)$ur['phone'] : '',
            'city' => (string)$ur['city'],
            'role' => $uRole,
            'blood_group' => (string)($ur['blood_group'] ?? ''),
            'available' => (bool)$ur['available'],
            'age' => $ur['age'] !== null ? (int)$ur['age'] : '',
            'gender' => (string)($ur['gender'] ?? ''),
            'address' => (string)($ur['address'] ?? ''),
            'hospital_id' => $ur['hospital_id'] !== null ? (int)$ur['hospital_id'] : null,
            'source' => $sourceLabel,
            'created_at' => substr((string)$ur['created_at'], 0, 10),
        ];
    }

    // 3. Public & permitted blood_requests
    $reqRows = $pdo->query(
        "SELECT br.*, u.full_name AS requester_name, u.phone AS requester_phone,
                (SELECT rr.donor_id FROM request_responses rr WHERE rr.request_id = br.id AND rr.response = 'accepted' ORDER BY rr.id DESC LIMIT 1) AS accepted_donor_id
         FROM blood_requests br
         LEFT JOIN users u ON u.id = br.patient_id
         ORDER BY br.id DESC"
    )->fetchAll();
    $requests = [];
    foreach ($reqRows as $rr) {
        $isPriv = !empty($rr['is_private']);
        $canView = !$isPriv
            || is_staff_or_above()
            || ($uid !== null && (int)$rr['patient_id'] === $uid)
            || ($role === 'hospital' && (int)$rr['target_hospital_id'] === $myHospId);
        if (!$canView) {
            continue;
        }
        $requests[] = [
            'id' => (int)$rr['id'],
            'patient_id' => (int)$rr['patient_id'],
            'requester_name' => (string)($rr['requester_name'] ?? 'Patient'),
            'requester_phone' => (string)($rr['requester_phone'] ?? ''),
            'blood_group' => (string)$rr['blood_group'],
            'units' => (int)$rr['units'],
            'hospital' => (string)$rr['hospital'],
            'hospital_id' => $rr['target_hospital_id'] !== null ? (int)$rr['target_hospital_id'] : null,
            'city' => (string)$rr['city'],
            'location' => (string)($rr['location'] ?? ''),
            'reason' => (string)($rr['reason'] ?? ''),
            'needed_date' => (string)$rr['needed_date'],
            'urgency' => (string)$rr['urgency'],
            'notes' => (string)($rr['notes'] ?? ''),
            'is_private' => $isPriv,
            'published_by_staff' => (bool)$rr['published_by_staff'],
            'status' => (string)$rr['status'],
            'accepted_donor_id' => $rr['accepted_donor_id'] !== null ? (int)$rr['accepted_donor_id'] : null,
            'helper_note' => '',
        ];
    }

    // 4. Donor offers
    $offerRows = $pdo->query('SELECT * FROM donor_offers ORDER BY id DESC')->fetchAll();
    $donorOffers = [];
    foreach ($offerRows as $or) {
        $donorOffers[] = [
            'id' => (int)$or['id'],
            'donor_user_id' => $or['donor_user_id'] !== null ? (int)$or['donor_user_id'] : null,
            'donor_name' => (string)$or['donor_name'],
            'donor_phone' => (string)$or['donor_phone'],
            'donor_email' => (string)($or['donor_email'] ?? ''),
            'blood_group' => (string)$or['blood_group'],
            'city' => (string)$or['city'],
            'district' => (string)($or['district'] ?? ''),
            'age' => $or['age'] !== null ? (int)$or['age'] : '',
            'gender' => (string)($or['gender'] ?? ''),
            'address' => (string)($or['address'] ?? ''),
            'notes' => (string)($or['notes'] ?? ''),
            'is_active' => (bool)$or['is_active'],
            'created_at' => substr((string)$or['created_at'], 0, 10),
        ];
    }

    // 5. Staff broadcasts
    $bcRows = $pdo->query('SELECT * FROM staff_broadcasts ORDER BY id DESC')->fetchAll();
    $staffBroadcasts = [];
    foreach ($bcRows as $br) {
        $staffBroadcasts[] = [
            'id' => (int)$br['id'],
            'hospital_id' => $br['hospital_id'] !== null ? (int)$br['hospital_id'] : null,
            'broadcast_type' => (string)$br['broadcast_type'],
            'blood_group' => (string)($br['blood_group'] ?? ''),
            'title' => (string)$br['title'],
            'message' => (string)$br['message'],
            'location' => (string)($br['location'] ?? ''),
            'reason' => (string)($br['reason'] ?? ''),
            'is_active' => (bool)$br['is_active'],
            'created_at' => substr((string)$br['created_at'], 0, 10),
        ];
    }

    // 6. Hospital donations
    $hdRows = $pdo->query('SELECT * FROM hospital_donations ORDER BY id DESC')->fetchAll();
    $hospitalDonations = [];
    foreach ($hdRows as $hd) {
        $canView = is_staff_or_above()
            || ($role === 'hospital' && (int)$hd['hospital_id'] === $myHospId)
            || ($uid !== null && (int)$hd['donor_user_id'] === $uid);
        if (!$canView) {
            continue;
        }
        $hospitalDonations[] = [
            'id' => (int)$hd['id'],
            'hospital_id' => (int)$hd['hospital_id'],
            'donor_user_id' => $hd['donor_user_id'] !== null ? (int)$hd['donor_user_id'] : null,
            'donor_name' => (string)$hd['donor_name'],
            'donor_phone' => (string)$hd['donor_phone'],
            'donor_email' => (string)($hd['donor_email'] ?? ''),
            'donor_city' => (string)($hd['donor_city'] ?? ''),
            'donor_district' => (string)($hd['donor_address'] ?? ''),
            'donor_age' => $hd['donor_age'] !== null ? (int)$hd['donor_age'] : '',
            'donor_gender' => (string)($hd['donor_gender'] ?? ''),
            'blood_group' => (string)$hd['blood_group'],
            'units' => (int)$hd['units'],
            'preferred_date' => (string)$hd['preferred_date'],
            'notes' => (string)($hd['notes'] ?? ''),
            'confirmed_donor' => true,
            'status' => (string)$hd['status'],
            'created_at' => substr((string)$hd['created_at'], 0, 10),
        ];
    }

    // 7. Hospital patient orders
    $hprRows = $pdo->query('SELECT * FROM hospital_patient_requests ORDER BY id DESC')->fetchAll();
    $hospitalPatientOrders = [];
    foreach ($hprRows as $ho) {
        $isPriv = !empty($ho['is_private']);
        $isConfirmed = in_array((string)$ho['status'], ['partial', 'fulfilled'], true) && (int)$ho['units_given'] > 0;
        $canView = !$isPriv
            || $isConfirmed
            || is_staff_or_above()
            || ($role === 'hospital' && (int)$ho['hospital_id'] === $myHospId)
            || ($uid !== null && (int)$ho['patient_user_id'] === $uid);
        if (!$canView) {
            continue;
        }
        $hospitalPatientOrders[] = [
            'id' => (int)$ho['id'],
            'hospital_id' => (int)$ho['hospital_id'],
            'patient_user_id' => $ho['patient_user_id'] !== null ? (int)$ho['patient_user_id'] : null,
            'patient_name' => (string)$ho['patient_name'],
            'patient_phone' => ($role === 'hospital' || is_staff_or_above() || ($uid !== null && (int)$ho['patient_user_id'] === $uid)) ? (string)$ho['patient_phone'] : '',
            'patient_email' => ($role === 'hospital' || is_staff_or_above() || ($uid !== null && (int)$ho['patient_user_id'] === $uid)) ? (string)($ho['patient_email'] ?? '') : '',
            'patient_city' => (string)($ho['patient_city'] ?? ''),
            'patient_address' => (string)($ho['patient_address'] ?? ''),
            'reason' => (string)($ho['reason'] ?? ''),
            'blood_group' => (string)$ho['blood_group'],
            'units' => (int)$ho['units'],
            'units_given' => (int)$ho['units_given'],
            'issuing_method' => (string)($ho['issuing_method'] ?? 'Direct Blood Bank Pickup'),
            'urgency' => (string)$ho['urgency'],
            'needed_date' => (string)$ho['needed_date'],
            'notes' => (string)($ho['notes'] ?? ''),
            'is_private' => $isPriv,
            'status' => (string)$ho['status'],
            'confirmed_at' => $ho['confirmed_at'] ? substr((string)$ho['confirmed_at'], 0, 10) : '',
            'created_at' => substr((string)$ho['created_at'], 0, 10),
        ];
    }

    // 8. Questions
    $qRows = $pdo->query('SELECT * FROM user_questions ORDER BY id DESC')->fetchAll();
    $questions = [];
    foreach ($qRows as $qr) {
        $questions[] = [
            'id' => (int)$qr['id'],
            'name' => (string)$qr['sender_name'],
            'phone' => is_staff_or_above() ? (string)($qr['sender_phone'] ?? '') : '',
            'email' => is_staff_or_above() ? (string)($qr['sender_email'] ?? '') : '',
            'subject' => (string)$qr['subject'],
            'question' => (string)$qr['question'],
            'reply' => (string)($qr['admin_reply'] ?? ''),
            'status' => (string)$qr['status'],
            'created_at' => substr((string)$qr['created_at'], 0, 10),
        ];
    }

    $heroPhotoRaw = get_site_setting($pdo, 'hero_photo', '');
    $heroPhoto = is_safe_image_url($heroPhotoRaw) ? $heroPhotoRaw : '';

    return [
        'dbConnected' => true,
        'dbHost' => $dbHost,
        'dbName' => $dbName,
        'currentUserId' => $uid,
        'heroPhotoUrl' => $heroPhoto,
        'smtpUser' => is_owner() ? (string)(getenv('SNBDS_GMAIL_USER') ?: get_site_setting($pdo, 'smtp_gmail_user')) : '',
        'smtpHasPass' => is_owner() ? gmail_smtp_is_configured($pdo) : false,
        'hospitals' => $hospitals,
        'people' => $people,
        'requests' => $requests,
        'donorOffers' => $donorOffers,
        'staffBroadcasts' => $staffBroadcasts,
        'hospitalDonations' => $hospitalDonations,
        'hospitalPatientOrders' => $hospitalPatientOrders,
        'questions' => $questions,
    ];
}

$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? 'bootstrap'));
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'bootstrap') {
    api_json(['ok' => true, 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(['ok' => false, 'msg' => 'Method not allowed'], 405);
}

$input = $_POST;
$rawJson = file_get_contents('php://input');
if ($rawJson !== false && $rawJson !== '' && str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    $decoded = json_decode($rawJson, true);
    if (is_array($decoded)) {
        $input = array_merge($input, $decoded);
    }
}
$action = trim((string)($input['action'] ?? ''));
$groups = blood_groups();
$issuingOpts = hospital_issuing_options();
$u = me($pdo);

try {
    switch ($action) {
        case 'bootstrap':
            api_json(['ok' => true, 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'login':
            $ident = strtolower(trim((string)($input['identifier'] ?? '')));
            $pw = (string)($input['password'] ?? '');
            $st = $pdo->prepare('SELECT * FROM users WHERE LOWER(username)=? OR LOWER(email)=? LIMIT 1');
            $st->execute([$ident, $ident]);
            $found = $st->fetch();
            if (!$found || !password_verify($pw, (string)$found['password_hash'])) {
                log_activity($pdo, null, 'guest', 'login_failed', 'user', null, 'API failed login for: ' . substr($ident, 0, 80));
                api_json(['ok' => false, 'msg' => t('Username/Email or password is incorrect.', 'Username/Email ama erayga sirta ahi waa khalad.')]);
            }
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$found['id'];
            $_SESSION['role'] = (string)$found['role'];
            $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([(int)$found['id']]);
            log_activity($pdo, (int)$found['id'], (string)$found['role'], 'user_login', 'user', (int)$found['id'], 'Signed in via portal');
            api_json([
                'ok' => true,
                'msg' => t('Welcome back, ', 'Ku soo dhawoow, ') . $found['full_name'] . '!',
                'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)
            ]);

        case 'logout':
            if ($u) {
                log_activity($pdo, (int)$u['id'], (string)$u['role'], 'user_logout', 'user', (int)$u['id'], 'User logged out');
            }
            $_SESSION = [];
            session_regenerate_id(true);
            api_json(['ok' => true, 'msg' => t('You have logged out.', 'Waad ka baxday akoonka.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'register_person':
        case 'portal_register_person':
            $name = trim((string)($input['name'] ?? ''));
            $username = strtolower(trim((string)($input['username'] ?? '')));
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $phone = trim((string)($input['phone'] ?? ''));
            $city = trim((string)($input['city'] ?? 'Mogadishu'));
            $role = trim((string)($input['role'] ?? 'donor'));
            $bg = trim((string)($input['blood_group'] ?? ''));
            $pw = (string)($input['password'] ?? '');
            $age = trim((string)($input['age'] ?? ''));
            $gender = trim((string)($input['gender'] ?? ''));
            $address = trim((string)($input['address'] ?? ''));
            $available = isset($input['available']) ? (!empty($input['available']) ? 1 : 0) : 1;
            $publishDonor = !empty($input['publish_donor']);

            if ($pw === '' && $action === 'portal_register_person') {
                $pw = '12345678';
            }
            $ageVal = $age === '' ? null : (int)$age;
            $genderVal = in_array($gender, ['Male', 'Female', 'Other'], true) ? $gender : null;
            $bgVal = in_array($bg, $groups, true) ? $bg : null;
            $allowedRoles = ($u && is_admin_or_owner()) ? ['donor', 'patient', 'staff', 'admin'] : ['donor', 'patient'];

            if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$phone || !$city || !in_array($role, $allowedRoles, true) || strlen($pw) < 8 || ($role === 'donor' && !$bgVal)) {
                api_json(['ok' => false, 'msg' => t('Fill all required fields. Donors must select a blood group and password needs 8+ chars.', 'Buuxi dhammaan meelaha muhiimka ah, nooca dhiigga dhiig-bixiyaha, iyo password 8+ xaraf ah.')]);
            }

            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO users(full_name,username,email,phone,password_hash,role,city,blood_group,available,gender,age,address,registered_by)
                     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $name,
                    $username !== '' ? $username : null,
                    $email,
                    $phone,
                    password_hash($pw, PASSWORD_DEFAULT),
                    $role,
                    $city,
                    $bgVal,
                    $available,
                    $genderVal,
                    $ageVal,
                    $address !== '' ? $address : null,
                    $u ? (int)$u['id'] : null,
                ]);
                $newUid = (int)$pdo->lastInsertId();
                if ($role === 'donor' && $available && $publishDonor) {
                    $pdo->prepare(
                        'INSERT INTO donor_offers(donor_user_id,donor_name,donor_phone,donor_email,blood_group,city,district,age,gender,address,notes,is_active)
                         VALUES(?,?,?,?,?,?,?,?,?,?,?,1)'
                    )->execute([
                        $newUid, $name, $phone, $email, $bgVal, $city,
                        $address !== '' ? $address : null,
                        $ageVal, $genderVal,
                        $address !== '' ? $address : null,
                        $address !== '' ? $address : t('Available for blood donation', 'Diyaar u ah dhiig-bixin'),
                    ]);
                }
                $pdo->commit();
                if ($action === 'register_person') {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $newUid;
                    $_SESSION['role'] = $role;
                }
                api_json([
                    'ok' => true,
                    'msg' => t('Account saved in MySQL database successfully!', 'Akoonka si guul ah ayaa loogu kaydiyey database-ka MySQL!'),
                    'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)
                ]);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_json(['ok' => false, 'msg' => t('This email or username is already registered.', 'Email-kan ama Username-kan horay ayaa loo diiwaangeliyey.')]);
            }

        case 'register_hospital':
            $hName = trim((string)($input['hospital_name'] ?? ''));
            $city = trim((string)($input['city'] ?? 'Mogadishu'));
            $district = trim((string)($input['district'] ?? ''));
            $address = trim((string)($input['address'] ?? ''));
            $phone = trim((string)($input['phone'] ?? ''));
            $username = strtolower(trim((string)($input['username'] ?? '')));
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $pw = (string)($input['password'] ?? '');
            $hours = trim((string)($input['working_hours'] ?? '24/7 Emergency Blood Bank'));
            $served = trim((string)($input['yearly_served_stats'] ?? 'Newly registered blood bank'));
            $img = trim((string)($input['image_url'] ?? ''));
            $notes = trim((string)($input['issuing_notes'] ?? ''));
            $methodsRaw = is_array($input['issuing_methods'] ?? null) ? $input['issuing_methods'] : [];
            $methods = array_values(array_intersect($methodsRaw, array_keys($issuingOpts)));

            if ($img !== '' && !is_safe_image_url($img)) {
                api_json(['ok' => false, 'msg' => t('Invalid hospital image URL.', 'Link-ga sawirku sax ma aha.')]);
            }
            if (!$hName || !$city || !$phone || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 8 || empty($methods)) {
                api_json(['ok' => false, 'msg' => t('Complete all hospital fields, valid email, password (8+ chars), and issuing methods.', 'Buuxi dhammaan xogta isbitaalka, email sax ah, password 8+ xaraf, iyo qaababka bixinta.')]);
            }
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO users(full_name,username,email,phone,password_hash,role,city,address,available) VALUES(?,?,?,?,?,?,?,?,1)'
                )->execute([$hName, $username !== '' ? $username : null, $email, $phone, password_hash($pw, PASSWORD_DEFAULT), 'hospital', $city, $address !== '' ? $address : null]);
                $newUid = (int)$pdo->lastInsertId();

                $pdo->prepare(
                    'INSERT INTO hospitals(name,city,district,address,phone,email,working_hours,yearly_served_stats,image_url,issuing_methods,issuing_notes,owner_user_id)
                     VALUES(?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $hName, $city, $district !== '' ? $district : null, $address !== '' ? $address : null,
                    $phone, $email, $hours, $served, $img !== '' ? $img : null, implode(',', $methods), $notes !== '' ? $notes : null, $newUid
                ]);
                $hid = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE users SET hospital_id=? WHERE id=?')->execute([$hid, $newUid]);
                $pdo->commit();
                log_activity($pdo, $newUid, 'hospital', 'hospital_registered', 'hospital', $hid, "Registered hospital $hName via portal");
                session_regenerate_id(true);
                $_SESSION['user_id'] = $newUid;
                $_SESSION['role'] = 'hospital';
                api_json([
                    'ok' => true,
                    'msg' => t('Hospital registered in MySQL database!', 'Isbitaalka waxaa lagu diiwaangeliyey database-ka MySQL!'),
                    'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)
                ]);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_json(['ok' => false, 'msg' => t('Hospital name, username, or email already exists.', 'Magaca isbitaalka, username ama email-kan horay ayuu u jiray.')]);
            }

        case 'hosp_add_stock':
        case 'hosp_set_stock':
            if (!$u || $u['role'] !== 'hospital' || empty($u['hospital_id'])) {
                api_json(['ok' => false, 'msg' => 'Hospital access required'], 403);
            }
            $hid = (int)$u['hospital_id'];
            $bg = (string)($input['blood_group'] ?? '');
            $units = filter_var($input['units'] ?? null, FILTER_VALIDATE_INT);
            $res = $action === 'hosp_add_stock'
                ? tx_hospital_add_stock($pdo, $hid, $bg, $units === false ? -1 : (int)$units, (int)$u['id'], 'hospital')
                : tx_hospital_set_stock($pdo, $hid, $bg, $units === false ? -1 : (int)$units, (int)$u['id'], 'hospital');
            api_json(['ok' => $res['ok'], 'msg' => $res['msg'], 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'hosp_update_need':
            if (!$u || $u['role'] !== 'hospital' || empty($u['hospital_id'])) {
                api_json(['ok' => false, 'msg' => 'Hospital access required'], 403);
            }
            $hid = (int)$u['hospital_id'];
            $bg = (string)($input['blood_group'] ?? '');
            $units = filter_var($input['units'] ?? null, FILTER_VALIDATE_INT);
            $urgency = (string)($input['urgency'] ?? 'urgent');
            $notes = trim((string)($input['notes'] ?? ''));
            if (!in_array($bg, $groups, true) || $units === false || $units < 0 || $units > 10000 || !in_array($urgency, ['routine', 'urgent', 'emergency'], true)) {
                api_json(['ok' => false, 'msg' => t('Invalid blood need values.', 'Xogta baahida dhiigga sax ma aha.')]);
            }
            if ((int)$units === 0) {
                $pdo->prepare('DELETE FROM hospital_blood_needs WHERE hospital_id=? AND blood_group=?')->execute([$hid, $bg]);
            } else {
                $pdo->prepare(
                    'INSERT INTO hospital_blood_needs(hospital_id,blood_group,units_needed,urgency,notes,updated_at) VALUES(?,?,?,?,?,NOW())
                     ON DUPLICATE KEY UPDATE units_needed=VALUES(units_needed),urgency=VALUES(urgency),notes=VALUES(notes),updated_at=NOW()'
                )->execute([$hid, $bg, (int)$units, $urgency, $notes !== '' ? $notes : null]);
            }
            api_json(['ok' => true, 'msg' => t('Blood need saved in database!', 'Baahida dhiigga waa lagu kaydiyey database-ka!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'hosp_update_methods':
            if (!$u || $u['role'] !== 'hospital' || empty($u['hospital_id'])) {
                api_json(['ok' => false, 'msg' => 'Hospital access required'], 403);
            }
            $hid = (int)$u['hospital_id'];
            $hours = trim((string)($input['working_hours'] ?? ''));
            $stats = trim((string)($input['yearly_served_stats'] ?? ''));
            $notes = trim((string)($input['issuing_notes'] ?? ''));
            $methodsRaw = is_array($input['issuing_methods'] ?? null) ? $input['issuing_methods'] : [];
            $methods = array_values(array_intersect($methodsRaw, array_keys($issuingOpts)));
            $pdo->prepare('UPDATE hospitals SET working_hours=?, yearly_served_stats=?, issuing_methods=?, issuing_notes=? WHERE id=?')
                ->execute([$hours !== '' ? $hours : null, $stats !== '' ? $stats : null, $methods ? implode(',', $methods) : null, $notes !== '' ? $notes : null, $hid]);
            api_json(['ok' => true, 'msg' => t('Hospital settings saved!', 'Xogta isbitaalka waa la kaydiyey!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'hosp_donation_status':
            if (!$u || $u['role'] !== 'hospital' || empty($u['hospital_id'])) {
                api_json(['ok' => false, 'msg' => 'Hospital access required'], 403);
            }
            $res = tx_hospital_update_donation($pdo, (int)$u['hospital_id'], (int)($input['donation_id'] ?? 0), (string)($input['status'] ?? ''), (int)$u['id'], 'hospital');
            api_json(['ok' => $res['ok'], 'msg' => $res['msg'], 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'hosp_confirm_order':
            if (!$u || $u['role'] !== 'hospital' || empty($u['hospital_id'])) {
                api_json(['ok' => false, 'msg' => 'Hospital access required'], 403);
            }
            $res = tx_hospital_issue_order($pdo, (int)$u['hospital_id'], (int)($input['order_id'] ?? 0), (int)($input['units_given'] ?? 0), (int)$u['id'], 'hospital');
            api_json(['ok' => $res['ok'], 'msg' => $res['msg'], 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'hosp_order_status':
            if (!$u || $u['role'] !== 'hospital' || empty($u['hospital_id'])) {
                api_json(['ok' => false, 'msg' => 'Hospital access required'], 403);
            }
            $stVal = (string)($input['status'] ?? '');
            $oid = (int)($input['order_id'] ?? 0);
            if (!in_array($stVal, ['pending', 'approved', 'declined', 'cancelled'], true)) {
                api_json(['ok' => false, 'msg' => t('Invalid order status.', 'Xaalad sax ma aha.')]);
            }
            $cur = $pdo->prepare('SELECT status, units_given FROM hospital_patient_requests WHERE id=? AND hospital_id=?');
            $cur->execute([$oid, (int)$u['hospital_id']]);
            $row = $cur->fetch();
            if (!$row || (int)$row['units_given'] > 0) {
                api_json(['ok' => false, 'msg' => t('Cannot override an order with supplied blood units.', 'Dalab dhiig la siiyey lama beddeli karo.')]);
            }
            $pdo->prepare('UPDATE hospital_patient_requests SET status=? WHERE id=? AND hospital_id=?')->execute([$stVal, $oid, (int)$u['hospital_id']]);
            api_json(['ok' => true, 'msg' => t('Order status updated.', 'Xaaladda dalabka waa la cusbooneysiiyey.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'toggle_availability':
            if (!$u) {
                api_json(['ok' => false, 'msg' => 'Login required'], 401);
            }
            $nextAvail = $u['available'] ? 0 : 1;
            $pdo->prepare('UPDATE users SET available=? WHERE id=?')->execute([$nextAvail, (int)$u['id']]);
            api_json(['ok' => true, 'msg' => t('Availability updated.', 'Xaaladdaada waa la cusbooneysiiyey.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'accept_request':
            if (!$u) {
                api_json(['ok' => false, 'msg' => 'Please sign in first.'], 401);
            }
            $reqId = (int)($input['request_id'] ?? 0);
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id, blood_group, status FROM blood_requests WHERE id=? FOR UPDATE");
            $st->execute([$reqId]);
            $req = $st->fetch();
            if (!$req || $req['status'] !== 'pending') {
                $pdo->rollBack();
                api_json(['ok' => false, 'msg' => t('Request is no longer pending.', 'Codsigan hadda ma furma.')]);
            }
            $pdo->prepare("INSERT INTO request_responses(request_id,donor_id,response) VALUES(?,?, 'accepted') ON DUPLICATE KEY UPDATE response='accepted'")->execute([$reqId, (int)$u['id']]);
            $pdo->prepare("UPDATE blood_requests SET status='accepted' WHERE id=?")->execute([$reqId]);
            $pdo->commit();
            api_json(['ok' => true, 'msg' => t('Thank you! Request accepted in database.', 'Mahadsanid! Waa la kaydiyey inaad caawinayso.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'submit_blood_request':
            $scope = (string)($input['scope'] ?? 'public');
            $hid = (int)($input['hospital_id'] ?? 0);
            $hRow = $pdo->prepare('SELECT * FROM hospitals WHERE id=?');
            $hRow->execute([$hid]);
            $hosp = $hRow->fetch();
            if (!$hosp) {
                api_json(['ok' => false, 'msg' => t('Please select a hospital.', 'Fadlan dooro isbitaal.')]);
            }
            $reqName = trim((string)($input['requester_name'] ?? ($u['full_name'] ?? '')));
            $reqPhone = trim((string)($input['requester_phone'] ?? ($u['phone'] ?? '')));
            $bg = (string)($input['blood_group'] ?? '');
            $units = max(1, min(20, (int)($input['units'] ?? 1)));
            $city = trim((string)($input['city'] ?? $hosp['city']));
            $location = trim((string)($input['location'] ?? ''));
            $reason = trim((string)($input['reason'] ?? ''));
            $neededDate = trim((string)($input['needed_date'] ?? date('Y-m-d')));
            $urgency = in_array((string)($input['urgency'] ?? 'urgent'), ['routine', 'urgent', 'emergency'], true) ? (string)$input['urgency'] : 'urgent';

            if (!$reqName || !$reqPhone || !in_array($bg, $groups, true)) {
                api_json(['ok' => false, 'msg' => t('Name, phone, and blood group are required.', 'Magaca, telefoonka, iyo nooca dhiigga waa qasab.')]);
            }

            if ($scope === 'private') {
                $pdo->prepare(
                    'INSERT INTO hospital_patient_requests(hospital_id,patient_user_id,patient_name,patient_phone,patient_email,patient_city,patient_address,reason,blood_group,units,issuing_method,urgency,needed_date,notes,is_private)
                     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)'
                )->execute([
                    $hid, $u ? (int)$u['id'] : null, $reqName, $reqPhone, $u ? $u['email'] : null,
                    $city, $location, $reason, $bg, $units, 'Direct Blood Bank Pickup', $urgency, $neededDate, $location
                ]);
                api_json(['ok' => true, 'msg' => t("Private request saved and sent ONLY to {$hosp['name']}.", "Codsiga gaarka ah waxaa loo diray KELIYA {$hosp['name']}."), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);
            }

            // Ensure patient_id FK for blood_requests (create or lookup guest patient if needed)
            $patientUid = $u ? (int)$u['id'] : 0;
            if ($patientUid === 0) {
                $chk = $pdo->prepare('SELECT id FROM users WHERE phone=? LIMIT 1');
                $chk->execute([$reqPhone]);
                $patientUid = (int)$chk->fetchColumn();
                if ($patientUid === 0) {
                    $guestEmail = 'req_' . bin2hex(random_bytes(5)) . '@guest.snbds.local';
                    $pdo->prepare('INSERT INTO users(full_name,email,phone,password_hash,role,city,available) VALUES(?,?,?,?,?,?,0)')
                        ->execute([$reqName, $guestEmail, $reqPhone, password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'patient', $city]);
                    $patientUid = (int)$pdo->lastInsertId();
                }
            }
            $pdo->prepare(
                'INSERT INTO blood_requests(patient_id,target_hospital_id,blood_group,units,hospital,hospital_image,city,location,reason,needed_date,urgency,is_private,published_by_staff)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,0,1)'
            )->execute([$patientUid, $hid, $bg, $units, $hosp['name'], $hosp['image_url'] ?? null, $city, $location, $reason, $neededDate, $urgency]);
            api_json(['ok' => true, 'msg' => t("Blood request is now LIVE in MySQL & on the website!", "Codsigaagu hadda wuxuu ku jiraa database-ka & website-ka!"), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'submit_donor_offer':
            $scope = (string)($input['scope'] ?? 'public');
            $hid = (int)($input['hospital_id'] ?? 0);
            $name = trim((string)($input['name'] ?? ''));
            $phone = trim((string)($input['phone'] ?? ''));
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $bg = (string)($input['blood_group'] ?? '');
            $city = trim((string)($input['city'] ?? 'Mogadishu'));
            $district = trim((string)($input['district'] ?? ''));
            $age = trim((string)($input['age'] ?? '')) !== '' ? (int)$input['age'] : null;
            $gender = trim((string)($input['gender'] ?? ''));
            $notes = trim((string)($input['notes'] ?? ''));
            $prefDate = trim((string)($input['preferred_date'] ?? date('Y-m-d')));
            $units = max(1, min(5, (int)($input['units'] ?? 1)));
            $alsoPublic = !empty($input['also_public']);

            if (!$name || !$phone || !in_array($bg, $groups, true)) {
                api_json(['ok' => false, 'msg' => t('Name, phone, and blood group are required.', 'Magaca, telefoonka, iyo nooca dhiigga waa qasab.')]);
            }

            if ($scope === 'hospital') {
                $pdo->prepare(
                    'INSERT INTO hospital_donations(hospital_id,donor_user_id,donor_name,donor_phone,donor_email,donor_city,donor_age,donor_gender,donor_address,blood_group,units,preferred_date,notes,status)
                     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([$hid, $u ? (int)$u['id'] : null, $name, $phone, $email !== '' ? $email : null, $city, $age, $gender !== '' ? $gender : null, $district !== '' ? $district : null, $bg, $units, $prefDate, $notes !== '' ? $notes : $district, 'pending']);
            }
            if ($scope === 'public' || $alsoPublic) {
                $pdo->prepare(
                    'INSERT INTO donor_offers(donor_user_id,donor_name,donor_phone,donor_email,blood_group,city,district,age,gender,address,notes,is_active)
                     VALUES(?,?,?,?,?,?,?,?,?,?,?,1)'
                )->execute([$u ? (int)$u['id'] : null, $name, $phone, $email !== '' ? $email : null, $bg, $city, $district !== '' ? $district : null, $age, $gender !== '' ? $gender : null, $district !== '' ? $district : null, $notes !== '' ? $notes : t('Ready to donate', 'Diyaar u ah dhiig-bixin')]);
            }
            api_json(['ok' => true, 'msg' => t('Saved in MySQL database!', 'Xogtaada waa lagu kaydiyey database-ka MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'submit_hospital_order':
            $hid = (int)($input['hospital_id'] ?? 0);
            $pName = trim((string)($input['patient_name'] ?? ''));
            $pPhone = trim((string)($input['patient_phone'] ?? ''));
            $pEmail = strtolower(trim((string)($input['patient_email'] ?? '')));
            $pCity = trim((string)($input['patient_city'] ?? 'Mogadishu'));
            $pAddress = trim((string)($input['patient_address'] ?? ''));
            $reason = trim((string)($input['reason'] ?? ''));
            $bg = (string)($input['blood_group'] ?? '');
            $units = max(1, min(20, (int)($input['units'] ?? 1)));
            $method = trim((string)($input['issuing_method'] ?? 'Direct Blood Bank Pickup'));
            $urgency = in_array((string)($input['urgency'] ?? 'urgent'), ['routine', 'urgent', 'emergency'], true) ? (string)$input['urgency'] : 'urgent';
            $neededDate = trim((string)($input['needed_date'] ?? date('Y-m-d')));
            $isPriv = !empty($input['is_private']) ? 1 : 0;
            $pw = (string)($input['password'] ?? '');

            if (!$pName || !$pPhone || !filter_var($pEmail, FILTER_VALIDATE_EMAIL) || !in_array($bg, $groups, true)) {
                api_json(['ok' => false, 'msg' => t('Please enter valid patient details and email.', 'Fadlan geli xogta bukaanka iyo email sax ah.')]);
            }

            $patientUid = $u ? (int)$u['id'] : 0;
            if ($patientUid === 0) {
                $chk = $pdo->prepare('SELECT id, role FROM users WHERE LOWER(email)=? LIMIT 1');
                $chk->execute([$pEmail]);
                $ex = $chk->fetch();
                if ($ex) {
                    $patientUid = (int)$ex['id'];
                } else {
                    $usePw = strlen($pw) >= 8 ? $pw : '12345678';
                    $pdo->prepare('INSERT INTO users(full_name,email,phone,password_hash,role,city,blood_group,available,address) VALUES(?,?,?,?,?,?,?,0,?)')
                        ->execute([$pName, $pEmail, $pPhone, password_hash($usePw, PASSWORD_DEFAULT), 'patient', $pCity, $bg, $pAddress !== '' ? $pAddress : null]);
                    $patientUid = (int)$pdo->lastInsertId();
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $patientUid;
                    $_SESSION['role'] = 'patient';
                }
            }
            $pdo->prepare(
                'INSERT INTO hospital_patient_requests(hospital_id,patient_user_id,patient_name,patient_phone,patient_email,patient_city,patient_address,reason,blood_group,units,issuing_method,urgency,needed_date,notes,is_private)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([$hid, $patientUid, $pName, $pPhone, $pEmail, $pCity, $pAddress, $reason, $bg, $units, $method, $urgency, $neededDate, $pAddress, $isPriv]);
            api_json(['ok' => true, 'msg' => t('Registered & blood order saved to MySQL database!', 'Isbitaalka ayaad iska diiwaangelisay, dalabkaaguna MySQL ayuu galay!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'create_broadcast':
            if (!$u || !is_staff_or_above()) {
                api_json(['ok' => false, 'msg' => 'Staff access required'], 403);
            }
            $hid = !empty($input['hospital_id']) ? (int)$input['hospital_id'] : null;
            $type = in_array((string)($input['broadcast_type'] ?? ''), ['hospital_need', 'hospital_stock', 'patient_request', 'general'], true) ? (string)$input['broadcast_type'] : 'hospital_need';
            $bg = in_array((string)($input['blood_group'] ?? ''), $groups, true) ? (string)$input['blood_group'] : null;
            $pdo->prepare('INSERT INTO staff_broadcasts(hospital_id,broadcast_type,blood_group,title,message,location,reason,created_by,is_active) VALUES(?,?,?,?,?,?,?,?,1)')
                ->execute([$hid, $type, $bg, trim((string)$input['title']), trim((string)$input['message']), trim((string)($input['location'] ?? '')), trim((string)($input['reason'] ?? '')), (int)$u['id']]);
            api_json(['ok' => true, 'msg' => t('Broadcast published!', 'Fariinta waa la soo bandhigay!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'toggle_broadcast':
            if (!$u || !is_staff_or_above()) {
                api_json(['ok' => false, 'msg' => 'Staff access required'], 403);
            }
            $pdo->prepare('UPDATE staff_broadcasts SET is_active = 1 - is_active WHERE id=?')->execute([(int)($input['id'] ?? 0)]);
            api_json(['ok' => true, 'msg' => t('Visibility updated.', 'Muuqaalka waa la beddelay.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'delete_broadcast':
            if (!$u || !is_staff_or_above()) {
                api_json(['ok' => false, 'msg' => 'Staff access required'], 403);
            }
            $pdo->prepare('DELETE FROM staff_broadcasts WHERE id=?')->execute([(int)($input['id'] ?? 0)]);
            api_json(['ok' => true, 'msg' => t('Deleted.', 'Waa la tirtiray.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'toggle_req_publish':
            if (!$u || !is_staff_or_above()) {
                api_json(['ok' => false, 'msg' => 'Staff access required'], 403);
            }
            $pdo->prepare('UPDATE blood_requests SET published_by_staff = 1 - published_by_staff WHERE id=?')->execute([(int)($input['id'] ?? 0)]);
            api_json(['ok' => true, 'msg' => t('Request visibility updated.', 'Muuqaalka codsiga waa la beddelay.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'owner_reset_hospital_pass':
            if (!$u || !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Owner access required'], 403);
            }
            $targetUid = (int)($input['user_id'] ?? 0);
            $newPw = (string)($input['password'] ?? '');
            if (strlen($newPw) < 8) {
                api_json(['ok' => false, 'msg' => t('Password must be 8+ characters.', 'Password-ku waa inuu ahaadaa 8+ xaraf.')]);
            }
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=? AND role='hospital'")->execute([password_hash($newPw, PASSWORD_DEFAULT), $targetUid]);
            log_activity($pdo, (int)$u['id'], 'owner', 'hospital_password_reset', 'user', $targetUid, "Owner reset hospital password via portal");
            api_json(['ok' => true, 'msg' => t('Hospital password updated securely in MySQL!', 'Password-ka isbitaalka si ammaan ah ayaa loogu beddelay MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'owner_update_credentials':
            if (!$u || !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Owner access required'], 403);
            }
            $uname = strtolower(trim((string)($input['username'] ?? '')));
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $newPw = (string)($input['password'] ?? '');
            $validUname = (filter_var($uname, FILTER_VALIDATE_EMAIL) !== false && strlen($uname) <= 150)
                || preg_match('/^[a-z0-9._-]{3,80}$/', $uname) === 1;
            if (!$validUname || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                api_json(['ok' => false, 'msg' => t('Valid username or Gmail address and recovery Gmail are required.', 'Username ama Gmail sax ah iyo Email waa qasab.')]);
            }
            if ($newPw !== '') {
                if (strlen($newPw) < 8) {
                    api_json(['ok' => false, 'msg' => t('Password must be at least 8 characters.', 'Password-ku waa inuu ahaadaa ugu yaraan 8 xaraf.')]);
                }
                $pdo->prepare('UPDATE users SET username=?, email=?, password_hash=? WHERE id=?')
                    ->execute([$uname, $email, password_hash($newPw, PASSWORD_DEFAULT), (int)$u['id']]);
            } else {
                $pdo->prepare('UPDATE users SET username=?, email=? WHERE id=?')->execute([$uname, $email, (int)$u['id']]);
            }
            log_activity($pdo, (int)$u['id'], 'owner', 'owner_credentials_updated', 'user', (int)$u['id'], 'Owner updated credentials via portal');
            api_json(['ok' => true, 'msg' => t('Owner Gmail & credentials saved in MySQL!', 'Gmail-ka & Xogta Owner-ka waa lagu kaydiyey MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'owner_update_smtp':
            if (!$u || !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Owner access required'], 403);
            }
            $gmailUser = strtolower(trim((string)($input['smtp_gmail_user'] ?? '')));
            $appPass = preg_replace('/\s+/', '', (string)($input['smtp_gmail_app_pass'] ?? ''));
            if (!filter_var($gmailUser, FILTER_VALIDATE_EMAIL)) {
                api_json(['ok' => false, 'msg' => t('Enter a valid Gmail address.', 'Geli Gmail sax ah.')]);
            }
            set_site_setting($pdo, 'smtp_gmail_user', $gmailUser);
            if ($appPass !== '') {
                set_site_setting($pdo, 'smtp_gmail_app_pass', $appPass);
            }
            api_json(['ok' => true, 'msg' => t('Gmail SMTP saved in MySQL!', 'Gmail SMTP waa lagu kaydiyey MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'owner_test_smtp':
            if (!$u || !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Owner access required'], 403);
            }
            $res = send_gmail_smtp($pdo, (string)$u['email'], '[SNBDS] Gmail SMTP Test Successful', '<p>Your Somali National Blood System Gmail SMTP is working!</p>');
            api_json(['ok' => $res['ok'], 'msg' => $res['msg'], 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'owner_save_hero_photo':
            if (!$u || !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Owner access required'], 403);
            }
            if (!empty($input['clear'])) {
                set_site_setting($pdo, 'hero_photo', null);
                api_json(['ok' => true, 'msg' => t('Hero photo removed.', 'Sawirka waa laga saaray.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);
            }
            if (!empty($_FILES['hero_file']) && ($_FILES['hero_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $tmp = (string)$_FILES['hero_file']['tmp_name'];
                $size = (int)$_FILES['hero_file']['size'];
                $ext = strtolower(pathinfo((string)$_FILES['hero_file']['name'], PATHINFO_EXTENSION));
                if ($size > 5 * 1024 * 1024 || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($tmp) === false) {
                    api_json(['ok' => false, 'msg' => t('Invalid image file (max 5MB JPG/PNG/WEBP).', 'Faylka sawirku sax ma aha (ugu badnaan 5MB JPG/PNG/WEBP).')]);
                }
                if (!is_dir(__DIR__ . '/assets')) {
                    mkdir(__DIR__ . '/assets', 0755, true);
                }
                $relPath = 'assets/hero-uploaded-' . time() . '.' . $ext;
                if (!move_uploaded_file($tmp, __DIR__ . '/' . $relPath)) {
                    api_json(['ok' => false, 'msg' => t('Failed to save uploaded photo.', 'Sawirka lama kaydin karin.')]);
                }
                set_site_setting($pdo, 'hero_photo', $relPath);
                api_json(['ok' => true, 'msg' => t('Hero photo uploaded and saved in MySQL!', 'Sawirka bogga hore waa la soo geliyey loona kaydiyey MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);
            }
            $url = trim((string)($input['hero_url'] ?? ''));
            if (!is_safe_image_url($url)) {
                api_json(['ok' => false, 'msg' => t('Invalid image URL or path.', 'Link-ga ama wadada sawirku sax ma aha.')]);
            }
            set_site_setting($pdo, 'hero_photo', $url);
            api_json(['ok' => true, 'msg' => t('Hero photo saved in MySQL!', 'Sawirka bogga hore waa lagu kaydiyey MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'save_edited_person':
            if (!$u || !is_admin_or_owner()) {
                api_json(['ok' => false, 'msg' => 'Admin or Owner access required'], 403);
            }
            $pid = (int)($input['id'] ?? 0);
            $curSt = $pdo->prepare('SELECT id, role, hospital_id FROM users WHERE id=?');
            $curSt->execute([$pid]);
            $target = $curSt->fetch();
            if (!$target) {
                api_json(['ok' => false, 'msg' => 'User not found']);
            }
            if ($target['role'] === 'owner' && !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Only Owner can modify Owner accounts'], 403);
            }
            $newRole = (string)($input['role'] ?? $target['role']);
            if ($newRole === 'owner' && !is_owner()) {
                $newRole = (string)$target['role'];
            }
            $name = trim((string)($input['name'] ?? ''));
            $email = strtolower(trim((string)($input['email'] ?? '')));
            $phone = trim((string)($input['phone'] ?? ''));
            $city = trim((string)($input['city'] ?? ''));
            $bg = in_array((string)($input['blood_group'] ?? ''), $groups, true) ? (string)$input['blood_group'] : null;
            $addr = trim((string)($input['address'] ?? ''));
            $newPw = (string)($input['password'] ?? '');

            $pdo->prepare('UPDATE users SET full_name=?, email=?, phone=?, city=?, role=?, blood_group=?, address=? WHERE id=?')
                ->execute([$name, $email, $phone, $city, $newRole, $bg, $addr !== '' ? $addr : null, $pid]);
            if (is_owner() && strlen($newPw) >= 8) {
                $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($newPw, PASSWORD_DEFAULT), $pid]);
            }
            if ($newRole === 'hospital' && !empty($target['hospital_id'])) {
                $pdo->prepare('UPDATE hospitals SET name=?, email=?, phone=?, city=?, address=? WHERE id=?')
                    ->execute([$name, $email, $phone, $city, $addr !== '' ? $addr : null, (int)$target['hospital_id']]);
            }
            api_json(['ok' => true, 'msg' => t('User details updated in MySQL!', 'Xogta qofka waa lagu cusbooneysiiyey MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'delete_person':
            if (!$u || !is_admin_or_owner()) {
                api_json(['ok' => false, 'msg' => 'Access denied'], 403);
            }
            $pid = (int)($input['id'] ?? 0);
            if ($pid === (int)$u['id']) {
                api_json(['ok' => false, 'msg' => 'Cannot delete your own account']);
            }
            $chk = $pdo->prepare('SELECT role FROM users WHERE id=?');
            $chk->execute([$pid]);
            if ($chk->fetchColumn() === 'owner' && !is_owner()) {
                api_json(['ok' => false, 'msg' => 'Only Owner can delete Owner accounts'], 403);
            }
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$pid]);
            api_json(['ok' => true, 'msg' => t('Account deleted from MySQL.', 'Akoonka waa laga tirtiray MySQL.'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'ask_question':
            $qName = trim((string)($input['name'] ?? ''));
            $qPhone = trim((string)($input['phone'] ?? ''));
            $qEmail = trim((string)($input['email'] ?? ''));
            $qSubj = trim((string)($input['subject'] ?? ''));
            $qText = trim((string)($input['question'] ?? ''));
            if (!$qName || !$qSubj || !$qText) {
                api_json(['ok' => false, 'msg' => t('Name, subject, and question are required.', 'Magaca, cinwaanka, iyo su\'aasha waa qasab.')]);
            }
            $pdo->prepare('INSERT INTO user_questions(user_id,sender_name,sender_email,sender_phone,category,subject,question,is_public) VALUES(?,?,?,?,?,?,?,1)')
                ->execute([$u ? (int)$u['id'] : null, $qName, $qEmail !== '' ? $qEmail : null, $qPhone !== '' ? $qPhone : null, 'general', $qSubj, $qText]);
            api_json(['ok' => true, 'msg' => t('Question saved in MySQL database!', 'Su\'aashaada waxaa lagu kaydiyey database-ka!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        case 'reply_question':
            if (!$u || !is_staff_or_above()) {
                api_json(['ok' => false, 'msg' => 'Staff or Admin access required'], 403);
            }
            $qid = (int)($input['id'] ?? 0);
            $reply = trim((string)($input['reply'] ?? ''));
            if ($reply === '') {
                api_json(['ok' => false, 'msg' => 'Reply cannot be empty']);
            }
            $pdo->prepare("UPDATE user_questions SET admin_reply=?, replied_by=?, replied_at=NOW(), status='answered' WHERE id=?")
                ->execute([$reply, (int)$u['id'], $qid]);
            api_json(['ok' => true, 'msg' => t('Answer saved in MySQL!', 'Jawaabta waa lagu kaydiyey MySQL!'), 'state' => build_portal_state($pdo, $SNBDS_DB_HOST, $SNBDS_DB_NAME)]);

        default:
            api_json(['ok' => false, 'msg' => 'Unknown action: ' . $action], 400);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SNBDS api.php error: ' . $e->getMessage());
    api_json(['ok' => false, 'msg' => t('Database error occurred.', 'Khalad database ayaa dhacay.')], 500);
}

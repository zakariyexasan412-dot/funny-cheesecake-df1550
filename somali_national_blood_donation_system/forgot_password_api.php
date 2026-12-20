<?php
require_once 'config.php';
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'Method not allowed']);
    exit;
}

$action = trim((string)($_POST['action'] ?? 'request_reset'));

if ($action === 'request_reset') {
    $identifier = strtolower(trim((string)($_POST['identifier'] ?? '')));
    $res = request_gmail_password_reset($pdo, $identifier);
    if ($res['ok']) {
        echo json_encode([
            'ok' => true,
            'msg' => t(
                'If an account matches that Gmail/username, a reset link and 6-digit code were sent directly to its Gmail inbox (check your phone Gmail Inbox/Spam).',
                'Haddii akoonku jiro, link-ga iyo koodhka 6-da lambar waxaa toos loogu diray Gmail-kaaga (ka hubi Gmail-ka taleefankaaga Inbox/Spam).'
            )
        ]);
    } else {
        echo json_encode(['ok' => false, 'reason' => $res['reason'] ?? 'error', 'msg' => $res['msg']]);
    }
    exit;
}

if ($action === 'complete_reset') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $code = (string)($_POST['code'] ?? '');
    $newPw = (string)($_POST['new_password'] ?? '');
    $confirmPw = (string)($_POST['confirm_password'] ?? '');
    if ($newPw !== $confirmPw) {
        echo json_encode(['ok' => false, 'msg' => t('Passwords do not match.', 'Labada password isma laha.')]);
        exit;
    }
    $res = complete_gmail_password_reset($pdo, '', $email, $code, $newPw);
    echo json_encode($res);
    exit;
}

echo json_encode(['ok' => false, 'msg' => 'Unsupported action']);

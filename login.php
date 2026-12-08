<?php
require_once __DIR__ . '/config.php';

if (isset($_GET['logout'])) {
    setcookie('campus_remember', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_SESSION = [];
    session_destroy();
    redirect('/index.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/signin.php');
}
verify_csrf();

$identifierInput = $_POST['identifier'] ?? $_POST['email'] ?? '';
$passwordInput = $_POST['password'] ?? '';
$identifier = is_string($identifierInput) ? trim($identifierInput) : '';
$identifierEmail = strtolower($identifier);
$identifierId = strtoupper($identifier);
$password = is_string($passwordInput) ? $passwordInput : '';

$attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'locked_until' => 0];
if (($attempts['locked_until'] ?? 0) > time()) {
    $wait = (int)$attempts['locked_until'] - time();
    redirect('/signin.php?error=' . urlencode("Too many failed sign-in attempts. Please wait {$wait} seconds and try again."));
}

$data = loadData();
foreach ($data['users'] as $u) {
    $userEmailInput = $u['email'] ?? '';
    $userIdInput = $u['id_number'] ?? '';
    $userEmail = is_string($userEmailInput) ? strtolower(trim($userEmailInput)) : '';
    $userId = is_string($userIdInput) ? strtoupper(trim($userIdInput)) : '';
    $identifierMatches = ($identifierEmail !== '' && $userEmail === $identifierEmail)
        || ($identifierId !== '' && $userId === $identifierId);
    $passwordHash = $u['password'] ?? '';
    if ($identifierMatches && is_string($passwordHash) && password_verify($password, $passwordHash)) {
        $status = $u['status'] ?? 'active';
        if ($status === 'pending') {
            redirect('/signin.php?error=Your+account+is+currently+pending+admin+approval');
        }
        if ($status !== 'active') {
            redirect('/signin.php?error=Account+is+inactive');
        }
        unset($_SESSION['login_attempts']);
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'name' => $u['name'] ?? '',
            'email' => $u['email'] ?? '',
            'role' => $u['role'] ?? 'user',
            'status' => $status,
            'profile_image' => $u['profile_image'] ?? '',
        ];
        $remember = isset($_POST['remember']) && $_POST['remember'] === '1';
        if ($remember) {
            setcookie('campus_remember', '1', [
                'expires' => time() + 30 * 24 * 60 * 60,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            setcookie('campus_remember', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        logActivity('user_login', 'User signed in', $u['email'] ?? '');
        if (($_SESSION['user']['role'] ?? '') === 'admin') {
            redirect('/admin.php');
        }
        redirect('/browse.php');
    }
}

$count = (int)($attempts['count'] ?? 0) + 1;
$_SESSION['login_attempts'] = [
    'count' => $count,
    'locked_until' => $count >= 5 ? (time() + 60) : 0,
];
redirect('/signin.php?error=Invalid+credentials');
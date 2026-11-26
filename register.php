<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/signup.php');
}
verify_csrf();

$nameInput = $_POST['name'] ?? '';
$idNumberInput = $_POST['id_number'] ?? '';
$emailInput = $_POST['email'] ?? '';
$passwordInput = $_POST['password'] ?? '';
$name = is_string($nameInput) ? cleanText($nameInput, 80) : '';
$idNumber = is_string($idNumberInput) ? strtoupper(trim($idNumberInput)) : '';
$email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
$password = is_string($passwordInput) ? $passwordInput : '';

if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || $idNumber === '') {
    redirect('/signup.php?error=Please+fill+all+fields+correctly');
}
if (mb_strlen($password, 'UTF-8') < 8 || !preg_match('/\d/', $password)) {
    redirect('/signup.php?error=Password+must+be+at+least+8+characters+long+and+include+a+number');
}
if (strlen($password) > 128) {
    redirect('/signup.php?error=Password+is+too+long');
}

if (!preg_match('/^SCC-\d{2}-\d{8}$/', $idNumber)) {
    redirect('/signup.php?error=ID+Number+must+follow+format+SCC-24-00020165');
}

$data = loadData();
foreach ($data['users'] as $u) {
    if (($u['email'] ?? '') === $email) {
        redirect('/signup.php?error=Email+already+registered');
    }
    if (strtoupper($u['id_number'] ?? '') === $idNumber) {
        redirect('/signup.php?error=ID+Number+already+registered');
    }
}

$user = [
    'name' => $name,
    'id_number' => $idNumber,
    'email' => $email,
    'password' => password_hash($password, PASSWORD_DEFAULT),
    'role' => 'user',
    'status' => 'pending',
];
$data['users'][] = $user;
saveData($data);
logActivity('user_registration_pending', 'New registration pending approval', $email);

redirect('/signin.php?success=Registration+submitted.+Please+wait+for+admin+approval+before+signing+in.');
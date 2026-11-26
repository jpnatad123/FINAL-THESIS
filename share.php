<?php
require_once __DIR__ . '/config.php';
if (!isLoggedIn()) redirect('/signin.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/operations.php');
}
verify_csrf();

$data = loadData();
$type = $_POST['type'] ?? 'Free';
$allowedTypes = ['Free', 'Donate', 'Reuse', 'Swap', 'Sell'];
if (!in_array($type, $allowedTypes, true)) {
    $type = 'Free';
}
$title = cleanText($_POST['title'] ?? '', 120);
$category = cleanText($_POST['category'] ?? '', 60);
$condition = cleanText($_POST['condition'] ?? 'Good condition', 60);
$description = cleanText($_POST['description'] ?? '', 1000);
$quantity = trim($_POST['quantity'] ?? '1');
$meetup = cleanText($_POST['meetup_location'] ?? '', 120);
$price = cleanText($_POST['price'] ?? '', 20);
$imageUrl = trim($_POST['image_url'] ?? '');

if ($title === '' || $category === '' || $condition === '') {
    redirect('/operations.php?error=Please+fill+in+all+required+listing+fields');
}
if ($quantity === '' || !preg_match('/^\d{1,3}$/', $quantity) || (int)$quantity < 1) {
    $quantity = '1';
}
if ($imageUrl !== '' && !filter_var($imageUrl, FILTER_VALIDATE_URL)) $imageUrl = '';
if ($imageUrl !== '' && !preg_match('#^https?://#i', $imageUrl)) $imageUrl = '';
if ($type === 'Sell' && $price === '') {
    redirect('/operations.php?error=Please+enter+a+price+for+items+for+sale');
}
if ($type === 'Sell' && $price !== '' && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price)) {
    redirect('/operations.php?error=Please+enter+a+valid+price+(numbers+only)');
}
if ($type !== 'Sell') {
    $price = '';
}

$imagePath = '';
$file = $_FILES['image_file'] ?? null;
if ($file && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        redirect('/operations.php?error=Could+not+upload+the+listing+photo');
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        redirect('/operations.php?error=Listing+photo+must+be+3+MB+or+smaller');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        redirect('/operations.php?error=Listing+photo+must+be+JPG,+PNG,+GIF,+or+WEBP');
    }
    $uploadDir = __DIR__ . '/uploads/listings';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    $filename = 'listing-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
        redirect('/operations.php?error=Failed+to+save+the+listing+photo');
    }
    $imagePath = 'uploads/listings/' . $filename;
} elseif ($imageUrl !== '' && filter_var($imageUrl, FILTER_VALIDATE_URL)) {
    $imagePath = $imageUrl;
} else {
    $imagePath = 'https://images.unsplash.com/photo-1533055640609-24b498dfd74c?w=600';
}

$item = [
    'id' => time(),
    'title' => $title,
    'type' => $type,
    'category' => $category,
    'condition' => $condition,
    'description' => $description,
    'quantity' => $quantity,
    'meetup_location' => $meetup,
    'image' => $imagePath,
    'owner' => currentUser()['email'],
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'price' => $price,
];
$data['items'][] = $item;
saveData($data);
logActivity('listing_created', 'Listing published: ' . $title, (string)$item['id']);

redirect('/operations.php?shared=1');
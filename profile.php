<?php
require_once __DIR__ . '/config.php';
if (!isLoggedIn()) redirect('/signin.php?error=Please+sign+in');

$data = loadData();
$currentEmail = currentUser()['email'] ?? '';
$userIndex = null;
foreach ($data['users'] as $idx => $u) {
    if (($u['email'] ?? '') === $currentEmail) {
        $userIndex = $idx;
        break;
    }
}
if ($userIndex === null) {
    redirect('/signin.php?error=Account+not+found');
}

$user = $data['users'][$userIndex];
$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = cleanText($_POST['name'] ?? '', 80);
    $removePhoto = isset($_POST['remove_profile_image']);
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $profileImage = $user['profile_image'] ?? '';
    $oldLocalImage = (is_string($profileImage) && strpos($profileImage, 'uploads/profiles/') === 0) ? $profileImage : '';

    $uploadedPath = null;
    $file = $_FILES['profile_photo'] ?? null;
    if ($file && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Could not upload the selected photo. Please try again.';
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $error = 'Invalid uploaded file.';
        } elseif (($file['size'] ?? 0) > 2 * 1024 * 1024) {
            $error = 'Profile photo must be 2 MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
            ];
            if (!isset($allowed[$mime])) {
                $error = 'Please upload a JPG, PNG, GIF, or WEBP image.';
            } else {
                $uploadDir = __DIR__ . '/uploads/profiles';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $safeEmail = preg_replace('/[^a-z0-9]+/i', '-', strtolower($currentEmail));
                $filename = 'profile-' . trim($safeEmail, '-') . '-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
                $destination = $uploadDir . '/' . $filename;
                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    $error = 'Failed to save the uploaded photo.';
                } else {
                    $uploadedPath = 'uploads/profiles/' . $filename;
                }
            }
        }
    }

    if ($name === '') {
        $error = $error ?: 'Full name is required.';
    }

    if (!$error) {
        $newProfileImage = $profileImage;
        if ($removePhoto) {
            $newProfileImage = '';
        }
        if ($uploadedPath !== null) {
            $newProfileImage = $uploadedPath;
        }

        $data['users'][$userIndex]['name'] = $name;
        $data['users'][$userIndex]['profile_image'] = $newProfileImage;

        if ($newPassword !== '' || $confirmPassword !== '' || $currentPassword !== '') {
            if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                $error = 'To change your password, fill in current password, new password, and confirmation.';
            } elseif (!password_verify($currentPassword, $data['users'][$userIndex]['password'] ?? '')) {
                $error = 'Current password is incorrect.';
            } elseif (strlen($newPassword) < 6) {
                $error = 'New password must be at least 6 characters.';
            } elseif ($newPassword !== $confirmPassword) {
                $error = 'New password and confirmation do not match.';
            } else {
                $data['users'][$userIndex]['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
        }

        if (!$error) {
            saveData($data);
            if ($oldLocalImage !== '' && $oldLocalImage !== $newProfileImage) {
                $oldFile = __DIR__ . '/' . $oldLocalImage;
                $uploadsRoot = realpath(__DIR__ . '/uploads/profiles');
                $oldReal = realpath($oldFile);
                if ($uploadsRoot && $oldReal && strpos($oldReal, $uploadsRoot) === 0 && is_file($oldReal)) {
                    @unlink($oldReal);
                }
            }
            $_SESSION['user']['name'] = $data['users'][$userIndex]['name'];
            $_SESSION['user']['email'] = $data['users'][$userIndex]['email'] ?? $currentEmail;
            $_SESSION['user']['role'] = $data['users'][$userIndex]['role'] ?? ($_SESSION['user']['role'] ?? 'user');
            $_SESSION['user']['status'] = $data['users'][$userIndex]['status'] ?? ($_SESSION['user']['status'] ?? 'active');
            $_SESSION['user']['profile_image'] = $data['users'][$userIndex]['profile_image'] ?? '';
            logActivity('profile_updated', 'User updated profile', $currentEmail);
            $message = 'Profile updated successfully.';
            $user = $data['users'][$userIndex];
        } else {
            $user['name'] = $name;
            $user['profile_image'] = ($removePhoto && $uploadedPath === null) ? '' : ($uploadedPath ?? $profileImage);
            if ($uploadedPath !== null) {
                $upFile = __DIR__ . '/' . $uploadedPath;
                $uploadsRoot = realpath(__DIR__ . '/uploads/profiles');
                $upReal = realpath($upFile);
                if ($uploadsRoot && $upReal && strpos($upReal, $uploadsRoot) === 0 && is_file($upReal)) {
                    @unlink($upReal);
                }
            }
        }
    } else {
        $user['name'] = $name;
        $user['profile_image'] = $removePhoto ? '' : $profileImage;
        if ($uploadedPath !== null) {
            $upFile = __DIR__ . '/' . $uploadedPath;
            $uploadsRoot = realpath(__DIR__ . '/uploads/profiles');
            $upReal = realpath($upFile);
            if ($uploadsRoot && $upReal && strpos($upReal, $uploadsRoot) === 0 && is_file($upReal)) {
                @unlink($upReal);
            }
        }
    }
}

$pageTitle = 'My Profile';
include __DIR__ . '/header.php';
?>

<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Account</p>
    <h1>My profile</h1>
    <p class="muted">Update your account details and password.</p>

    <?php if ($message): ?>
      <div class="alert alert-success" role="status"><?= e($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="panel" style="margin-top:1.25rem;">
      <form method="post" class="form" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="profile-picture-block">
          <?php $profilePreview = profileImageUrl($user['profile_image'] ?? ''); ?>
          <?php if ($profilePreview !== ''): ?>
            <img class="profile-avatar-preview" src="<?= e($profilePreview) ?>" alt="Profile picture preview" referrerpolicy="no-referrer">
          <?php else: ?>
            <div class="profile-avatar-preview profile-avatar-placeholder" aria-hidden="true">👤</div>
          <?php endif; ?>
          <div>
            <label>Profile photo
              <input type="file" name="profile_photo" accept="image/png,image/jpeg,image/gif,image/webp">
              <span class="muted small">Upload a JPG, PNG, GIF, or WEBP image (max 2 MB).</span>
            </label>
            <?php if (!empty($user['profile_image'])): ?>
              <label class="checkbox-label">
                <input type="checkbox" name="remove_profile_image" value="1">
                Remove current profile picture
              </label>
            <?php endif; ?>
          </div>
        </div>

        <label>Full name
          <input type="text" name="name" value="<?= e($user['name'] ?? '') ?>" autocomplete="name" required>
        </label>

        <label>ID Number
          <input type="text" value="<?= e($user['id_number'] ?? '') ?>" readonly>
          <span class="muted small">School ID number cannot be changed here.</span>
        </label>

        <label>Email
          <input type="email" value="<?= e($user['email'] ?? '') ?>" readonly>
          <span class="muted small">Email is used for sign-in and cannot be changed here.</span>
        </label>

        <hr class="form-divider">

        <h2>Change password</h2>
        <p class="muted small">Leave these fields blank to keep your current password.</p>

        <label>Current password
          <input type="password" name="current_password" autocomplete="current-password">
        </label>
        <label>New password
          <input type="password" name="new_password" autocomplete="new-password" minlength="6">
        </label>
        <label>Confirm new password
          <input type="password" name="confirm_password" autocomplete="new-password" minlength="6">
        </label>

        <button type="submit" class="btn btn-primary">Save changes</button>
      </form>
    </div>
  </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>

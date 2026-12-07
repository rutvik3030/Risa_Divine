<?php
// admin/reset_password.php
declare(strict_types=1);
require __DIR__ . '/db.php';

$message = '';
$messageType = '';
$token_valid = false;
$token = '';

// 1. Check if token is in the URL (GET) OR inside the form (POST)
if (isset($_GET['token'])) {
    $token = trim($_GET['token']);
} elseif (isset($_POST['token'])) {
    $token = trim($_POST['token']);
}

if ($token !== '') {
    // Debugging: Check if the token matches exactly what is in the database
    $stmt = $conn->prepare("SELECT id, reset_token, token_expiry FROM users WHERE reset_token = ? LIMIT 1");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    
    if ($res) {
        // Check if the token is expired
        if (strtotime($res['token_expiry']) > time()) {
            $token_valid = true;
        } else {
            $message = "This reset link has expired (Older than 1 hour). Please request a new one.";
            $messageType = "error";
        }
    } else {
        $message = "Invalid link. The token was not found in the database.";
        $messageType = "error";
    }
} else {
    $message = "No reset token provided.";
    $messageType = "error";
}

// 2. Handle the New Password Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long.";
        $messageType = "error";
        $token_valid = true; 
    } elseif ($password !== $confirm) {
        $message = "Passwords do not match.";
        $messageType = "error";
        $token_valid = true;
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        
        // Update password and DESTROY the token
        $update = $conn->prepare("UPDATE users SET password_hash = ?, reset_token = NULL, token_expiry = NULL WHERE reset_token = ?");
        $update->bind_param('ss', $hash, $token);
        
        if ($update->execute() && $update->affected_rows > 0) {
            $message = "Password updated successfully! You can now login with your new password.";
            $messageType = "success";
            $token_valid = false; // Hide the form
        } else {
            $message = "Error updating password. The token might be invalid.";
            $messageType = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reset Password - Risa Admin</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); height: 100vh; display: flex; align-items: center; justify-content: center; }
        .box { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); width: 100%; max-width: 400px; }
        .box h2 { margin-top: 0; color: #333; margin-bottom: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; color: #555; font-weight: 600; font-size: 14px; }
        .form-group input { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 6px; font-size: 15px; }
        .form-group input:focus { border-color: #2a5298; outline: none; }
        .btn { width: 100%; padding: 12px; background: #2a5298; color: white; border: none; border-radius: 6px; font-weight: bold; font-size: 16px; cursor: pointer; margin-top: 10px;}
        .btn:hover { background: #1e3c72; }
        .msg { padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .links { text-align: center; margin-top: 20px; }
        .links a { color: #2a5298; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Set New Password</h2>
        
        <?php if ($message): ?>
            <div class="msg <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($token_valid): ?>
            <form method="post">
                <!-- Pass the token securely in the hidden field -->
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                
                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="password" required minlength="6" placeholder="Enter new password">
                </div>
                
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" required minlength="6" placeholder="Confirm new password">
                </div>
                
                <button type="submit" class="btn">Update Password</button>
            </form>
        <?php else: ?>
            <div class="links">
                <a href="login.php">Go back to Login</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
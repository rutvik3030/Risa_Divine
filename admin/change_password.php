<?php
// admin/change_password.php
declare(strict_types=1);
session_start();

require __DIR__ . '/db.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email       = trim($_POST['email'] ?? '');
    $old_pass    = $_POST['old_password'] ?? '';
    $new_pass    = $_POST['new_password'] ?? '';
    $confirm_pass = $_POST['confirm_password'] ?? '';

    // 1. Basic Validation
    if (empty($email) || empty($old_pass) || empty($new_pass)) {
        $message = "Please fill in all fields.";
        $messageType = "error";
    } elseif ($new_pass !== $confirm_pass) {
        $message = "New passwords do not match.";
        $messageType = "error";
    } elseif (strlen($new_pass) < 6) {
        $message = "New password must be at least 6 characters long.";
        $messageType = "error";
    } else {
        // 2. Verify User & Old Password
        $stmt = $conn->prepare("SELECT id, password_hash FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($old_pass, $user['password_hash'])) {
            // 3. Hash the new password and update database
            $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
            
            $update = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $update->bind_param('si', $new_hash, $user['id']);
            
            if ($update->execute()) {
                $message = "Password changed successfully! You can now log in.";
                $messageType = "success";
            } else {
                $message = "Error updating password. Please try again.";
                $messageType = "error";
            }
        } else {
            $message = "Invalid email or current password.";
            $messageType = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - Risa Admin</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); 
            height: 100vh; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
        }
        .card { 
            background: white; 
            padding: 40px; 
            border-radius: 12px; 
            box-shadow: 0 10px 25px rgba(0,0,0,0.2); 
            width: 100%; 
            max-width: 420px; 
        }
        .card h2 { 
            margin-top: 0; 
            color: #333; 
            margin-bottom: 10px; 
            text-align: center; 
        }
        .card p.subtitle {
            text-align: center;
            color: #000000;
            font-size: 14px;
            margin-bottom: 25px;
        }
        
        .msg { 
            padding: 12px; 
            border-radius: 6px; 
            margin-bottom: 20px; 
            font-size: 14px; 
            text-align: center; 
        }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .form-group { margin-bottom: 15px; }
        .form-group label { 
            display: block; 
            margin-bottom: 6px; 
            color: #555; 
            font-weight: 600; 
            font-size: 14px; 
        }
        .form-group input { 
            width: 100%; 
            padding: 12px; 
            border: 1px solid #ccc; 
            border-radius: 6px; 
            font-size: 15px; 
            transition: 0.3s;
        }
        .form-group input:focus { 
            border-color: #2a5298; 
            outline: none; 
            box-shadow: 0 0 0 3px rgba(42, 82, 152, 0.2); 
        }
        
        .btn { 
            width: 100%; 
            padding: 12px; 
            background: #2a5298; 
            color: white; 
            border: none; 
            border-radius: 6px; 
            font-weight: bold; 
            font-size: 16px; 
            cursor: pointer; 
            margin-top: 10px; 
            transition: 0.3s;
        }
        .btn:hover { background: #1e3c72; }
        
        .links { 
            text-align: center; 
            margin-top: 20px; 
            font-size: 14px; 
            border-top: 1px solid #eee;
            padding-top: 20px;
        }
        .links a { 
            color: #2a5298; 
            text-decoration: none; 
            font-weight: 600; 
        }
        .links a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Change Password</h2>
        <p class="subtitle">Update your admin account password securely.</p>
        
        <?php if ($message): ?>
            <div class="msg <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" required placeholder="admin@risa.com" autocomplete="email">
            </div>
            
            <div class="form-group">
                <label>Current Password</label>
                <input type="password" name="old_password" required placeholder="Enter current password" autocomplete="current-password">
            </div>

            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password" required minlength="6" placeholder="Enter new password" autocomplete="new-password">
            </div>

            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" required minlength="6" placeholder="Confirm new password" autocomplete="new-password">
            </div>

            <button type="submit" class="btn">Update Password</button>
        </form>

        <div class="links">
            <a href="login.php">&larr; Back to Login</a>
        </div>
    </div>
</body>
</html>
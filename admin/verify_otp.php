<?php
// admin/verify_otp.php
declare(strict_types=1);
session_start();
require __DIR__ . '/db.php';

$error = '';

// If no pending OTP session, kick them back to login
if (empty($_SESSION['pending_user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $otp_input = trim($_POST['otp'] ?? '');
    $user_id = $_SESSION['pending_user_id'];

    $stmt = $conn->prepare("SELECT id, name, role, otp_code, otp_expiry FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user) {
        // Check if OTP matches and is not expired
        if ($user['otp_code'] === $otp_input && strtotime($user['otp_expiry']) > time()) {
            // SUCCESS! Clear OTP from DB and log them in
            $conn->query("UPDATE users SET otp_code = NULL, otp_expiry = NULL WHERE id = $user_id");
            
            $_SESSION['user'] = [
                'id'   => $user['id'],
                'name' => $user['name'],
                'role' => $user['role'],
            ];
            unset($_SESSION['pending_user_id']); // Remove temporary session
            
            header('Location: index.php');
            exit;
        } else {
            $error = "Invalid or expired OTP.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verify OTP - Risa Admin</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); width: 100%; max-width: 400px; text-align: center; }
        .card h2 { margin-top: 0; color: #333; margin-bottom: 10px; }
        .card p { color: #000000; font-size: 14px; margin-bottom: 25px; }
        .form-group { margin-bottom: 20px; }
        .form-group input { width: 100%; padding: 15px; border: 1px solid #ccc; border-radius: 6px; font-size: 24px; text-align: center; letter-spacing: 5px; font-weight: bold; }
        .form-group input:focus { border-color: #2a5298; outline: none; }
        .btn { width: 100%; padding: 12px; background: #2a5298; color: white; border: none; border-radius: 6px; font-weight: bold; font-size: 16px; cursor: pointer; }
        .btn:hover { background: #1e3c72; }
        .error { color: #721c24; background: #f8d7da; padding: 10px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Two-Factor Auth</h2>
        <p>We've sent a 6-digit OTP to your email. Enter it below to verify.</p>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="form-group">
                <input type="text" name="otp" maxlength="6" required placeholder="------" autocomplete="off">
            </div>
            <button type="submit" class="btn">Verify & Login</button>
        </form>
    </div>
</body>
</html>
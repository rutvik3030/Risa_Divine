<?php
// admin/login.php
declare(strict_types=1);
session_start();

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/Exception.php';
require '../PHPMailer/PHPMailer.php';
require '../PHPMailer/SMTP.php';
require __DIR__ . '/db.php';

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if (empty($email) || empty($pass)) {
        $error = 'Please fill in both fields.';
    } else {
        $stmt = $conn->prepare('SELECT id, name, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($pass, $user['password_hash'])) {
            // Generate 6-digit OTP
            $otp = sprintf("%06d", mt_rand(100000, 999999));
            $expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            // Save to database
            $update = $conn->prepare("UPDATE users SET otp_code = ?, otp_expiry = ? WHERE id = ?");
            $update->bind_param('ssi', $otp, $expiry, $user['id']);
            $update->execute();

            // Send Email
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'iconicrk321@gmail.com';
                $mail->Password   = 'rvtb ahnl oxku lppj';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;
                $mail->CharSet    = 'UTF-8';

                $mail->setFrom('iconicrk321@gmail.com', 'Risa Admin');
                $mail->addAddress($email, $user['name']);
                $mail->isHTML(true);
                $mail->Subject = "Your Login OTP - Risa Admin";
                $mail->Body    = "
                    <div style='font-family: Arial; padding: 20px; text-align: center;'>
                        <h2>Login Verification</h2>
                        <p>Your 6-digit OTP is:</p>
                        <h1 style='color: #2a5298; font-size: 36px; letter-spacing: 5px;'>{$otp}</h1>
                        <p>This code expires in 10 minutes.</p>
                    </div>
                ";
                $mail->send();
            } catch (Exception $e) {}

            // Set pending session and redirect to OTP page
            $_SESSION['pending_user_id'] = $user['id'];
            header('Location: verify_otp.php');
            exit;
        }
        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Risa</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); height: 100vh; display: flex; align-items: center; justify-content: center; }
        .login-card { background: #ffffff; padding: 40px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); width: 100%; max-width: 400px; }
        .login-card h2 { text-align: center; color: #333; margin-bottom: 25px; font-size: 24px; }
        .error-msg { background-color: #f8d7da; color: #721c24; padding: 10px; border-radius: 6px; margin-bottom: 20px; text-align: center; font-size: 14px; border: 1px solid #f5c6cb; }
        .form-group { margin-bottom: 20px; position: relative; }
        .form-group label { display: block; margin-bottom: 8px; color: #555; font-weight: 600; font-size: 14px; }
        .form-group input { width: 100%; padding: 12px 15px; border: 1px solid #ccc; border-radius: 6px; font-size: 15px; transition: all 0.3s ease; }
        .form-group input:focus { border-color: #2a5298; outline: none; box-shadow: 0 0 0 3px rgba(42, 82, 152, 0.2); }
        .password-wrapper { position: relative; }
        .toggle-password { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #777; font-size: 13px; user-select: none; }
        .btn-submit { width: 100%; padding: 12px; background: #2a5298; color: white; border: none; border-radius: 6px; font-size: 16px; font-weight: bold; cursor: pointer; transition: background 0.3s ease; }
        .btn-submit:hover { background: #1e3c72; }
        .btn-submit:disabled { background: #999; cursor: not-allowed; }
        .login-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 25px; font-size: 13px; color: #777; border-top: 1px solid #eee; padding-top: 20px; }
        .login-footer a { color: #2a5298; text-decoration: none; font-weight: 600; }
        .login-footer a:hover { text-decoration: underline; }
        .footer-links-left { display: flex; gap: 15px; }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>Admin Portal</h2>
        <?php if ($error): ?>
            <div class="error-msg"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="post" id="loginForm">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required autocomplete="email" placeholder="admin@risa.com">
            </div>
            <div class="form-group password-wrapper">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="••••••••">
                <span class="toggle-password" onclick="togglePassword()">Show</span>
            </div>
            <button type="submit" class="btn-submit" id="submitBtn">Sign In</button>
        </form>
        <div class="login-footer">
            <div class="footer-links-left">
                <a href="forgot_password.php">Forgot Password?</a>
                <a href="change_password.php">Change Password</a>
            </div>
            <a href="./index.php">&larr; Back</a>
        </div>
    </div>
    <script>
        function togglePassword() {
            const passInput = document.getElementById('password');
            const toggleBtn = document.querySelector('.toggle-password');
            if (passInput.type === 'password') { passInput.type = 'text'; toggleBtn.textContent = 'Hide'; } 
            else { passInput.type = 'password'; toggleBtn.textContent = 'Show'; }
        }
        document.getElementById('loginForm').addEventListener('submit', function() {
            const btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.textContent = 'Sending OTP...';
        });
    </script>
</body>
</html>
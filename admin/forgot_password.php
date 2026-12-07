<?php
// admin/forgot_password.php
declare(strict_types=1);
session_start();

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Adjust the path if your PHPMailer folder is inside the admin folder instead
require '../PHPMailer/Exception.php';
require '../PHPMailer/PHPMailer.php';
require '../PHPMailer/SMTP.php';
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    // Check if user exists
    $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user) {
        // Generate a secure random token
        $token = bin2hex(random_bytes(32));
        $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Save token to database
        $update = $conn->prepare("UPDATE users SET reset_token = ?, token_expiry = ? WHERE id = ?");
        $update->bind_param('ssi', $token, $expiry, $user['id']);
        $update->execute();

        // IMPORTANT: Change this URL when you go live! 
        // e.g., https://yourdomain.com/admin/reset_password.php?token=...
        $resetLink = "http://localhost/risa/admin/reset_password.php?token=" . $token;

        // Send Email via PHPMailer
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'iconicrk321@gmail.com';
            $mail->Password   = 'rvtb ahnl oxku lppj'; // Your App Password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom('iconicrk321@gmail.com', 'Risa Admin');
            $mail->addAddress($email, $user['name']);
            $mail->isHTML(true);
            $mail->Subject = "Password Reset Request - Risa Admin";
            $mail->Body    = "
                <div style='font-family: Arial, sans-serif; padding: 20px; max-width: 600px; margin: 0 auto; border: 1px solid #eee; border-radius: 10px;'>
                    <h2 style='color: #2a5298;'>Hello {$user['name']},</h2>
                    <p>We received a request to reset your password. Click the button below to create a new password.</p>
                    <div style='margin: 30px 0; text-align: center;'>
                        <a href='{$resetLink}' style='background:#2a5298; color:white; padding:14px 28px; text-decoration:none; border-radius:6px; font-weight:bold; font-size:16px; display:inline-block;'>Reset Password</a>
                    </div>
                    <p style='color: #777; font-size: 13px;'>This link is valid for 1 hour. If you did not request this, you can safely ignore this email.</p>
                </div>
            ";
            $mail->send();
        } catch (Exception $e) {
            // Fail silently for security (don't show email errors to the user)
        }
    }
    
    // Always show this generic message so hackers can't guess valid emails
    $message = "If that email exists in our system, a password reset link has been sent. Please check your inbox (and spam folder).";
    $messageType = "success";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Risa</title>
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
            background: #ffffff;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 400px;
        }
        .card h2 { text-align: center; color: #333; margin-bottom: 10px; font-size: 24px; }
        .card p.subtitle { text-align: center; color: #000000; font-size: 14px; margin-bottom: 25px; }
        
        .msg { padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; text-align: center; }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; color: #555; font-weight: 600; font-size: 14px; }
        .form-group input {
            width: 100%; padding: 12px 15px; border: 1px solid #ccc; border-radius: 6px;
            font-size: 15px; transition: all 0.3s ease;
        }
        .form-group input:focus { border-color: #2a5298; outline: none; box-shadow: 0 0 0 3px rgba(42, 82, 152, 0.2); }

        .btn-submit {
            width: 100%; padding: 12px; background: #2a5298; color: white;
            border: none; border-radius: 6px; font-size: 16px; font-weight: bold; cursor: pointer;
            transition: background 0.3s ease;
        }
        .btn-submit:hover { background: #1e3c72; }

        .footer-links { text-align: center; margin-top: 20px; font-size: 13px; }
        .footer-links a { color: #2a5298; text-decoration: none; font-weight: 600; }
        .footer-links a:hover { text-decoration: underline; }
    </style>
</head>
<body>

    <div class="card">
        <h2>Forgot Password</h2>
        <p class="subtitle">Enter your email to receive a reset link.</p>

        <?php if ($message): ?>
            <div class="msg <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required autocomplete="email" placeholder="admin@risa.com">
            </div>
            <button type="submit" class="btn-submit">Send Reset Link</button>
        </form>

        <div class="footer-links">
            <a href="login.php">&larr; Back to Login</a>
        </div>
    </div>

</body>
</html>
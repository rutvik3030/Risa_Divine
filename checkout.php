<?php
// checkout.php
require 'admin/db.php';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $package = $_POST['package'];
    
    // Set amount based on package
    $amount = 0;
    if ($package == 'Starter') $amount = 99;
    if ($package == 'Business') $amount = 299;
    if ($package == 'Premium') $amount = 599;

    // Save as PAID to database
    $stmt = $pdo->prepare("INSERT INTO enquiries (name, email, service, message, payment_status, project_status) VALUES (?, ?, ?, ?, 'Paid', 'In Progress')");
    $stmt->execute([
        $name, 
        $email, 
        "Package: " . $package, 
        "Paid amount: $" . $amount . " via PayPal."
    ]);

    $success = true;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Checkout - RISA</title>
    <style>
        body { background: #000; color: #fff; font-family: sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .box { background: #0a0a0a; padding: 40px; border-radius: 12px; border: 1px solid #222; width: 100%; max-width: 400px; text-align: center; }
        input, select { width: 100%; padding: 12px; margin: 10px 0; background: #111; border: 1px solid #333; color: #fff; border-radius: 6px; box-sizing: border-box; }
        button { width: 100%; padding: 14px; background: #0070ba; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 16px; margin-top: 10px; }
        button:hover { background: #005ea6; }
        .success { color: #22c55e; font-size: 18px; margin-bottom: 20px; }
    </style>
</head>
<body>

    <div class="box">
        <?php if ($success): ?>
            <h2 class="success">Payment Successful!</h2>
            <p style="color: #888; margin-bottom: 20px;">Thank you, <?= htmlspecialchars($name) ?>. Your project is now in progress.</p>
            <a href="index.html" style="color: #a855f7;">Return to Home</a>
        <?php else: ?>
            <h2 style="margin-top: 0;">Complete Your Order</h2>
            <form method="POST">
                <input type="text" name="name" placeholder="Your Name" required>
                <input type="email" name="email" placeholder="Your Email" required>
                <select name="package" required>
                    <option value="Starter">Starter Package ($99)</option>
                    <option value="Business">Business Package ($299)</option>
                    <option value="Premium">Premium Package ($599)</option>
                </select>
                <button type="submit">Pay with PayPal</button>
            </form>
        <?php endif; ?>
    </div>

</body>
</html>
<?php
// submit_enquiry.php
require 'admin/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $service = trim($_POST['service']);
    $message = trim($_POST['message']);

    // Save to database
    $stmt = $pdo->prepare("INSERT INTO enquiries (name, email, phone, service, message, payment_status) VALUES (?, ?, ?, ?, ?, 'Unpaid')");
    $stmt->execute([$name, $email, $phone, $service, $message]);

    // Redirect back to contact page with success message
    header("Location: contact.html?success=1");
    exit;
}
?>
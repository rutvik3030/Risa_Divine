<?php
// contact.php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Include PHPMailer (Make sure the folder path is correct relative to this file)
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

// Include our secure database connection
require __DIR__ . '/admin/db.php';

// ================= CONFIG =================
$SMTP_USER     = 'iconicrk321@gmail.com';
$SMTP_PASS     = 'rvtb ahnl oxku lppj';
$SMTP_HOST     = 'smtp.gmail.com';
$SMTP_PORT     = 587;
$RECEIVER_MAIL = 'iconicrk321@gmail.com';
$RECEIVER_NAME = 'Risa Divine Enquiries';
// ==========================================

$successMsg = '';
$errorMsg   = '';
$old        = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Sanitize Inputs
    $name       = trim($_POST['name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $city       = trim($_POST['city'] ?? '');
    $company    = trim($_POST['company'] ?? '');
    $service    = trim($_POST['service'] ?? '');
    $website    = trim($_POST['website_profile'] ?? '');
    $message    = trim($_POST['message'] ?? '');
    $preference = trim($_POST['preference'] ?? 'Email');
    $payment_pref = trim($_POST['payment_preference'] ?? 'PayPal');

    $old = compact('name', 'email', 'phone', 'city', 'company', 'service', 'website', 'message', 'preference');

    // 2. Validate
    $errors = [];
    if ($name === '')                               $errors[] = 'Full name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
    if ($phone === '')                              $errors[] = 'Phone number is required.';
    if ($city === '')                               $errors[] = 'City is required.';
    if ($service === '')                            $errors[] = 'Please select a service.';
    if ($message === '')                            $errors[] = 'Business goal / message is required.';

    if ($errors) {
        $errorMsg = implode(' ', $errors);
    } else {
        // 3. Save to Database (MySQLi)
        try {
            $stmt = $conn->prepare("
                INSERT INTO enquiries (name, email, phone, city, company, service, website_profile, message, preference, payment_preference) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('ssssssssss', $name, $email, $phone, $city, $company, $service, $website, $message, $preference, $payment_pref);
            
            if (!$stmt->execute()) {
                throw new Exception("Database insert failed.");
            }
            
            // Get the new Lead ID for the payment link
            $new_lead_id = $conn->insert_id;
            $payment_link = "http://localhost/risa/pay.php?lead_id=" . $new_lead_id;
            $amount_due = 5000.00; // Change this to your default onboarding fee

            // 4. Send Emails
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = $SMTP_USER;
            $mail->Password   = $SMTP_PASS;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = $SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            // Email A: To Admin
            $adminBody = "
            <h2 style='color:#b78a3c;margin:0 0 16px;'>New Enquiry from Website</h2>
            <table cellpadding='8' cellspacing='0' style='border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px;color:#333;'>
              <tr><td style='background:#faf7f0;'><b>Name</b></td><td>{$name}</td></tr>
              <tr><td style='background:#faf7f0;'><b>Email</b></td><td>{$email}</td></tr>
              <tr><td style='background:#faf7f0;'><b>Phone</b></td><td>{$phone}</td></tr>
              <tr><td style='background:#faf7f0;'><b>City</b></td><td>{$city}</td></tr>
              <tr><td style='background:#faf7f0;'><b>Company</b></td><td>" . ($company ?: '—') . "</td></tr>
              <tr><td style='background:#faf7f0;'><b>Service</b></td><td>{$service}</td></tr>
              <tr><td style='background:#faf7f0;'><b>Payment Pref</b></td><td>{$payment_pref}</td></tr>
              <tr><td style='background:#faf7f0;' valign='top'><b>Message</b></td><td>" . nl2br($message) . "</td></tr>
            </table>
            ";

            $mail->setFrom($SMTP_USER, 'Website Enquiry');
            $mail->addReplyTo($email, $name);
            $mail->addAddress($RECEIVER_MAIL, $RECEIVER_NAME);
            $mail->isHTML(true);
            $mail->Subject = "New Enquiry: {$service} — {$name}";
            $mail->Body    = $adminBody;
            $mail->send();

            // Email B: To Client (With Payment Link)
            $clientBody = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;'>
                <h2 style='color: #b78a3c;'>Hi {$name},</h2>
                <p>Thank you for reaching out to Risa Divine. We have received your enquiry for <strong>{$service}</strong>.</p>
                <p>To get started, please complete your onboarding payment of <strong>₹" . number_format($amount_due, 2) . "</strong> using your preferred method (<strong>{$payment_pref}</strong>).</p>
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$payment_link}' style='background: #b78a3c; color: white; padding: 14px 28px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px; display: inline-block;'>Pay Now & Start Project</a>
                </div>
                <p>Once payment is confirmed, we will connect with you within 24 hours.</p>
                <br>
                <p>Regards,<br><strong>Team Risa Divine</strong></p>
            </div>
            ";

            $mail->clearAddresses(); 
            $mail->addAddress($email, $name); 
            $mail->addReplyTo($RECEIVER_MAIL, 'Risa Divine'); 
            $mail->Subject = "Action Required: Complete Your Payment - Risa Divine";
            $mail->Body    = $clientBody;
            $mail->send();

            $successMsg = 'Thank you, ' . $name . '! Your enquiry has been sent. Please check your email for the payment link.';
            $old = []; // Clear form

        } catch (Exception $e) {
            $errorMsg = 'Error: ' . $e->getMessage(); 
            // Note: For production, change the above to a generic message like "Something went wrong. Please try again."
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Contact Us - Risa Divine</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <style>
    :root {
      --ivory: #fbf8f2;
      --grey: #5a5a5a;
      --gold: #b78a3c;
      --gold-light: #e0c28b;
      --dark: #1a1a1a;
    }
    * { margin:0; padding:0; box-sizing:border-box; }
    body { font-family: 'Inter', sans-serif; background: var(--ivory); color: var(--dark); line-height: 1.5; padding: 60px 16px; }

    /* ===== Popup Toast ===== */
    .risa-toast {
      position: fixed; top: 28px; right: 28px; min-width: 340px; max-width: 440px;
      padding: 18px 22px 18px 18px; border-radius: 14px; display: flex; align-items: flex-start; gap: 14px;
      box-shadow: 0 20px 50px rgba(0,0,0,0.18); z-index: 99999; transform: translateX(120%); opacity: 0;
      transition: transform 0.45s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.45s ease;
      backdrop-filter: blur(8px);
    }
    .risa-toast.show { transform: translateX(0); opacity: 1; }
    .risa-toast.hide { transform: translateX(120%); opacity: 0; }
    .risa-toast.success { background: #ffffff; border-left: 5px solid #2e9e4a; }
    .risa-toast.error { background: #ffffff; border-left: 5px solid #d63a3a; }

    .risa-toast-icon {
      flex-shrink: 0; width: 42px; height: 42px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #fff;
    }
    .risa-toast.success .risa-toast-icon { background: linear-gradient(135deg, #2e9e4a, #4fbf6d); box-shadow: 0 8px 20px rgba(46,158,74,0.35); }
    .risa-toast.error .risa-toast-icon { background: linear-gradient(135deg, #d63a3a, #ef5a5a); box-shadow: 0 8px 20px rgba(214,58,58,0.35); }

    .risa-toast-content { flex: 1; padding-top: 2px; }
    .risa-toast-title { font-size: 15.5px; font-weight: 600; margin-bottom: 4px; color: #1a1a1a; }
    .risa-toast.success .risa-toast-title { color: #1e6b34; }
    .risa-toast.error   .risa-toast-title { color: #a12222; }
    .risa-toast-msg { font-size: 13.5px; color: #555; line-height: 1.45; }
    .risa-toast-close { background: none; border: none; cursor: pointer; font-size: 16px; color: #999; padding: 2px 4px; transition: color 0.2s; flex-shrink: 0; }
    .risa-toast-close:hover { color: #333; }
    .risa-toast-progress { position: absolute; bottom: 0; left: 0; height: 3px; border-radius: 0 0 14px 14px; width: 100%; transform-origin: left; animation: toastProgress 6s linear forwards; }
    .risa-toast.success .risa-toast-progress { background: linear-gradient(90deg, #2e9e4a, #7ad98f); }
    .risa-toast.error .risa-toast-progress { background: linear-gradient(90deg, #d63a3a, #ff8a8a); }
    @keyframes toastProgress { from { transform: scaleX(1); } to { transform: scaleX(0); } }

    /* ===== Contact Form Styles ===== */
    .risa-contact-wrapper { max-width: 860px; margin: 0 auto; }
    .risa-contact-container { background: #fff; border-radius: 20px; padding: 48px 44px; box-shadow: 0 25px 60px rgba(0,0,0,0.07); }
    .risa-form-head { text-align: center; margin-bottom: 36px; }
    .risa-eyebrow { display: inline-flex; align-items: center; gap: 12px; font-size: 13px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--gold); margin-bottom: 14px; }
    .risa-line { width: 36px; height: 1.5px; background: var(--gold-light); }
    .risa-title { font-size: 34px; font-weight: 700; margin-bottom: 10px; }
    .risa-gold-text { background: linear-gradient(135deg, #b78a3c, #e0c28b); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .risa-subtitle { color: var(--grey); font-size: 15px; }
    .risa-form { display: flex; flex-direction: column; gap: 22px; }
    .risa-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }
    .risa-field { display: flex; flex-direction: column; gap: 8px; }
    .risa-field label { font-size: 13.5px; font-weight: 500; color: #333; display: flex; align-items: center; gap: 7px; }
    .risa-field label i { color: var(--gold); font-size: 13px; }
    .req { color: #c0392b; font-weight: 600; }
    .risa-field input, .risa-field select, .risa-field textarea { width: 100%; padding: 13px 15px; border: 1.5px solid #e5e0d6; border-radius: 10px; background: #fdfbf7; font-family: inherit; font-size: 14.5px; color: var(--dark); outline: none; transition: border-color .2s, box-shadow .2s, background .2s; }
    .risa-field input:focus, .risa-field select:focus, .risa-field textarea:focus { border-color: var(--gold); background: #fff; box-shadow: 0 0 0 3px rgba(183,138,60,0.12); }
    .risa-field textarea { resize: vertical; min-height: 90px; }
    .risa-select-wrap { position: relative; }
    .risa-select-wrap select { appearance: none; padding-right: 40px; cursor: pointer; }
    .risa-select-arrow { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); color: var(--gold); font-size: 12px; pointer-events: none; }
    .risa-pref-group { display: flex; flex-wrap: wrap; gap: 12px; }
    .risa-pref-chip { position: relative; cursor: pointer; }
    .risa-pref-chip input { position: absolute; opacity: 0; pointer-events: none; }
    .risa-pref-chip span { display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border: 1.5px solid #e5e0d6; border-radius: 50px; background: #fdfbf7; font-size: 13.5px; color: #444; transition: all .2s ease; }
    .risa-pref-chip input:checked + span { border-color: var(--gold); background: #fdf6e9; color: var(--gold); font-weight: 500; box-shadow: 0 0 0 2px rgba(183,138,60,0.15); }
    .risa-submit-wrap { display: flex; flex-direction: column; align-items: center; gap: 12px; margin-top: 8px; }
    .risa-btn { display: inline-flex; align-items: center; gap: 10px; padding: 15px 42px; background: linear-gradient(135deg, #b78a3c, #d9b06c); color: #fff; border: none; border-radius: 50px; font-family: inherit; font-size: 15px; font-weight: 600; cursor: pointer; transition: transform .2s, box-shadow .2s; box-shadow: 0 10px 25px rgba(183,138,60,0.28); }
    .risa-btn:hover { transform: translateY(-2px); }
    .risa-btn:disabled { opacity: .7; cursor: not-allowed; transform: none; }
    .risa-note { font-size: 12.5px; color: var(--grey); display: inline-flex; align-items: center; gap: 6px; }
    .risa-note i { color: var(--gold); }
    @media (max-width: 700px) { .risa-contact-container { padding: 32px 22px; } .risa-title { font-size: 26px; } .risa-grid { grid-template-columns: 1fr; } .risa-toast { top: 16px; right: 16px; left: 16px; min-width: auto; } }
  </style>
</head>
<body>

<?php if (!empty($successMsg)): ?>
  <div class="risa-toast success" id="risaToast">
    <div class="risa-toast-icon"><i class="fas fa-check"></i></div>
    <div class="risa-toast-content">
      <div class="risa-toast-title">Enquiry Sent Successfully!</div>
      <div class="risa-toast-msg"><?= htmlspecialchars($successMsg) ?></div>
    </div>
    <button class="risa-toast-close" onclick="closeRisaToast()" aria-label="Close"><i class="fas fa-times"></i></button>
    <div class="risa-toast-progress"></div>
  </div>
<?php elseif (!empty($errorMsg)): ?>
  <div class="risa-toast error" id="risaToast">
    <div class="risa-toast-icon"><i class="fas fa-exclamation"></i></div>
    <div class="risa-toast-content">
      <div class="risa-toast-title">Something went wrong</div>
      <div class="risa-toast-msg"><?= htmlspecialchars($errorMsg) ?></div>
    </div>
    <button class="risa-toast-close" onclick="closeRisaToast()" aria-label="Close"><i class="fas fa-times"></i></button>
    <div class="risa-toast-progress"></div>
  </div>
<?php endif; ?>

<section class="risa-contact-wrapper" data-aos="fade-up" data-aos-duration="1000">
  <div class="risa-contact-container">
    <div class="risa-form-head">
      <div class="risa-eyebrow"><span class="risa-line"></span>Get In Touch<span class="risa-line"></span></div>
      <h2 class="risa-title">Let's Build Something <span class="risa-gold-text">Structured</span></h2>
      <p class="risa-subtitle">Tell us about your project — we respond within 24 business hours.</p>
    </div>

    <form class="risa-form" method="POST" action="contact.php" id="risaContactForm">
      <div class="risa-grid">
        <div class="risa-field">
          <label><i class="fas fa-user"></i> Full Name <span class="req">*</span></label>
          <input type="text" name="name" placeholder="e.g. Rahul Sharma" required value="<?= htmlspecialchars($old['name'] ?? '') ?>" />
        </div>
        <div class="risa-field">
          <label><i class="fas fa-envelope"></i> Business Email <span class="req">*</span></label>
          <input type="email" name="email" placeholder="you@company.com" required value="<?= htmlspecialchars($old['email'] ?? '') ?>" />
        </div>
      </div>

      <div class="risa-grid">
        <div class="risa-field">
          <label><i class="fas fa-phone"></i> Phone Number <span class="req">*</span></label>
          <input type="tel" name="phone" placeholder="+91 90000 00000" pattern="[0-9+\s\-()]{8,15}" required value="<?= htmlspecialchars($old['phone'] ?? '') ?>" />
        </div>
        <div class="risa-field">
          <label><i class="fas fa-map-marker-alt"></i> City <span class="req">*</span></label>
          <input type="text" name="city" placeholder="e.g. Pune" required value="<?= htmlspecialchars($old['city'] ?? '') ?>" />
        </div>
      </div>

      <div class="risa-grid">
        <div class="risa-field">
          <label><i class="fas fa-building"></i> Company Name</label>
          <input type="text" name="company" placeholder="Your company name (optional)" value="<?= htmlspecialchars($old['company'] ?? '') ?>" />
        </div>
        <div class="risa-field">
          <label><i class="fas fa-cog"></i> Service Required <span class="req">*</span></label>
          <div class="risa-select-wrap">
            <select name="service" required>
              <option value="" disabled <?= empty($old['service']) ? 'selected' : '' ?>>Select a service…</option>
              <?php
                $services = ['Website Design & Development', 'Social Media Management', 'SEO & Online Visibility', 'Digital Advertising & Lead Gen', 'Brand Identity & Creative Design', 'Website Maintenance & Support', 'Analytics & Conversion Optimisation', 'Not Sure Yet'];
                foreach ($services as $s):
                  $sel = (isset($old['service']) && $old['service'] === $s) ? 'selected' : '';
              ?>
                <option value="<?= htmlspecialchars($s) ?>" <?= $sel ?>><?= htmlspecialchars($s) ?></option>
              <?php endforeach; ?>
            </select>
            <i class="fas fa-chevron-down risa-select-arrow"></i>
          </div>
        </div>
      </div>

      <div class="risa-field risa-full">
        <label><i class="fas fa-link"></i> Website or Social Profile</label>
        <input type="text" name="website_profile" placeholder="https://yourwebsite.com or @instagram" value="<?= htmlspecialchars($old['website'] ?? '') ?>" />
      </div>

      <div class="risa-field risa-full">
        <label><i class="fas fa-bullseye"></i> Business Goal / Current Challenge <span class="req">*</span></label>
        <textarea name="message" rows="3" required placeholder="e.g. 'We need more enquiries from our website' or 'Our social media is inconsistent'…"><?= htmlspecialchars($old['message'] ?? '') ?></textarea>
      </div>

      <div class="risa-field risa-full">
        <label><i class="fas fa-comments"></i> Preferred Contact Method</label>
        <div class="risa-pref-group">
          <?php
            $prefs = ['Email' => ['icon' => 'fa-envelope', 'label' => 'Email'], 'Phone Call' => ['icon' => 'fa-phone', 'label' => 'Phone Call'], 'WhatsApp' => ['icon' => 'fab fa-whatsapp', 'label' => 'WhatsApp']];
            $currentPref = $old['preference'] ?? 'Email';
            foreach ($prefs as $val => $p):
              $checked = ($currentPref === $val) ? 'checked' : '';
          ?>
            <label class="risa-pref-chip">
              <input type="radio" name="preference" value="<?= htmlspecialchars($val) ?>" <?= $checked ?> />
              <span><i class="<?= $p['icon'] ?>"></i> <?= $p['label'] ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="risa-field risa-full">
        <label><i class="fas fa-credit-card"></i> Preferred Payment Method <span class="req">*</span></label>
        <div class="risa-select-wrap">
          <select name="payment_preference" required>
            <option value="PayPal">PayPal (International)</option>
            <option value="Bank Transfer">Bank Transfer / UPI (India)</option>
          </select>
          <i class="fas fa-chevron-down risa-select-arrow"></i>
        </div>
      </div>

      <div class="risa-submit-wrap">
        <button type="submit" class="risa-btn">
          <i class="fas fa-paper-plane"></i> Send Enquiry
        </button>
        <p class="risa-note"><i class="fas fa-lock"></i> Your information is safe with us.</p>
      </div>
    </form>
  </div>
</section>

<script>
  function closeRisaToast() {
    var t = document.getElementById('risaToast');
    if (!t) return;
    t.classList.add('hide');
    setTimeout(function () { t.remove(); }, 450);
  }

  document.addEventListener('DOMContentLoaded', function () {
    var toast = document.getElementById('risaToast');
    if (toast) {
      setTimeout(function () { toast.classList.add('show'); }, 100);
      setTimeout(function () { closeRisaToast(); }, 6000);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    var form = document.getElementById('risaContactForm');
    if (form) {
      form.addEventListener('submit', function () {
        if (!form.checkValidity()) { form.reportValidity(); return; }
        var btn = form.querySelector('.risa-btn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
      });
    }
  });
</script>
</body>
</html>
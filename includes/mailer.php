<?php
// includes/mailer.php
// ตั้งค่า Gmail SMTP สำหรับส่งรหัส OTP จริง
define('SMTP_ENABLED', true); // เปิดใช้งานส่งอีเมลจริงแล้ว
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'ใส่อีเมล_Gmail_ของคุณ@gmail.com'); // <-- เปลี่ยนตรงนี้เป็นอีเมล Gmail ที่ใช้สร้าง App Password
define('SMTP_PASS', 'ibwukwyugywgivbp');               // App Password 16 หลักของคุณ
define('SMTP_FROM_NAME', 'AirStore Official');

function sendVerificationEmail($to_email, $username, $otp_code) {
    $subject = "รหัสยืนยันตัวตน (OTP) สำหรับสมัครสมาชิก AirStore";
    $html_body = "
    <div style='font-family: Prompt, sans-serif; max-width: 520px; margin: auto; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden;'>
      <div style='background: linear-gradient(135deg, #091526, #0284c7); color: #ffffff; padding: 24px; text-align: center;'>
        <h2 style='margin: 0;'>❄️ AirStore</h2>
        <p style='margin: 6px 0 0; opacity: 0.85; font-size: 14px;'>ยืนยันอีเมลเพื่อเปิดใช้งานบัญชีของคุณ</p>
      </div>
      <div style='padding: 28px; color: #1e293b; background: #ffffff;'>
        <p>สวัสดีคุณ <strong>" . htmlspecialchars($username) . "</strong>,</p>
        <p>กรุณานำรหัสยืนยันตัวตน (OTP) 6 หลักด้านล่างนี้ไปกรอกในหน้ายืนยันบัญชี ภายใน 10 นาที:</p>
        <div style='text-align: center; margin: 24px 0;'>
          <span style='display: inline-block; font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #0284c7; background: #f0f9ff; border: 2px dashed #38bdf8; padding: 12px 24px; border-radius: 12px;'>
            {$otp_code}
          </span>
        </div>
        <p style='font-size: 13px; color: #64748b;'>หากคุณไม่ได้ทำรายการสมัครสมาชิกนี้ สามารถเพิกเฉยต่ออีเมลฉบับนี้ได้ทันที</p>
      </div>
    </div>";

    // กรณีเปิดใช้งาน PHPMailer SMTP จริง (วางโฟลเดอร์ PHPMailer ไว้ใน includes/PHPMailer)
    if (SMTP_ENABLED && file_exists(__DIR__ . '/PHPMailer/src/PHPMailer.php')) {
        require_once __DIR__ . '/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/PHPMailer/src/SMTP.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
            $mail->addAddress($to_email, $username);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html_body;

            $mail->send();
            return ['sent' => true, 'mode' => 'smtp'];
        } catch (\Exception $e) {
            return ['sent' => false, 'mode' => 'fallback', 'error' => $mail->ErrorInfo];
        }
    }

    // โหมดทดสอบบน Localhost (ส่งค่ากลับให้หน้า verify_email.php แสดงกล่องจำลองอีเมล)
    return ['sent' => false, 'mode' => 'fallback'];
}
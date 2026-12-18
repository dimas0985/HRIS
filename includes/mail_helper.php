<?php
/**
 * Paycloud HRIS — SMTP Mailer Helper (PHPMailer + .env)
 * Gracefully handles unconfigured SMTP or delivery failures without crashing the app.
 */

require_once dirname(__DIR__) . '/config/mail.php';
require_once __DIR__ . '/functions.php';

$vendorAutoload = BASE_PATH . '/vendor/autoload.php';
if (file_exists($vendorAutoload)) {
    require_once $vendorAutoload;
}

use PHPMailer\PHPMailer\PHPMailer;

function build_email_wrapper(string $title, string $bodyHtml): string
{
    return '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:24px;background:#FFFDF9;font-family:Arial,sans-serif;color:#1E294B;">'
        . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #FCE7F3;border-radius:16px;overflow:hidden;">'
        . '<div style="background:linear-gradient(90deg,#EC4899,#8B5CF6);color:#ffffff;padding:20px 24px;">'
        . '<h2 style="margin:0;font-size:18px;">Paycloud HRIS</h2>'
        . '<p style="margin:4px 0 0 0;font-size:12px;opacity:0.9;">' . e($title) . '</p>'
        . '</div>'
        . '<div style="padding:24px;font-size:14px;line-height:1.6;color:#334155;">' . $bodyHtml . '</div>'
        . '<div style="padding:14px 24px;background:#FDF2F8;font-size:11px;color:#64748b;text-align:center;">'
        . 'Email ini dikirim secara otomatis oleh sistem Paycloud HRIS.'
        . '</div></div></body></html>';
}

function send_mail_smtp(string $toEmail, string $toName, string $subject, string $htmlBody, ?string $altBody = null): array
{
    if (!is_smtp_configured()) {
        return [
            'ok'         => false,
            'configured' => false,
            'error'      => 'Layanan email (SMTP) belum dikonfigurasi.',
        ];
    }

    if (!class_exists(PHPMailer::class)) {
        return [
            'ok'         => false,
            'configured' => true,
            'error'      => 'Library PHPMailer belum terpasang.',
        ];
    }

    $cfg = get_smtp_config();
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $cfg['username'];
        $mail->Password = $cfg['password'];
        $mail->Port = $cfg['port'];
        $mail->Timeout = 10;
        $mail->CharSet = 'UTF-8';

        if ($cfg['encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($cfg['encryption'] === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $mail->setFrom($cfg['from_email'], $cfg['from_name'] !== '' ? $cfg['from_name'] : 'Paycloud HRIS');
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $altBody ?? strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $htmlBody));

        $mail->send();
        return ['ok' => true, 'configured' => true, 'error' => null];
    } catch (Throwable $e) {
        return [
            'ok'         => false,
            'configured' => true,
            'error'      => 'Gagal mengirim email: ' . $e->getMessage(),
        ];
    }
}

function send_candidate_verification_email(string $toEmail, string $toName, string $rawToken): array
{
    $verifyUrl = BASE_URL . '/candidate/verify_email.php?token=' . urlencode($rawToken);
    $body = '<p>Halo <strong>' . e($toName) . '</strong>,</p>'
        . '<p>Terima kasih telah mendaftar di Portal Karir Paycloud. Silakan klik tombol di bawah ini untuk memverifikasi alamat email Anda:</p>'
        . '<p style="margin:24px 0;"><a href="' . e($verifyUrl) . '" style="display:inline-block;padding:12px 22px;background:#EC4899;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:bold;">Verifikasi Email Saya</a></p>'
        . '<p style="font-size:12px;color:#64748b;">Tautan ini berlaku selama <strong>24 jam</strong> dan hanya dapat digunakan satu kali.</p>';

    return send_mail_smtp(
        $toEmail,
        $toName,
        'Verifikasi Email Akun Kandidat — Paycloud HRIS',
        build_email_wrapper('Verifikasi Alamat Email', $body)
    );
}

function send_candidate_reset_password_email(string $toEmail, string $toName, string $rawToken): array
{
    $resetUrl = BASE_URL . '/candidate/reset_password.php?token=' . urlencode($rawToken);
    $body = '<p>Halo <strong>' . e($toName) . '</strong>,</p>'
        . '<p>Kami menerima permintaan untuk mengatur ulang password akun kandidat Anda. Klik tombol berikut untuk membuat password baru:</p>'
        . '<p style="margin:24px 0;"><a href="' . e($resetUrl) . '" style="display:inline-block;padding:12px 22px;background:#1E294B;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:bold;">Reset Password</a></p>'
        . '<p style="font-size:12px;color:#64748b;">Tautan ini berlaku selama <strong>60 menit</strong> dan hanya dapat digunakan satu kali. Abaikan email ini jika Anda tidak meminta reset password.</p>';

    return send_mail_smtp(
        $toEmail,
        $toName,
        'Reset Password Akun Kandidat — Paycloud HRIS',
        build_email_wrapper('Permintaan Reset Password', $body)
    );
}

function send_candidate_status_notification_email(
    string $toEmail,
    string $toName,
    string $position,
    string $appCode,
    string $newStatus,
    string $message
): array {
    $portalUrl = BASE_URL . '/candidate/login.php';
    $body = '<p>Halo <strong>' . e($toName) . '</strong>,</p>'
        . '<p>Status lamaran Anda (<strong>' . e($appCode) . '</strong>) untuk posisi <strong>' . e($position) . '</strong> telah diperbarui menjadi: <strong>' . e($newStatus) . '</strong>.</p>'
        . '<div style="padding:12px 16px;background:#F3E8FF;border-radius:10px;margin:16px 0;">' . nl2br(e($message)) . '</div>'
        . '<p><a href="' . e($portalUrl) . '" style="display:inline-block;padding:10px 18px;background:#EC4899;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:bold;">Pantau di Portal Kandidat</a></p>';

    return send_mail_smtp(
        $toEmail,
        $toName,
        "Pembaruan Status Lamaran: {$newStatus} — {$position}",
        build_email_wrapper('Pembaruan Status Seleksi', $body)
    );
}

function send_candidate_interview_notification_email(
    string $toEmail,
    string $toName,
    string $position,
    string $date,
    string $time,
    string $location,
    string $instructions
): array {
    $portalUrl = BASE_URL . '/candidate/login.php';
    $body = '<p>Halo <strong>' . e($toName) . '</strong>,</p>'
        . '<p>Anda dijadwalkan untuk mengikuti sesi wawancara posisi <strong>' . e($position) . '</strong>:</p>'
        . '<ul style="padding-left:18px;">'
        . '<li><strong>Tanggal:</strong> ' . e(format_date_id($date)) . '</li>'
        . '<li><strong>Waktu:</strong> ' . e(substr($time, 0, 5)) . ' WIB</li>'
        . '<li><strong>Lokasi / Tautan:</strong> ' . e($location) . '</li>'
        . ($instructions !== '' ? '<li><strong>Instruksi:</strong> ' . e($instructions) . '</li>' : '')
        . '</ul>'
        . '<p><a href="' . e($portalUrl) . '" style="display:inline-block;padding:10px 18px;background:#1E294B;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:bold;">Lihat Detail di Portal Kandidat</a></p>';

    return send_mail_smtp(
        $toEmail,
        $toName,
        "Jadwal Wawancara — {$position} (Paycloud)",
        build_email_wrapper('Undangan Wawancara', $body)
    );
}

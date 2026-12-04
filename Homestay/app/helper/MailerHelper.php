<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/EnvHelper.php';
require_once __DIR__ . '/../lib/PHPMailer-7.3.0/src/Exception.php';
require_once __DIR__ . '/../lib/PHPMailer-7.3.0/src/PHPMailer.php';
require_once __DIR__ . '/../lib/PHPMailer-7.3.0/src/SMTP.php';

/**
 * Sends transactional booking confirmation emails via SMTP using .env settings.
 */
class MailerHelper {
    private const PLACEHOLDER_USERNAMES = ['your_email@gmail.com', ''];
    private const PLACEHOLDER_PASSWORDS = ['your_16_char_app_password', ''];

    /**
     * Send a reservation confirmation email after a successful booking.
     */
    public static function sendReservationConfirmation(string $guestName, string $guestEmail, array $bookingResult): array {
        if (empty($bookingResult['success'])) {
            return ['success' => false, 'skipped' => true, 'message' => 'Booking was not successful.'];
        }

        $cleanEmail = trim($guestEmail);
        if ($cleanEmail === '' || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'skipped' => true, 'message' => 'Customer email address is missing or invalid.'];
        }

        $config = self::loadSmtpConfig();
        if (
            in_array(strtolower($config['username']), self::PLACEHOLDER_USERNAMES, true) ||
            in_array($config['password'], self::PLACEHOLDER_PASSWORDS, true)
        ) {
            return [
                'success' => false,
                'skipped' => true,
                'message' => 'SMTP credentials are not configured in .env yet.'
            ];
        }

        $displayName = trim($guestName) !== '' ? trim($guestName) : 'Valued Guest';
        $ref = (string)($bookingResult['booking_reference'] ?? ($bookingResult['reservation_id'] ?? 'GHS-BOOKING'));

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = $config['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['username'];
            $mail->Password   = $config['password'];
            $mail->SMTPSecure = $config['encryption'];
            $mail->Port       = $config['port'];
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom($config['from_address'], $config['from_name']);
            $mail->addAddress($cleanEmail, $displayName);

            $mail->isHTML(true);
            $mail->Subject = "Reservation Confirmed - {$ref} | Golden Homestay";
            $mail->Body    = self::buildReservationHtml($displayName, $bookingResult);
            $mail->AltBody = self::buildReservationPlainText($displayName, $bookingResult);

            $mail->send();

            return [
                'success' => true,
                'skipped' => false,
                'message' => "Confirmation email sent to {$cleanEmail}."
            ];
        } catch (Exception $e) {
            error_log('MailerHelper failed: ' . $mail->ErrorInfo);
            return [
                'success' => false,
                'skipped' => false,
                'message' => 'Email delivery failed: ' . $mail->ErrorInfo
            ];
        }
    }

    /**
     * Read and normalize SMTP configuration from .env.
     */
    private static function loadSmtpConfig(): array {
        $host = trim((string)EnvHelper::get('MAIL_HOST', 'smtp.gmail.com'));
        $port = (int)EnvHelper::get('MAIL_PORT', '587');
        $encRaw = strtolower(trim((string)EnvHelper::get('MAIL_ENCRYPTION', 'tls')));
        $encryption = ($encRaw === 'ssl' || $encRaw === 'smtps')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $username = trim((string)EnvHelper::get('MAIL_USERNAME', ''));
        $password = trim((string)EnvHelper::get('MAIL_PASSWORD', ''));

        // Google displays 16-character App Passwords in 4-character groups separated by spaces.
        if (preg_match('/^([a-z]{4}\s){3}[a-z]{4}$/i', $password)) {
            $password = str_replace(' ', '', $password);
        }

        $fromAddress = trim((string)EnvHelper::get('MAIL_FROM_ADDRESS', $username));
        if ($fromAddress === '' || strtolower($fromAddress) === 'your_email@gmail.com') {
            $fromAddress = $username;
        }
        $fromName = trim((string)EnvHelper::get('MAIL_FROM_NAME', 'Golden Homestay'));

        return [
            'host'         => $host !== '' ? $host : 'smtp.gmail.com',
            'port'         => $port > 0 ? $port : 587,
            'encryption'   => $encryption,
            'username'     => $username,
            'password'     => $password,
            'from_address' => $fromAddress,
            'from_name'    => $fromName !== '' ? $fromName : 'Golden Homestay'
        ];
    }

    /**
     * Build the HTML confirmation email body.
     */
    private static function buildReservationHtml(string $guestName, array $bookingResult): string {
        $summary = $bookingResult['summary'] ?? [];
        $ref = self::esc((string)($bookingResult['booking_reference'] ?? ($summary['booking_reference'] ?? '')));
        $name = self::esc($guestName);
        $checkInRaw = (string)($summary['check_in_date'] ?? '');
        $checkOutRaw = (string)($summary['check_out_date'] ?? '');
        $checkIn = $checkInRaw !== '' ? date('d M Y', strtotime($checkInRaw)) : '-';
        $checkOut = $checkOutRaw !== '' ? date('d M Y', strtotime($checkOutRaw)) : '-';
        $duration = (int)($summary['duration'] ?? 1);
        $nightLabel = $duration === 1 ? '1 Night' : "{$duration} Nights";
        $subtotal = number_format((float)($summary['subtotal'] ?? 0), 2);
        $taxes = number_format((float)($summary['taxes'] ?? 0), 2);
        $grandTotal = number_format((float)($summary['grand_total'] ?? 0), 2);
        $paymentMethod = self::esc((string)($summary['payment_method'] ?? 'Card'));
        $paymentStatus = self::esc((string)($summary['payment_status'] ?? 'PAID'));

        $roomsHtml = '';
        foreach (($summary['rooms'] ?? []) as $room) {
            $roomName = self::esc((string)($room['room_name'] ?? $room['room_id'] ?? 'Suite'));
            $roomType = self::esc((string)($room['room_type'] ?? ''));
            $typeSuffix = $roomType !== '' ? " <span style=\"color:#64748b;\">({$roomType})</span>" : '';
            $roomsHtml .= "<li style=\"margin:4px 0;\"><strong>{$roomName}</strong>{$typeSuffix}</li>";
        }
        if ($roomsHtml === '') {
            $roomsHtml = '<li>Confirmed Homestay Suite</li>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"></head>
<body style="margin:0; padding:24px; background-color:#f8fafc; font-family:Arial, Helvetica, sans-serif; color:#0f172a;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden;">
        <div style="background:#4f46e5; padding:24px; text-align:center; color:#ffffff;">
            <div style="font-size:13px; letter-spacing:1px; text-transform:uppercase; opacity:0.9;">Golden Homestay</div>
            <h1 style="margin:8px 0 0 0; font-size:22px;">Reservation Confirmed!</h1>
        </div>
        <div style="padding:24px;">
            <p style="margin:0 0 12px 0; font-size:15px;">Hi <strong>{$name}</strong>,</p>
            <p style="margin:0 0 20px 0; font-size:14px; color:#475569; line-height:1.5;">
                Your payment has been received and your homestay reservation is officially confirmed. Below are your booking details:
            </p>
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-bottom:20px;">
                <table style="width:100%; border-collapse:collapse; font-size:14px;">
                    <tr>
                        <td style="padding:6px 0; color:#64748b;">Booking Reference</td>
                        <td style="padding:6px 0; text-align:right; font-weight:bold; color:#4f46e5;">{$ref}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0; color:#64748b;">Check-in Date</td>
                        <td style="padding:6px 0; text-align:right; font-weight:bold;">{$checkIn}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0; color:#64748b;">Check-out Date</td>
                        <td style="padding:6px 0; text-align:right; font-weight:bold;">{$checkOut} ({$nightLabel})</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0; color:#64748b;">Payment Method</td>
                        <td style="padding:6px 0; text-align:right;">{$paymentMethod} ({$paymentStatus})</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0; color:#64748b;">Subtotal</td>
                        <td style="padding:6px 0; text-align:right;">RM {$subtotal}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0; color:#64748b;">Service Tax (6% SST)</td>
                        <td style="padding:6px 0; text-align:right;">RM {$taxes}</td>
                    </tr>
                    <tr>
                        <td style="padding:10px 0 4px 0; border-top:1px solid #cbd5e1; font-weight:bold;">Grand Total Paid</td>
                        <td style="padding:10px 0 4px 0; border-top:1px solid #cbd5e1; text-align:right; font-weight:bold; color:#16a34a; font-size:16px;">RM {$grandTotal}</td>
                    </tr>
                </table>
            </div>
            <div style="margin-bottom:20px;">
                <div style="font-size:13px; font-weight:bold; color:#334155; margin-bottom:6px;">Reserved Room(s):</div>
                <ul style="margin:0; padding-left:18px; font-size:14px; color:#1e293b;">{$roomsHtml}</ul>
            </div>
            <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:12px 14px; font-size:13px; color:#92400e;">
                <strong>Key Return Reminder:</strong> Please remember to return your room key by <strong>1:00 PM</strong> on your check-out date (<strong>{$checkOut}</strong>).
            </div>
        </div>
        <div style="background:#f1f5f9; padding:14px 24px; text-align:center; font-size:12px; color:#64748b;">
            Golden Homestay Management &bull; Automated Reservation Confirmation
        </div>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Build a plain-text fallback body for non-HTML mail clients.
     */
    private static function buildReservationPlainText(string $guestName, array $bookingResult): string {
        $summary = $bookingResult['summary'] ?? [];
        $ref = (string)($bookingResult['booking_reference'] ?? ($summary['booking_reference'] ?? ''));
        $checkIn = (string)($summary['check_in_date'] ?? '');
        $checkOut = (string)($summary['check_out_date'] ?? '');
        $duration = (int)($summary['duration'] ?? 1);
        $grandTotal = number_format((float)($summary['grand_total'] ?? 0), 2);
        $paymentMethod = (string)($summary['payment_method'] ?? 'Card');

        $roomNames = [];
        foreach (($summary['rooms'] ?? []) as $room) {
            $roomNames[] = (string)($room['room_name'] ?? $room['room_id'] ?? 'Suite');
        }
        $roomsStr = !empty($roomNames) ? implode(', ', $roomNames) : 'Confirmed Homestay Suite';

        return "Hi {$guestName},\n\n"
            . "Your Golden Homestay reservation is confirmed!\n\n"
            . "Booking Reference: {$ref}\n"
            . "Room(s): {$roomsStr}\n"
            . "Check-in: {$checkIn}\n"
            . "Check-out: {$checkOut} ({$duration} night(s))\n"
            . "Payment Method: {$paymentMethod}\n"
            . "Total Paid: RM {$grandTotal}\n\n"
            . "Reminder: Please return your room key by 1:00 PM on your check-out date.\n";
    }

    private static function esc(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

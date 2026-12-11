<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Kuala_Lumpur');

if (empty($_SESSION['log_in']) || empty($_SESSION['user_id'])) {
    header('Location: /Mini_Project/Homestay/public/index.php?page=rooms&auth=required&target=profile');
    exit;
}

require_once(__DIR__ . '/../config/db/database.php');
require_once(__DIR__ . '/../app/lib/dompdf/autoload.php');

$paymentId = trim((string)($_GET['payment_id'] ?? ''));
if ($paymentId === '' || !$conn) {
    http_response_code($paymentId === '' ? 400 : 503);
    exit($paymentId === '' ? 'A payment ID is required.' : 'The receipt is temporarily unavailable.');
}

// Scope the payment to the signed-in user. A payment ID by itself never grants access.
$sql = "SELECT p.payment_id, p.reservation_id, p.subtotal, p.taxes, p.grand_total,
               p.payment_method, p.payment_datetime, p.status,
               u.name AS customer_name, u.email AS customer_email
        FROM payments p
        JOIN reservation r ON r.reservation_id = p.reservation_id
        JOIN customer c ON c.cust_id = r.cust_id
        JOIN users u ON u.user_id = c.user_id
        WHERE p.payment_id = ? AND u.user_id = ?
        LIMIT 1";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    exit('The receipt is temporarily unavailable.');
}
$userId = (string)$_SESSION['user_id'];
$stmt->bind_param('ss', $paymentId, $userId);
$stmt->execute();
$payment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Return the same response for missing and other users' payment IDs.
$paymentStatus = strtoupper(trim((string)($payment['status'] ?? '')));
if (!$payment || !in_array($paymentStatus, ['PAID', 'VOID'], true)) {
    http_response_code(404);
    exit('Receipt not found.');
}

$isVoid = $paymentStatus === 'VOID';
$receiptTitle = $isVoid ? 'Refund Receipt' : 'Payment Receipt';
$receiptStatus = $isVoid ? 'VOIDED' : 'PAID';
$dateLabel = $isVoid ? 'Original payment date' : 'Date paid';
$amountLabel = $isVoid ? 'Voided amount' : 'Total paid';
$receiptNote = $isVoid
    ? 'This receipt records that the payment was voided and refunded in Golden Homestay’s records.'
    : 'This receipt confirms that payment was recorded by Golden Homestay.';
$receiptColor = $isVoid ? '#b91c1c' : '#15803d';
$downloadLabel = 'Download PDF';

function receiptEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$paidAt = strtotime((string)$payment['payment_datetime']);
$formattedDate = $paidAt ? date('d M Y, h:i A', $paidAt) : (string)$payment['payment_datetime'];

$pdfLogoPath = __DIR__ . '/assest/images/icon/receipt_logo.jpg';
$pdfLogoSrc = is_file($pdfLogoPath)
    ? 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents($pdfLogoPath))
    : '';
$webLogoSrc = '/Mini_Project/Homestay/public/assest/images/icon/brand_logo.png?v=1';

$buildReceiptContent = static function (string $logoSrc) use (
    $receiptTitle,
    $receiptStatus,
    $dateLabel,
    $formattedDate,
    $isVoid,
    $payment,
    $amountLabel,
    $receiptNote
): string {
    $brandCell = $logoSrc !== ''
        ? '<td class="brand-logo-cell"><img src="' . receiptEscape($logoSrc) . '" width="42" height="42" alt="Golden Homestay"></td>'
        : '';
    return '<table class="header"><tr>
        <td><table class="brand-lockup"><tr>' . $brandCell . '<td><h1>' . receiptEscape($receiptTitle) . '</h1><span class="muted">Golden Homestay</span></td></tr></table></td>
        <td class="status">' . receiptEscape($receiptStatus) . '<br><span class="muted">' . receiptEscape($dateLabel) . ': ' . receiptEscape($formattedDate) . '</span></td>
    </tr></table>
    <table class="details">
        <tr><td>' . ($isVoid ? 'Original transaction ID' : 'Receipt / Transaction ID') . '</td><td>' . receiptEscape($payment['payment_id']) . '</td></tr>
        <tr><td>Reservation ID</td><td>' . receiptEscape($payment['reservation_id']) . '</td></tr>
        <tr><td>' . ($isVoid ? 'Customer' : 'Paid by') . '</td><td>' . receiptEscape($payment['customer_name']) . '</td></tr>
        <tr><td>Email</td><td>' . receiptEscape($payment['customer_email']) . '</td></tr>
        <tr><td>Payment method</td><td>' . receiptEscape($payment['payment_method']) . '</td></tr>
        <tr><td>' . ($isVoid ? 'Original subtotal' : 'Subtotal') . '</td><td>RM ' . number_format((float)$payment['subtotal'], 2) . '</td></tr>
        <tr><td>' . ($isVoid ? 'Original taxes' : 'Taxes') . '</td><td>RM ' . number_format((float)$payment['taxes'], 2) . '</td></tr>
        <tr><td>' . ($isVoid ? 'Payment status' : 'Status') . '</td><td>' . receiptEscape($receiptStatus) . '</td></tr>
        <tr class="total"><td>' . receiptEscape($amountLabel) . '</td><td>RM ' . number_format((float)$payment['grand_total'], 2) . '</td></tr>
    </table>
    <p class="note">' . receiptEscape($receiptNote) . '</p>';
};

$html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
    @page { margin: 42px; }
    body { color: #0f172a; font-family: DejaVu Sans, sans-serif; font-size: 12px; }
    .header { width: 100%; border-bottom: 2px solid ' . $receiptColor . '; padding-bottom: 18px; margin-bottom: 24px; }
    .header td { vertical-align: top; }
    .brand-lockup { border-collapse: collapse; }
    .brand-lockup td { vertical-align: middle; padding: 0; }
    .brand-logo-cell { padding-right: 12px !important; width: 42px; }
    .brand-logo-cell img { display: block; width: 42px; height: 42px; }
    h1 { margin: 0 0 5px; font-size: 24px; }
    .muted { color: #64748b; }
    .status { color: ' . $receiptColor . '; font-weight: bold; text-align: right; }
    .details { width: 100%; border-collapse: collapse; }
    .details td { padding: 10px 8px; border-bottom: 1px solid #e2e8f0; }
    .details td:first-child { color: #64748b; }
    .details td:last-child { text-align: right; font-weight: bold; }
    .total td { border-top: 2px solid #cbd5e1; border-bottom: 0; padding-top: 16px; font-size: 16px; }
    .total td:last-child { color: ' . $receiptColor . '; }
    .note { margin-top: 28px; color: #64748b; }
</style></head><body>' . $buildReceiptContent($pdfLogoSrc) . '</body></html>';

$safePaymentId = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$payment['payment_id']);
if (($_GET['download'] ?? '') !== '1') {
    $downloadUrl = '?payment_id=' . rawurlencode((string)$payment['payment_id']) . '&download=1';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="/Mini_Project/Homestay/public/assest/images/icon/favicon.ico?v=1" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="/Mini_Project/Homestay/public/assest/images/icon/favicon-32x32.png?v=1"><title>' . receiptEscape($receiptTitle) . ' ' . receiptEscape($payment['payment_id']) . '</title><style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; background: #f1f5f9; color: #0f172a; font: 15px/1.5 Arial, sans-serif; }
        .page { width: min(720px, 100%); margin: 0 auto; }
        .actions { display: flex; justify-content: flex-end; margin-bottom: 14px; }
        .download { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 8px; background: #4f46e5; color: white; font-weight: 700; text-decoration: none; }
        .receipt { padding: 40px; border: 1px solid #e2e8f0; border-radius: 12px; background: white; }
        .header { width: 100%; border-bottom: 2px solid ' . $receiptColor . '; padding-bottom: 18px; margin-bottom: 24px; }
        .header td { vertical-align: top; }
        .brand-lockup { border-collapse: collapse; }
        .brand-lockup td { vertical-align: middle; padding: 0; }
        .brand-logo-cell { padding-right: 12px !important; width: 42px; }
        .brand-logo-cell img { display: block; width: 42px; height: 42px; object-fit: contain; }
        h1 { margin: 0 0 5px; font-size: 24px; }
        .muted { color: #64748b; }
        .status { color: ' . $receiptColor . '; font-weight: 700; text-align: right; }
        .details { width: 100%; border-collapse: collapse; }
        .details td { padding: 10px 8px; border-bottom: 1px solid #e2e8f0; }
        .details td:first-child { color: #64748b; }
        .details td:last-child { text-align: right; font-weight: 700; }
        .total td { border-top: 2px solid #cbd5e1; border-bottom: 0; padding-top: 16px; font-size: 16px; }
        .total td:last-child { color: ' . $receiptColor . '; }
        .note { margin-top: 28px; color: #64748b; }
        @media (max-width: 520px) { .receipt { padding: 22px; } }
    </style></head><body><main class="page"><div class="actions"><a class="download" href="' . receiptEscape($downloadUrl) . '">' . receiptEscape($downloadLabel) . '</a></div><section class="receipt">' . $buildReceiptContent($webLogoSrc) . '</section></main></body></html>';
    exit;
}

$options = new \Dompdf\Options();
$options->set('defaultFont', 'DejaVu Sans');
$options->set('isRemoteEnabled', false);
$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$dompdf->stream(($isVoid ? 'refund-receipt-' : 'receipt-') . $safePaymentId . '.pdf', ['Attachment' => true]);
exit;

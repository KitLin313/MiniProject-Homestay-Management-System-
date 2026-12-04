<?php
/**
 * Shared schema alignment helpers for the Data Dictionary VARCHAR-ID schema.
 */
class SchemaHelper {
    /**
     * Generate the next zero-padded prefixed string ID (e.g. R302, RE004, P004, C004, M004).
     */
    public static function generateNextId(mysqli $conn, string $table, string $column, string $prefix, int $digits = 3): string {
        if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column) || !preg_match('/^[A-Z]+$/', $prefix)) {
            throw new InvalidArgumentException("Invalid identifier parameters for ID generation");
        }

        $offset = strlen($prefix) + 1;
        $pattern = '^' . $prefix . '[0-9]+$';
        $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING(`{$column}`, {$offset}) AS UNSIGNED)), 0) AS max_num
                FROM `{$table}`
                WHERE `{$column}` REGEXP ? FOR UPDATE";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Failed to prepare ID generator for {$table}.{$column}: " . $conn->error);
        }

        $stmt->bind_param("s", $pattern);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $nextNum = ((int)($row['max_num'] ?? 0)) + 1;
        return $prefix . str_pad((string)$nextNum, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Resolve a room thumbnail URL against the public/assest/images/rooms folder.
     */
    public static function resolveRoomImageUrl(?string $pictureSupport, ?string $roomId): string {
        $cleanPic = ltrim(trim((string)$pictureSupport), '/');
        if ($cleanPic !== '') {
            $mappedPic = preg_replace('#^assets/#', 'assest/', $cleanPic);
            if (file_exists(__DIR__ . "/../../public/" . $cleanPic)) {
                return "/Mini_Project/Homestay/public/" . $cleanPic;
            }
            if (file_exists(__DIR__ . "/../../public/" . $mappedPic)) {
                return "/Mini_Project/Homestay/public/" . $mappedPic;
            }
            if (file_exists(__DIR__ . "/../../" . $cleanPic)) {
                return "/Mini_Project/Homestay/" . $cleanPic;
            }
        }

        $numericPart = preg_replace('/^R/i', '', trim((string)$roomId));
        if ($numericPart === '') {
            $numericPart = '101';
        }
        return "/Mini_Project/Homestay/public/assest/images/rooms/room_" . $numericPart . ".jpg";
    }

    /**
     * Normalize UI/API room status to Data Dictionary values: AVAILABLE | RESERVED | MAINTENANCE.
     */
    public static function normalizeRoomStatusForDb(?string $status): string {
        $norm = strtoupper(trim((string)$status));
        if ($norm === 'MAINTENANCE') {
            return 'MAINTENANCE';
        }
        if (in_array($norm, ['RESERVED', 'OCCUPIED', 'BOOKED'], true)) {
            return 'RESERVED';
        }
        return 'AVAILABLE';
    }

    /**
     * Normalize DB room status to lowercase UI tokens: available | occupied | maintenance.
     */
    public static function normalizeRoomStatusForUi(?string $status): string {
        $norm = strtoupper(trim((string)$status));
        if ($norm === 'MAINTENANCE') {
            return 'maintenance';
        }
        if (in_array($norm, ['RESERVED', 'OCCUPIED', 'BOOKED'], true)) {
            return 'occupied';
        }
        return 'available';
    }

    /**
     * Normalize payment method to Data Dictionary values: Card | DuitNow QR.
     */
    public static function normalizePaymentMethod(?string $method): string {
        $norm = strtolower(trim((string)$method));
        if (strpos($norm, 'qr') !== false || strpos($norm, 'duitnow') !== false) {
            return 'DuitNow QR';
        }
        return 'Card';
    }

    /**
     * Normalize user_id supporting both Data Dictionary VARCHAR(4) IDs ('U004') and legacy numeric inputs ('4').
     */
    public static function normalizeUserId($rawUserId, string $default = 'U004'): string {
        $val = trim((string)$rawUserId);
        if ($val === '') {
            return $default;
        }
        if (ctype_digit($val)) {
            return 'U' . str_pad($val, 3, '0', STR_PAD_LEFT);
        }
        return $val;
    }

    /**
     * Render a crisp dual-tone SVG maintenance emblem (gear + wrench).
     */
    public static function renderMaintenanceIcon(int $size = 20, string $extraClass = ''): string {
        $cls = trim('maint_emblem_svg ' . $extraClass);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="' . htmlspecialchars($cls, ENT_QUOTES) . '" aria-hidden="true">'
            . '<circle cx="6.5" cy="6.5" r="2.3" fill="currentColor" fill-opacity="0.22"/>'
            . '<path d="M6.5 2.3v1.4M6.5 9.3v1.4M2.3 6.5h1.4M9.3 6.5h1.4M3.6 3.6l1 1M8.4 8.4l1 1M9.4 3.6l-1 1M4.6 8.4l-1 1" stroke-width="1.8"/>'
            . '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z" fill="currentColor" fill-opacity="0.2"/>'
            . '</svg>';
    }
}

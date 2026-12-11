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
     * Normalize payment method to the supported Card method.
     */
    public static function normalizePaymentMethod(?string $method): string {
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
     * Validate and normalize an international phone number with country dial code.
     * Rejects local-only numbers (e.g. 0121212212) and invalid national lengths (e.g. +6012351646).
     *
     * @return array{valid: bool, formatted: string, message: string}
     */
    public static function validateAndFormatPhone(string $rawPhone, string $dialCode = '', string $countryIso = ''): array {
        $clean = str_replace(["\u{2013}", "\u{2014}", "–", "—"], '-', trim($rawPhone));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';

        if ($clean === '') {
            return ['valid' => false, 'formatted' => '', 'message' => 'Phone number is required.'];
        }

        if ($clean[0] !== '+') {
            return [
                'valid' => false,
                'formatted' => '',
                'message' => 'Please select a country code and enter a valid international phone number (e.g. +60 12-345 6789).'
            ];
        }

        if (!preg_match('/^\+[0-9][0-9 -]+$/', $clean)) {
            return [
                'valid' => false,
                'formatted' => '',
                'message' => 'Phone number may only contain a leading +, digits, spaces, and hyphens.'
            ];
        }

        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (!preg_match('/^[1-9][0-9]{6,14}$/', $digits)) {
            return [
                'valid' => false,
                'formatted' => '',
                'message' => 'Please enter a valid international phone number (7 to 15 digits including country code).'
            ];
        }

        $dialDigits = preg_replace('/\D+/', '', $dialCode) ?? '';
        if ($dialDigits !== '' && strpos($digits, $dialDigits) !== 0) {
            return [
                'valid' => false,
                'formatted' => '',
                'message' => 'Phone number does not match the selected country dial code.'
            ];
        }

        $formatted = '';
        $isoNorm = strtolower(trim($countryIso));

        if (strpos($digits, '60') === 0) {
            $national = substr($digits, 2);
            if ($national === '' || $national[0] === '0') {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid Malaysia phone number without a leading 0 after +60 (e.g. +60 12-345 6789).'
                ];
            }
            if (preg_match('/^1[15][0-9]{8}$/', $national)) {
                $formatted = '+60 ' . substr($national, 0, 2) . '-' . substr($national, 2, 4) . ' ' . substr($national, 6, 4);
            } elseif (preg_match('/^1[02-46-9][0-9]{7}$/', $national)) {
                $formatted = '+60 ' . substr($national, 0, 2) . '-' . substr($national, 2, 3) . ' ' . substr($national, 5, 4);
            } elseif (preg_match('/^3[0-9]{8}$/', $national)) {
                $formatted = '+60 3-' . substr($national, 1, 4) . ' ' . substr($national, 5, 4);
            } elseif (preg_match('/^[4-79][0-9]{7}$/', $national)) {
                $formatted = '+60 ' . $national[0] . '-' . substr($national, 1, 3) . ' ' . substr($national, 4, 4);
            } elseif (preg_match('/^8[2-9][0-9]{6}$/', $national)) {
                $formatted = '+60 ' . substr($national, 0, 2) . '-' . substr($national, 2, 3) . ' ' . substr($national, 5, 3);
            } else {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid Malaysia phone number (e.g. +60 12-345 6789 or +60 11-1234 5678).'
                ];
            }
        } elseif (strpos($digits, '65') === 0) {
            $national = substr($digits, 2);
            if (!preg_match('/^[3689][0-9]{7}$/', $national)) {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid 8-digit Singapore phone number (e.g. +65 9123 4567).'
                ];
            }
            $formatted = '+65 ' . substr($national, 0, 4) . ' ' . substr($national, 4, 4);
        } elseif ($digits[0] === '1') {
            $national = substr($digits, 1);
            if (!preg_match('/^[2-9][0-9]{2}[2-9][0-9]{6}$/', $national)) {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid 10-digit +1 phone number (e.g. +1 202-555-0123).'
                ];
            }
            $formatted = '+1 ' . substr($national, 0, 3) . '-' . substr($national, 3, 3) . '-' . substr($national, 6, 4);
        } elseif (strpos($digits, '673') === 0) {
            $national = substr($digits, 3);
            if (!preg_match('/^[2-578][0-9]{6}$/', $national)) {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid 7-digit Brunei phone number (e.g. +673 712 3456).'
                ];
            }
            $formatted = '+673 ' . substr($national, 0, 3) . ' ' . substr($national, 3, 4);
        } elseif (strpos($digits, '66') === 0) {
            $national = substr($digits, 2);
            if (preg_match('/^[689][0-9]{8}$/', $national)) {
                $formatted = '+66 ' . substr($national, 0, 2) . ' ' . substr($national, 2, 3) . ' ' . substr($national, 5, 4);
            } elseif (preg_match('/^[2-7][0-9]{7}$/', $national)) {
                $formatted = '+66 ' . $national[0] . ' ' . substr($national, 1, 3) . ' ' . substr($national, 4, 4);
            } else {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid Thailand phone number (e.g. +66 81 234 5678).'
                ];
            }
        } elseif (strpos($digits, '62') === 0) {
            $national = substr($digits, 2);
            if (!preg_match('/^[1-9][0-9]{7,11}$/', $national)) {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid Indonesia phone number (e.g. +62 812-3456-7890).'
                ];
            }
            $formatted = $clean;
        } elseif (strpos($digits, '86') === 0) {
            $national = substr($digits, 2);
            if (preg_match('/^1[3-9][0-9]{9}$/', $national)) {
                $formatted = '+86 ' . substr($national, 0, 3) . ' ' . substr($national, 3, 4) . ' ' . substr($national, 7, 4);
            } elseif (preg_match('/^[2-9][0-9]{8,11}$/', $national)) {
                $formatted = $clean;
            } else {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid China phone number (e.g. +86 138 0013 8000).'
                ];
            }
        } elseif (strpos($digits, '44') === 0) {
            $national = substr($digits, 2);
            if (!preg_match('/^[1-9][0-9]{8,9}$/', $national)) {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid UK phone number (e.g. +44 7911 123456).'
                ];
            }
            $formatted = $clean;
        } elseif (strpos($digits, '61') === 0) {
            $national = substr($digits, 2);
            if (preg_match('/^4[0-9]{8}$/', $national)) {
                $formatted = '+61 ' . substr($national, 0, 3) . ' ' . substr($national, 3, 3) . ' ' . substr($national, 6, 3);
            } elseif (preg_match('/^[2378][0-9]{8}$/', $national)) {
                $formatted = '+61 ' . $national[0] . ' ' . substr($national, 1, 4) . ' ' . substr($national, 5, 4);
            } else {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid Australia phone number (e.g. +61 412 345 678).'
                ];
            }
        } else {
            if ($isoNorm !== '' && strlen($digits) < 7) {
                return [
                    'valid' => false,
                    'formatted' => '',
                    'message' => 'Please enter a valid phone number for the selected country.'
                ];
            }
            $formatted = $clean;
            if ($dialDigits !== '' && strpos($formatted, '+' . $dialDigits . ' ') !== 0 && strpos($formatted, '+' . $dialDigits . '-') !== 0) {
                $rest = substr($digits, strlen($dialDigits));
                $formatted = $rest !== '' ? ('+' . $dialDigits . ' ' . $rest) : ('+' . $digits);
            }
        }

        // Normalize whitespace/dashes and guarantee compatibility with users.chk_users_phone (^[+]?[0-9][0-9 -]{7,20}$)
        $formatted = trim((string)preg_replace('/\s+/', ' ', $formatted));
        $formatted = trim((string)preg_replace('/-+/', '-', $formatted), ' -');
        if (!preg_match('/^\+[0-9][0-9 -]{7,20}$/', $formatted)) {
            $compact = $dialDigits !== '' && strpos($digits, $dialDigits) === 0
                ? ('+' . $dialDigits . ' ' . substr($digits, strlen($dialDigits)))
                : ('+' . $digits);
            $formatted = preg_match('/^\+[0-9][0-9 -]{7,20}$/', $compact) ? $compact : ('+' . $digits);
        }

        if (!preg_match('/^\+[0-9][0-9 -]{7,20}$/', $formatted)) {
            return [
                'valid' => false,
                'formatted' => '',
                'message' => 'Please enter a valid international phone number (e.g. +60 12-345 6789).'
            ];
        }

        return [
            'valid' => true,
            'formatted' => $formatted,
            'message' => ''
        ];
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

    /**
     * Evaluate whether a customer has completed both phone number and password changes required before booking.
     *
     * @return array{ready: bool, missing_phone: bool, must_change_password: bool, title: string, message: string}
     */
    public static function evaluateReservationSetup(?string $phoneNum, $mustChangePassword): array {
        $missingPhone = trim((string)$phoneNum) === '';
        $needsPwChange = (bool)(int)$mustChangePassword;

        if ($missingPhone && $needsPwChange) {
            return [
                'ready' => false,
                'missing_phone' => true,
                'must_change_password' => true,
                'title' => 'Complete Account Setup First',
                'message' => 'Before making a reservation, please update your Contact Phone Number and change your temporary password (sent to your email) in My Profile.'
            ];
        }
        if ($missingPhone) {
            return [
                'ready' => false,
                'missing_phone' => true,
                'must_change_password' => false,
                'title' => 'Phone Number Required',
                'message' => 'Before making a reservation, please add your Contact Phone Number in My Profile.'
            ];
        }
        if ($needsPwChange) {
            return [
                'ready' => false,
                'missing_phone' => false,
                'must_change_password' => true,
                'title' => 'Password Update Required',
                'message' => 'Before making a reservation, please change your temporary password (sent to your email) in My Profile.'
            ];
        }

        return [
            'ready' => true,
            'missing_phone' => false,
            'must_change_password' => false,
            'title' => '',
            'message' => ''
        ];
    }

    /**
     * Load a user's live reservation setup readiness (phone_num & must_change_password) from the database.
     *
     * @return array{ready: bool, missing_phone: bool, must_change_password: bool, title: string, message: string}
     */
    public static function getReservationSetupStatus(mysqli $conn, string $userId): array {
        $uid = trim($userId);
        if ($uid === '') {
            return [
                'ready' => false,
                'missing_phone' => true,
                'must_change_password' => false,
                'title' => 'Account Verification Required',
                'message' => 'Please sign in again before making a reservation.'
            ];
        }

        $stmt = $conn->prepare("SELECT phone_num, must_change_password FROM users WHERE user_id = ? LIMIT 1");
        if (!$stmt) {
            return self::evaluateReservationSetup('', 0);
        }
        $stmt->bind_param("s", $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return [
                'ready' => false,
                'missing_phone' => true,
                'must_change_password' => false,
                'title' => 'Account Not Found',
                'message' => 'Your user profile could not be verified. Please sign in again.'
            ];
        }

        return self::evaluateReservationSetup($row['phone_num'] ?? null, $row['must_change_password'] ?? 0);
    }

    /**
     * Normalize, trim, and deduplicate room IDs from a comma-separated string or array.
     *
     * @return string[]
     */
    public static function normalizeRoomIds($rawRooms): array {
        if (is_string($rawRooms)) {
            $rawRooms = str_contains($rawRooms, ',') ? explode(',', $rawRooms) : [$rawRooms];
        } elseif (!is_array($rawRooms)) {
            return [];
        }

        $clean = [];
        foreach ($rawRooms as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $trimmed = trim((string)$item);
            if ($trimmed !== '') {
                $clean[] = $trimmed;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * Strictly validate booking check-in date (YYYY-MM-DD, not in the past) and duration (min..max nights).
     *
     * @return array{valid: bool, check_in: string, check_out: string, duration: int, message: string}
     */
    public static function validateBookingDates($rawCheckIn, $rawDuration, int $minNights = 1, int $maxNights = 99): array {
        if (!is_scalar($rawCheckIn)) {
            return ['valid' => false, 'check_in' => '', 'check_out' => '', 'duration' => 0, 'message' => 'Invalid check-in date.'];
        }

        $checkInStr = trim((string)$rawCheckIn);
        if ($checkInStr === '') {
            return ['valid' => false, 'check_in' => '', 'check_out' => '', 'duration' => 0, 'message' => 'Check-in date is required.'];
        }

        $checkInDt = DateTime::createFromFormat('!Y-m-d', $checkInStr);
        if (!$checkInDt || $checkInDt->format('Y-m-d') !== $checkInStr) {
            return ['valid' => false, 'check_in' => '', 'check_out' => '', 'duration' => 0, 'message' => 'Invalid check-in date format. Please use YYYY-MM-DD.'];
        }

        $today = date('Y-m-d');
        if ($checkInStr < $today) {
            return ['valid' => false, 'check_in' => '', 'check_out' => '', 'duration' => 0, 'message' => 'Check-in date cannot be earlier than today.'];
        }

        if (is_bool($rawDuration) || !is_scalar($rawDuration)) {
            return ['valid' => false, 'check_in' => '', 'check_out' => '', 'duration' => 0, 'message' => "Stay duration must be between {$minNights} and {$maxNights} nights."];
        }
        $durStr = trim((string)$rawDuration);
        $durInt = filter_var($durStr, FILTER_VALIDATE_INT);
        if ($durInt === false || $durInt < $minNights || $durInt > $maxNights) {
            return ['valid' => false, 'check_in' => '', 'check_out' => '', 'duration' => 0, 'message' => "Stay duration must be between {$minNights} and {$maxNights} nights."];
        }

        $checkOutDt = (clone $checkInDt)->modify("+{$durInt} days");
        $checkOutStr = $checkOutDt->format('Y-m-d');

        return [
            'valid' => true,
            'check_in' => $checkInStr,
            'check_out' => $checkOutStr,
            'duration' => (int)$durInt,
            'message' => ''
        ];
    }
}

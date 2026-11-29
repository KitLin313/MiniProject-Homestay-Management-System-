<?php
require_once(__DIR__ . "/Facility.php");
require_once(__DIR__ . "/../helper/SchemaHelper.php");

class Room {
    private $room_id;
    private $room_name;
    private $price_per_night;
    private $room_type;
    private $capacity;
    private $description;
    private $status;
    private $picture_support;
    private $facilities = [];

    // Constructor
    public function __construct(
        $room_id = null,
        $room_name = '',
        $price_per_night = 0.0,
        $room_type = '',
        $capacity = 1,
        $description = '',
        $status = 'available',
        $picture_support = '',
        $facilities = []
    ) {
        $this->room_id = $room_id !== null ? trim((string)$room_id) : null;
        $this->room_name = $room_name;
        $this->price_per_night = (float)$price_per_night;
        $this->room_type = $room_type;
        $this->capacity = (int)$capacity;
        $this->description = $description;
        $this->status = SchemaHelper::normalizeRoomStatusForUi($status ?: 'available');
        $this->picture_support = $picture_support;
        $this->facilities = is_array($facilities) ? $facilities : [];
    }

    // Getters
    public function get_room_id() {
        return $this->room_id;
    }
    public function getRoomId() {
        return $this->room_id;
    }

    public function get_room_name() {
        return $this->room_name;
    }
    public function getRoomName() {
        return $this->room_name;
    }

    public function get_price_per_night() {
        return $this->price_per_night;
    }
    public function getPricePerNight() {
        return $this->price_per_night;
    }

    public function get_room_type() {
        return $this->room_type;
    }
    public function getRoomType() {
        return $this->room_type;
    }

    public function get_capacity() {
        return $this->capacity;
    }
    public function getCapacity() {
        return $this->capacity;
    }

    public function get_description() {
        return $this->description;
    }
    public function getDescription() {
        return $this->description;
    }

    public function get_status() {
        return $this->status;
    }
    public function getStatus() {
        return $this->status;
    }

    public function get_picture_support() {
        return $this->picture_support;
    }
    public function getPictureSupport() {
        return $this->picture_support;
    }

    public function get_facilities() {
        return $this->facilities;
    }
    public function getFacilities() {
        return $this->facilities;
    }

    // Setters
    public function set_room_id($room_id) {
        $this->room_id = $room_id !== null ? trim((string)$room_id) : null;
    }
    public function setRoomId($room_id) {
        $this->room_id = $room_id !== null ? trim((string)$room_id) : null;
    }

    public function set_room_name($room_name) {
        $this->room_name = $room_name;
    }
    public function setRoomName($room_name) {
        $this->room_name = $room_name;
    }

    public function set_price_per_night($price_per_night) {
        $this->price_per_night = (float)$price_per_night;
    }
    public function setPricePerNight($price_per_night) {
        $this->price_per_night = (float)$price_per_night;
    }

    public function set_room_type($room_type) {
        $this->room_type = $room_type;
    }
    public function setRoomType($room_type) {
        $this->room_type = $room_type;
    }

    public function set_capacity($capacity) {
        $this->capacity = (int)$capacity;
    }
    public function setCapacity($capacity) {
        $this->capacity = (int)$capacity;
    }

    public function set_description($description) {
        $this->description = $description;
    }
    public function setDescription($description) {
        $this->description = $description;
    }

    public function set_status($status) {
        $this->status = SchemaHelper::normalizeRoomStatusForUi($status);
    }
    public function setStatus($status) {
        $this->status = SchemaHelper::normalizeRoomStatusForUi($status);
    }

    public function set_picture_support($picture_support) {
        $this->picture_support = $picture_support;
    }
    public function setPictureSupport($picture_support) {
        $this->picture_support = $picture_support;
    }

    public function set_facilities(array $facilities) {
        $this->facilities = $facilities;
    }
    public function setFacilities(array $facilities) {
        $this->facilities = $facilities;
    }

    public function addFacility($facility) {
        $this->facilities[] = $facility;
    }

    // Helper Methods
    public function isAvailable() {
        return strtolower($this->status) === 'available';
    }

    public function isOccupied() {
        return in_array(strtolower($this->status), ['occupied', 'booked', 'reserved'], true);
    }

    public function isMaintenance() {
        return strtolower($this->status) === 'maintenance';
    }

    /**
     * Extracts or constructs a clean suite code (e.g., 'Suite A-101')
     */
    public function getSuiteCode() {
        if (!empty($this->room_name) && preg_match('/([A-Z]-\d+)/i', $this->room_name, $m)) {
            return "Suite " . strtoupper($m[1]);
        }
        if ($this->room_id) {
            $numPart = preg_replace('/^[A-Z]+/i', '', (string)$this->room_id);
            if ($numPart !== '' && ctype_digit(substr($numPart, 0, 1))) {
                $letter = chr(64 + max(1, min(26, (int)substr($numPart, 0, 1))));
                return "Suite {$letter}-{$numPart}";
            }
            return "Suite {$this->room_id}";
        }
        return "Suite Unit";
    }

    /**
     * Formatted price with RM prefix
     */
    public function getFormattedPrice() {
        return 'RM ' . number_format($this->price_per_night, 2);
    }

    /**
     * Convert Room object to array representation
     */
    public function toArray() {
        $facilityList = [];
        foreach ($this->facilities as $fac) {
            if ($fac instanceof Facility) {
                $facilityList[] = $fac->toArray();
            } elseif (is_array($fac)) {
                $facilityList[] = $fac;
            } else {
                $facilityList[] = ['facility_name' => (string)$fac];
            }
        }

        return [
            'room_id' => $this->room_id,
            'room_name' => $this->room_name,
            'price_per_night' => $this->price_per_night,
            'formatted_price' => $this->getFormattedPrice(),
            'room_type' => $this->room_type,
            'capacity' => $this->capacity,
            'description' => $this->description,
            'status' => $this->status,
            'picture_support' => $this->picture_support,
            'suite_code' => $this->getSuiteCode(),
            'is_available' => $this->isAvailable(),
            'facilities' => $facilityList
        ];
    }
}
?>

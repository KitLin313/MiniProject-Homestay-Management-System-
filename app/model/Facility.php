<?php
class Facility {
    private $facility_id;
    private $facility_name;
    private $category;
    private $description;
    private $quantity;

    public function __construct($facility_id = null, $facility_name = '', $category = '', $description = '', $quantity = 1) {
        $this->facility_id = $facility_id;
        $this->facility_name = $facility_name;
        $this->category = $category;
        $this->description = $description;
        $this->quantity = $quantity;
    }

    // Getters (snake_case and camelCase)
    public function get_facility_id() {
        return $this->facility_id;
    }
    public function getFacilityId() {
        return $this->facility_id;
    }

    public function get_facility_name() {
        return $this->facility_name;
    }
    public function getFacilityName() {
        return $this->facility_name;
    }

    public function get_category() {
        return $this->category;
    }
    public function getCategory() {
        return $this->category;
    }

    public function get_description() {
        return $this->description;
    }
    public function getDescription() {
        return $this->description;
    }

    public function get_quantity() {
        return $this->quantity;
    }
    public function getQuantity() {
        return $this->quantity;
    }

    // Setters
    public function set_facility_id($facility_id) {
        $this->facility_id = $facility_id;
    }
    public function setFacilityId($facility_id) {
        $this->facility_id = $facility_id;
    }

    public function set_facility_name($facility_name) {
        $this->facility_name = $facility_name;
    }
    public function setFacilityName($facility_name) {
        $this->facility_name = $facility_name;
    }

    public function set_category($category) {
        $this->category = $category;
    }
    public function setCategory($category) {
        $this->category = $category;
    }

    public function set_description($description) {
        $this->description = $description;
    }
    public function setDescription($description) {
        $this->description = $description;
    }

    public function set_quantity($quantity) {
        $this->quantity = $quantity;
    }
    public function setQuantity($quantity) {
        $this->quantity = $quantity;
    }

    public function toArray() {
        return [
            'facility_id' => $this->facility_id,
            'facility_name' => $this->facility_name,
            'category' => $this->category,
            'description' => $this->description,
            'quantity' => $this->quantity
        ];
    }
}
?>

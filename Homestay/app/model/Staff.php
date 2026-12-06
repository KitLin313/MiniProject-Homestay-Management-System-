<?php
class Staff {
    private $staff_id;
    private $user_id;
    private $name;
    private $email;
    private $phone_num;
    private $salary;
    private $position;

    public function __construct($staff_id, $user_id, $name, $email, $phone_num, $salary, $position = null) {
        $this->staff_id = trim((string)$staff_id);
        $this->user_id = trim((string)$user_id);
        $this->name = trim((string)$name);
        $this->email = trim((string)$email);
        $this->phone_num = trim((string)$phone_num);
        $this->salary = (float)$salary;
        $this->position = $position !== null ? trim((string)$position) : null;
    }

    public function get_staff_id() { return $this->staff_id; }
    public function get_user_id() { return $this->user_id; }
    public function get_name() { return $this->name; }
    public function get_email() { return $this->email; }
    public function get_phone_num() { return $this->phone_num; }
    public function get_salary() { return $this->salary; }
    public function get_position() { return $this->position; }

    public function toArray() {
        return [
            'staff_id' => $this->staff_id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'email' => $this->email,
            'phone_num' => $this->phone_num,
            'salary' => $this->salary,
            'position' => $this->position
        ];
    }
}

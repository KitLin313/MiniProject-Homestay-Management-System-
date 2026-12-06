# 3NF Database Design - SQL Queries & Insert Order Guide

This documentation provides the complete architectural breakdown, table schema definitions, and strict **data insertion order** for the **3NF Normalized Database Design** aligned with **Section 2.7 Data Dictionary** (`Untitled document.md`).

---

## 📁 Folder Structure

All SQL queries and scripts are stored in this directory (`sql_query/`):

```text
sql_query/
│
├── README.md                   # Complete architectural guide & insert sequence documentation
├── complete_query.txt          # Consolidated DDL, DML sample data, and verification JOIN queries
├── create_tables.txt           # DDL schema script creating all 14 tables in dependency order
├── insert_data.txt             # DML script inserting sample records in strict FK order
│
├── 01_users.txt                # Table 1: USERS (Base Independent Table)
├── 02_room.txt                 # Table 2: ROOM (Base Independent Table)
├── 03_facilities.txt           # Table 3: FACILITIES (Base Independent Table)
├── 04_schedules.txt            # Table 4: SCHEDULES (Base Independent Table)
├── 05_admin.txt                # Table 5: ADMIN (Dependent on USERS)
├── 06_staff.txt                # Table 6: STAFF (Dependent on USERS)
├── 07_customer.txt             # Table 7: CUSTOMER (Dependent on USERS)
├── 08_room_facilities.txt      # Table 8: ROOM_FACILITIES (Dependent on ROOM, FACILITIES)
├── 09_staff_scheduling.txt     # Table 9: STAFF_SCHEDULING (Dependent on STAFF, SCHEDULES)
├── 10_leave_request.txt        # Table 10: LEAVE_REQUEST (Dependent on STAFF, ADMIN)
├── 11_reservation.txt          # Table 11: RESERVATION (Dependent on CUSTOMER)
├── 12_maintenance.txt          # Table 12: MAINTENANCE (Dependent on CUSTOMER, ROOM)
├── 13_room_reservation.txt     # Table 13: ROOM_RESERVATION (Dependent on ROOM, RESERVATION)
└── 14_payments.txt             # Table 14: PAYMENTS (Dependent on RESERVATION)
```

---

> [!NOTE]
> **Existence Check & Data Dictionary Alignment**: All DDL scripts (`complete_query.txt`, `create_tables.txt`, and individual table files) drop and recreate tables cleanly (`DROP TABLE IF EXISTS ...`), use the Data Dictionary's string identifier primary/foreign keys (`U001`, `C001`, `A001`, `S001`, `R101`, `F001`, `SE001`, `L001`, `RE001`, `M001`, `P001`), enforce domain/range/limit `CHECK` constraints, and match the exact table names (`customer`, `room`, `room_reservation`, etc.).

> [!IMPORTANT]
> **Data Dictionary Alignment Notes**:
> 1. `PAYMENTS.reservation_id` was listed as `VARCHAR(4)` in the Data Dictionary, whereas `RESERVATION.reservation_id` and `ROOM_RESERVATION.reservation_id` are `VARCHAR(5)` (e.g., `'RE001'`). In DDL, `payments.reservation_id` is set to `VARCHAR(5)` so the foreign key matches `reservation(reservation_id)` and stores 5-character IDs.
> 2. `RESERVATION.cust_id` references `customer(cust_id)` (fixing the Data Dictionary validation text mention of `USER`).
> 3. Past-date limits on `reserve_date`, `check_in_date`, and `check_out_date` are enforced at the application/trigger layer because MySQL/MariaDB forbids `CURDATE()` inside `CHECK` constraints.

## 📊 3NF Relational Architecture Breakdown

The schema models the Golden Homestay management ecosystem normalized to **Third Normal Form (3NF)**:
- **Atomicity (1NF)**: Every column stores single atomic scalar values without composite or repeating groups.
- **Full Functional Dependency (2NF)**: All non-key attributes are fully functionally dependent on the entire primary key (especially in composite-key junction tables `ROOM_FACILITIES`, `STAFF_SCHEDULING`, and `ROOM_RESERVATION`).
- **No Transitive Dependency (3NF)**: Attributes dependent on non-candidate keys have been isolated into dedicated normalized entities (separating user subtypes into `ADMIN`, `STAFF`, and `CUSTOMER`).

### Entity Catalog (14 Tables)

| # | Entity Name | Primary Key (PK) | Foreign Keys (FK) | Role / Purpose |
|---|---|---|---|---|
| 1 | `USERS` | `user_id` (`VARCHAR(4)`) | *None* | Central login credentials, personal contact, role (`Customer`/`Staff`/`Admin`), and boolean active status |
| 2 | `ROOM` | `room_id` (`VARCHAR(4)`) | *None* | Homestay room inventory with `room_name`, nightly rate, type, capacity, and status (`MAINTENANCE`/`AVAILABLE`/`RESERVED`) |
| 3 | `FACILITIES` | `facility_id` (`VARCHAR(4)`) | *None* | Master catalog of amenities and physical features available |
| 4 | `SCHEDULES` | `schedule_id` (`VARCHAR(5)`) | *None* | Working shifts, dates, start times, and end times (`end_time > start_time`) |
| 5 | `ADMIN` | `admin_id` (`VARCHAR(4)`) | `user_id` &rarr; `USERS` | Administrator subtype entity |
| 6 | `STAFF` | `staff_id` (`VARCHAR(4)`) | `user_id` &rarr; `USERS` | Staff subtype entity with non-negative `salary` and `position` |
| 7 | `CUSTOMER` | `cust_id` (`VARCHAR(4)`) | `user_id` &rarr; `USERS` | Customer subtype entity with physical `address` |
| 8 | `ROOM_FACILITIES` | `(room_id, facility_id)` | `room_id` &rarr; `ROOM`<br>`facility_id` &rarr; `FACILITIES` | Junction resolving M:N relationship between rooms and facilities with `quantity > 0` |
| 9 | `STAFF_SCHEDULING` | `(staff_id, schedule_id)` | `staff_id` &rarr; `STAFF`<br>`schedule_id` &rarr; `SCHEDULES` | Junction assigning staff members to specific work shifts |
| 10 | `LEAVE_REQUEST` | `leave_id` (`VARCHAR(4)`) | `staff_id` &rarr; `STAFF`<br>`admin_id` &rarr; `ADMIN` | Staff leave applications with boolean `status` (`TRUE` = Approved, `FALSE` = Rejected) |
| 11 | `RESERVATION` | `reservation_id` (`VARCHAR(5)`) | `cust_id` &rarr; `CUSTOMER` | Booking header created by customers |
| 12 | `MAINTENANCE` | `maintenance_id` (`VARCHAR(4)`) | `cust_id` &rarr; `CUSTOMER`<br>`room_id` &rarr; `ROOM` | Maintenance tickets with severity `type` (`URGENT`/`LOW`/`MEDIUM`/`HIGH`) and `status` (`COMPLETED`/`IN PROGRESS`/`PENDING`) |
| 13 | `ROOM_RESERVATION` | `(room_id, reservation_id)` | `room_id` &rarr; `ROOM`<br>`reservation_id` &rarr; `RESERVATION` | Line-item junction linking reserved rooms, check-in/out dates, and stay `duration` |
| 14 | `PAYMENTS` | `payment_id` (`VARCHAR(4)`) | `reservation_id` &rarr; `RESERVATION` | Payment records with positive totals, `payment_method` (`Card`/`DuitNow QR`), and `status` (`VOID`/`PAID`/`IN PROGRESS`) |

---

## 🔄 Strict Data Insertion Order

In a relational database with foreign key constraints, **parent records must exist prior to inserting child records**. Attempting to insert in an arbitrary order will result in a `Foreign Key Constraint Violation (Error 1452: Cannot add or update a child row)`.

```text
                    [ 01. USERS ]         [ 02. ROOM ]     [ 03. FACILITIES ]    [ 04. SCHEDULES ]
                     /    |    \             |     \           /                        |
                    /     |     \            |      \         /                         |
                   v      v      v           |       v       v                          |
            [05. ADMIN] [06. STAFF] [07. CUSTOMER]   [08. ROOM_FACILITIES]              |
                |          |  \          |     \                                        |
                |          |   \         |      \                                       |
                |   +------+    v        |       v                                      |
                |   |      [09. STAFF_   |   [12. MAINTENANCE]                          |
                |   |       SCHEDULING]  |                                              |
                v   v            ^       v                                              |
            [10. LEAVE_REQUEST]  +-------+----------------------------------------------+
                                         |
                                         v
                                  [11. RESERVATION]
                                       /         \
                                      v           v
                          [13. ROOM_RESERVATION]  [14. PAYMENTS]
```

### Stage 1: Tier 1 Independent Parent Tables (Zero FK Dependencies)
1. **`01_users.txt` &rarr; `users`**
2. **`02_room.txt` &rarr; `room`**
3. **`03_facilities.txt` &rarr; `facilities`**
4. **`04_schedules.txt` &rarr; `schedules`**

### Stage 2: Tier 2 First-Level Subtypes & Junctions (Single FK Level)
5. **`05_admin.txt` &rarr; `admin`** (requires `users`)
6. **`06_staff.txt` &rarr; `staff`** (requires `users`)
7. **`07_customer.txt` &rarr; `customer`** (requires `users`)
8. **`08_room_facilities.txt` &rarr; `room_facilities`** (requires `room`, `facilities`)

### Stage 3: Tier 3 Second-Level Dependent Entities
9. **`09_staff_scheduling.txt` &rarr; `staff_scheduling`** (requires `staff`, `schedules`)
10. **`10_leave_request.txt` &rarr; `leave_request`** (requires `staff`, `admin`)
11. **`11_reservation.txt` &rarr; `reservation`** (requires `customer`)
12. **`12_maintenance.txt` &rarr; `maintenance`** (requires `customer`, `room`)

### Stage 4: Tier 4 Third-Level Child Entities
13. **`13_room_reservation.txt` &rarr; `room_reservation`** (requires `room`, `reservation`)
14. **`14_payments.txt` &rarr; `payments`** (requires `reservation`)

---

## 🗑️ Safe Deletion & Truncation Order (Reverse Order)

If you need to wipe or reset your database data without disabling foreign key checks, execute deletions in the **exact reverse order**:

1. `payments`
2. `room_reservation`
3. `maintenance`
4. `reservation`
5. `leave_request`
6. `staff_scheduling`
7. `room_facilities`
8. `customer`
9. `staff`
10. `admin`
11. `schedules`
12. `facilities`
13. `room`
14. `users`

Alternatively, execute `DROP TABLE IF EXISTS` with `SET FOREIGN_KEY_CHECKS = 0`, as automated at the top of `create_tables.txt` and `complete_query.txt`.

---

## 🚀 How to Execute

### Option A: Complete All-in-One Execution (Recommended)
Open **phpMyAdmin**, **MySQL Workbench**, or your command line terminal, and execute:
```bash
mysql -u root -p < complete_query.txt
```
Or copy and paste the contents of `complete_query.txt` directly into the SQL query box of phpMyAdmin.

### Option B: Step-by-Step Execution
1. Run `create_tables.txt` to generate all 14 tables with indexes, foreign keys, and `CHECK` constraints.
2. Run `insert_data.txt` to populate all tables with compliant sample data.

### Option C: Individual File Execution
Run files sequentially from `01_users.txt` to `14_payments.txt` according to their numeric prefix.

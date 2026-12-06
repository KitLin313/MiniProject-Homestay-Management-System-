## **2.7 Data dictionary**

**USERS**

This table is responsible for storing users' information and login credentials, which are used to authenticate and differentiate users ( **CUSTOMER**, **STAFF**,  **ADMIN** )  when accessing the system.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| user\_id | VARCHAR | 4 | PK | It is a unique string. For example, "U001". | Null value check: This field cannot be blank as it helps identify records uniquely. |
| role | VARCHAR | 8 |  | It identifies the type of users such as "customer", "staff" and "admin" to direct specific user types to different pages and functionality. | Range Check: The field can only be “Customer”, “Staff” and “Admin”   |
| name | VARCHAR | 30 |  | Full name of the user(customer, staff, admin) | Null value check: This field should not be empty because it can be useful during display profile page and marketing for promotion by sending email or phone call. |
| email | VARCHAR | 50 |  | User’s email address for login and system communication(send confirmation details) | Format check:  Enforce the input from the end-users are valid email formats. (e.g.,[user@example.com](mailto:user@example.com)). Uniqueness check: Ensure that only one unique email address exists in the table, preventing multiple users registering with the same email. |
| phone\_num | VARCHAR | 50 |  | contact number of users | Format check:  Enforce the input from the end-users are valid phone number formats  (e.g., 018-888-6666).  |
| password | VARCHAR | 20 |  | password for account authentication | Null value check:  This field cannot be empty and must have value. Size check:  The password must be at least 12 characters. Format check: The password must contain at least one uppercase, lowercase, special character and digit.  |
| status | BOOLEAN | \- |  | Status represent whether the account is active (true) or deactivated (false) | Null value check: This field should not be empty as it determines the status of an account before continuing authorization resources to end-users.  |

**CUSTOMER**

This table is responsible for storing additional specific customer information and details associated with each user through the **user\_id** foreign key.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| cust\_id | VARCHAR | 4 | PK | cust\_id is a unique string identifier. that can identify each customer For example,“C001”. | Null value check:  This field cannot be blank as it helps identify records uniquely. |
| user\_id | VARCHAR | 4 | FK | It connects customer details in the USER table such as email, phone number. | Existence check: This field must match with a valid record that exists in the USER table. |
| address | VARCHAR | 100 |  | Address is an attribute that represents the location the customer lives in. | N/A |

**ADMIN**

This table is responsible for storing admin information and details associated with each user through the **user\_id** foreign key.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| admin\_id | VARCHAR | 4 | PK | It is a unique representation of admin using string | Null value check: This field cannot be blank as it helps identify records uniquely. |
| user\_id | VARCHAR | 4 | FK | It connects admin details in the USER table such as email, phone number. | Existence check: This field must match with a valid record that exists in the USER table. |

**STAFF**

This table is responsible for storing staff information and details associated with each user through the **user\_id** foreign key. 

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| staff\_id | VARCHAR | 4 | PK | It is a unique identifier that can identify each staff member.For example,’S001’ | Null value check: This field cannot be blank as it helps identify records uniquely. |
| user\_id | VARCHAR | 4 | FK | It connects staff details with the USER table | Existence check: This field must match with a valid record that exists in the USER table. |
| salary | DECIMAL | (10, 2\)10 significant figure & 2 decimal point |  | Staff’s monthly base salary | Limit check: This field must not be a negative number. Data Type Check This field must be numerical value only. |
| position | VARCHAR | 20 |  | Job title or administrative position | N/A |

**RESERVATION**

This table is responsible for storing basic reservation information, allowing the system to identify which customer made reservations and the date in which the reservation was created, it can help uniquely identify each reservation made by the customer.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| reservation\_id | VARCHAR | 5 | PK | Unique representation of each reservation record. For example:RE001 | Null value check: This field cannot be blank as it helps identify records uniquely |
| cust\_id | VARCHAR | 4 | FK | Identifies the customer who made the reservation. | Existence check: This field must match with a valid record that exists in the USER table |
| reserve\_date | DATE | \- |  | Records the date when the customer made the reservation. | Limit Check:  Cannot be a date in the past.  |

**ROOM\_RESERVATION**

This table is an associative table between the **RESERVATION** and **ROOM** table. It stores additional booking information such as **check\_in\_date**, **check\_out\_date** and reservation **duration**, for each room associated with a reservation. 

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| room\_id | VARCHAR | 4 | PK, FK(Composite key) | Both room\_id and reservation\_id act as a composite key that uniquely identified records in the table | Null value check: This field cannot be blank as it helps identify records uniquely. |
| reservation\_id | VARCHAR | 5 |  |  |  |
| check\_in\_date | DATE | \- |  | Record the date when the customer checks in. | Limit Check:  Cannot be a date in the past. |
| check\_out\_date | DATE | \- |  | Record the date when the customer checks out. | Limit Check:  Cannot be a date in the past. |
| duration | INTEGER | 2 |  | Integer representation to show the duration the customer reserved. | Data Type Check: The field can only contain Integer data type value. Null value check:  This field cannot be empty and must have value.  |

	

**ROOM**

This table is a master table responsible for storing room information for our homestay hotel. It allows the system to manage information about the room and identify which room is available for reservation.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| room\_id | VARCHAR | 4 | PK | Unique attributes that represent each room in the Golden homestay. | Null value check: This field cannot be blank as it helps identify records uniquely. |
| room\_name | VARCHAR | 255 |  | Attribute that store the name of the room | Null Value Check:  This field cannot be blank as every room must have a name for identification purposes. |
| price\_per\_night | DECIMAL | (10,2) 10 significant figure & 2 decimal point |  | Stores the nightly room rate, including two decimal places. | Data type check: This field must only contain numerical values. Limit check: This field must not be a negative number. |
| room\_type | VARCHAR | 25 |  | Store the room type. | Null value check:The field cannot be empty as it shows the room information to the customer. |
| capacity | INTEGER | 2 |  | Stores the maximum number of guests that the room can accommodate. | Limit check: The field should be a positive integer. |
| description | TEXT | \- |  | Stores additional room details. | N/A |
| status | VARCHAR | 11 |  | Current status of  payment includes “MAINTENANCE”, “AVAILABLE”, “RESERVED” | Range check: This field should only contain data such as “MAINTENANCE”, “AVAILABLE”, “RESERVED” |
| picture\_support | VARCHAR | 255 |  | It stores the image url as the supporting information for the room. | N/A |

**ROOM\_FACILITIES**

This table is a junction table establishing relationships between **ROOM** and **FACILITIES** through **room\_id** and **facility\_id.** It also stores additional information, such as the quantity of each facility available in a particular room.

| Field Name | Data Types | Length | Constraint | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| room\_id | VARCHAR | 4 | PK, FK(Composite key) | Both room\_id and facility\_id act as a composite key that uniquely identified records in the table | Null value check: This field cannot be blank as it helps identify records uniquely. |
| facility\_id | VARCHAR | 4 |  |  |  |
| quantity | INTEGER | 2 |  | Number of units of the facility available in a room, if applicable.  | Limit check: This field must be at least more than 0\. |

**FACILITIES**

This table is a master table that stores the information about the different facilities offered by our homestay. It allows the system to identify and manage our facilities information. 

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| facility\_id | VARCHAR | 4 | PK | Unique attribute that can identify each facilities record in FACILITIES table. | Null value check: This field cannot be blank as it helps identify records uniquely. |
| facility\_name | VARCHAR | 30 |  | Store the name for the facilities. | Null Value Check:  This field cannot be blank as every facility must have a name for identification purposes. |
| category | VARCHAR | 30 |  | Store the category/type for each facility. | Null value check: This field cannot be left blank as it is required to classify the type of facility.   |
| description | TEXT | \- |  | Stores additional facilities details. | N/A |

	

	

**PAYMENTS**

This table is responsible for storing payment transaction information associated with each reservation. It allows the system to track payment records, monitor transaction statuses, generate sales reports and manage refunds when applicable.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| payment\_id | VARCHAR | 4 | PK | It is a unique string identifier that identifies each customer payment details. For example,’P001’ | Null value check: This field cannot be blank as it helps identify records uniquely. |
| reservation\_id | VARCHAR | 4 | FK | It connect payment details with RESERVATION table | Existence check: This field must match with a valid record that exists in the RESERVATION table. |
| subtotal | DECIMAL | (10,2) |  | Base reservation cost before taxes, discount and extra charge | Limit check: This field must be at least more than 0\. |
| taxes | DECIMAL | (10,2) |  | Tax amount applied to the booking | Limit check: This field must be at least more than 0\. |
| grand\_total | DECIMAL | (10,2) |  | Final total payable amount | Limit check: This field must be at least more than 0\. |
| payment\_method | VARCHAR | 10 |  | Payment method of customer (“Card”, “DuitNow QR” | Range check: This field should only contain data such as “Card” and “DuitNow QR". |
| payment\_datetime | TIMESTAMP | \- |  | Date and time when the transaction was completed | Date Validation: Ensures dates are valid and follow specified conditions. |
| status | VARCHAR | 12 |  | Current status of  payment includes “VOID”, “PAID”, “IN PROGRESS” | Range check: This field should only contain data such as “VOID”, "PAID" and “IN PROGRESS". |

**MAINTENANCE**

This table is responsible for storing maintenance information and is associated with the ROOM table to identify which room requires maintenance.. It allows the system to track maintenance requests,  monitor maintenance requests and manage their status to ensure that the reported issues are resolved.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| maintenance\_id | VARCHAR | 4 | PK | Unique id identifies each maintenance record. For example, “M001” | Null value check: This field cannot be blank as it helps identify records uniquely. |
| cust\_id | VARCHAR | 4 | FK | It connect maintenance details with CUSTOMER table | Existence check: This field must match with a valid record that exists in the CUSTOMER table. |
| room\_id | VARCHAR | 4 | FK | It connect maintenance details with ROOM table  | Existence check: This field must match with a valid record that exists in the ROOM table. |
| reported\_date | TIMESTAMP | \- |  | Time when customer submit a maintenance request | Date Validation: Ensures dates are valid and follow specified conditions. |
| completed\_date | TIMESTAMP | \- |  | Time when completed the maintenance request | Date Validation: Ensures dates are valid and follow specified conditions. |
| title | VARCHAR | 100 |  | Title of the maintenance request | Null value check: This field cannot be blank as it helps identify records uniquely. |
| description | TEXT | \- |  | Description of the maintenance request | N/A |
| type | VARCHAR | 6 |  | Severity of the maintenance request includes, "URGENT", “LOW”, "MEDIUM", “HIGH” | Range check: This field should only contain data such as “URGENT”, “LOW”, “MEDIUM”, “HIGH”  |
| status | VARCHAR | 12 |  | Current status of  maintenance requests which include “COMPLETED”, “IN PROGRESS”, “PENDING”. | Range check: This field should only contain data such as “COMPLETED”, “IN PROGRESS”, “PENDING”,  |

**SCHEDULES**

This table is responsible for storing staff scheduling information, including their assigned working dates, starting times and ending times. It allows the system to manage staff work schedules, monitor working hours and coordinate staff availability to ensure sufficient staffing for daily operations.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| schedule\_id | VARCHAR | 5 | PK | Unique attribute that can identify each schedule in the table For example: SE001 | Null value check: This field cannot be blank as it helps identify records uniquely. |
| date | DATE | \- |  | Represents the date on which the staff member is scheduled to work.  | Date Validation: Ensures dates are valid and follow specified conditions. |
| start\_time | TIME | \- |  | Represents the scheduled starting time of the staff member's working shift.  | Range Check:  The starting time must fall within a valid time range (e.g., 00:00–23:59). |
| end\_time | TIME | \- |  | Represents the scheduled ending time of the staff member's working shift.  | Logic Check:  The ending time must be later than the starting time to ensure the staff member's shift duration is valid. |

**STAFF\_SCHEDULING**

This table is a junction table between **SCHEDULES** and **STAFF** table. It helps establish a many to many relationship and allows the system to associate staff members with their assigned shift.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| staff\_id | VARCHAR | 4 | PK, FK (Composite key) | Both staff\_id and schedule\_id act as a composite key that uniquely identified records in the table | Null value check: This field cannot be blank as it helps identify records uniquely. |
| schedule\_id | VARCHAR | 5 |  |  |  |

**LEAVE\_REQUEST**

This table is responsible for storing leave application information submitted by staff members. It allows the system to track leave requests, monitor their approval status and manage the leave application process efficiently.

| Field Name | Data Types | Length | Key | Description | Validation Rule |
| :---- | :---- | :---- | :---- | :---- | :---- |
| leave\_id | VARCHAR | 4 | PK | Unique string to represent each leave request's records | Null value check: This field cannot be blank as it helps identify records uniquely. |
| staff\_id | VARCHAR | 4 | FK | Link relation to represent staff who apply for leave. | Existence check: This field must match with a valid record that exists in the STAFF table. |
| admin\_id | VARCHAR | 4 | FK | Link relation to admin who approve or reject. | Existence check: This field must match with a valid record that exists in the ADMIN table. |
| file\_support | VARCHAR | 255 |  | String url to store the evidence information to apply for leave such as image and pdf. | N/A |
| submitted\_date | DATE | \- |  | Represent the date when the staff submit the leave request. | Date Validation: Ensures dates are valid and follow specified conditions. |
| start\_date | DATE | \- |  | Represents the starting date on which the staff member who applied leaves.  | Date Validation: Ensures dates are valid and follow specified conditions.  |
| end\_date | DATE | \- |  | Represents the scheduled ending time of the staff member who applied leaves.  | Date Validation: Ensures dates are valid and follow specified conditions. |
| reason | TEXT | \- |  | Store the reason for leave in text | N/A |
| status | BOOLEAN | \- |  | Status represents whether a leave application is “Approved”, “Rejected”. | Null value check: This field cannot be blank as it helps identify records uniquely. |

## 
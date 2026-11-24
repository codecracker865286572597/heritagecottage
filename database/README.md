HERITAGE COTTAGE HOTEL — DATABASE SQL FILES

Files
-----
01_create_database.sql
    Creates the heritage_cottage database.

02_create_tables.sql
    Creates the eight application tables and a booking_overview view.

Import using phpMyAdmin
-----------------------
1. Start Apache and MySQL in XAMPP.
2. Open http://localhost/phpmyadmin
3. Select the Import tab.
4. Choose 01_create_database.sql and click Import/Go.
5. Then import 02_create_tables.sql the same way.

You can also open each file, copy its SQL, and run it from phpMyAdmin's SQL tab.

Important notes
---------------
- These files create the structure only. They do not insert invented hotel rooms,
  prices, payment numbers, bank details, or administrator accounts.
- Customers book as guests; admin_users is for hotel staff.
- PHP must hash administrator passwords with password_hash() before insertion.
- Availability checks and reservation creation must be implemented in PHP with
  database transactions/locking. The schema alone does not prevent overlapping
  bookings for the same room.
- Confirm the hotel's real room inventory, rates, payment instructions, and
  operating rules with management before production use.
- Keep database credentials and payment secrets out of source control.

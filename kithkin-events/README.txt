Kith & Kin - event registration website

Requirements: PHP 8+ with the Microsoft pdo_sqlsrv extension + ODBC Driver 17/18 for SQL Server.

Setup:
 1. In SQL Server run:  CREATE DATABASE kithkin;
 2. Run database/migrate.sql in SQL Server Management Studio.
    - On a new, empty database it creates the five tables.
    - On a database from an older version it keeps the old tables
      (renamed *_old) and copies your data into the new ones.
 3. Edit config.php (host, database, user, password) or set DB_HOST/DB_NAME/DB_USER/DB_PASS.
 4. Open the site (XAMPP: http://localhost/kithkin-events/).
    The admin account and 3 sample events are created on the first load of an empty database.

Public: /   Organizer: /admin.php (admin@example.com / admin123 - change it!)
Emails use PHP mail(); configure SMTP/sendmail on your server.

Folders: assets/ (stylesheet), database/ (SQL scripts).

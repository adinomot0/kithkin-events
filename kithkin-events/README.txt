Requirements: PHP 8+ with the Microsoft pdo_sqlsrv extension + ODBC Driver 17/18 for SQL Server.
 https://learn.microsoft.com/sql/connect/php/installation-tutorial-linux-mac  (or the Windows installer)
Setup:
 1. In SQL Server run:  CREATE DATABASE kithkin;
 2. Edit config.php (host, database, user, password) or set DB_HOST/DB_NAME/DB_USER/DB_PASS.
 3. php -S localhost:8000
Tables and 3 sample events are created on first load.
Public: /   Organizer: /admin.php (admin@example.com / admin123 - change it!)
Emails use PHP mail(); configure SMTP/sendmail on your server.

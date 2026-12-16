Event registration system (PHP + SQL Server)

Start the site:   F:\xampp\php\php.exe -S localhost:8000   (or double-click start-site.bat)
Needs:            PHP with the pdo_sqlsrv extension, and the "kithkin" SQL Server database.
Settings:         config.php (host, database, user, password)

Database scripts (run in SSMS, not in this folder): see the separate database folder.
The PHP code contains no SQL. It only calls stored procedures through data.php.

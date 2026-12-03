# RallyCourt

RallyCourt is a pickleball booking class project. A player can reserve a court or join open play. A facility manager can view reservations and publish open-play sessions. The class demo uses sample venues and shows Gio Villadarez as both the demo player and the facility manager. Players can book and join without signing in. Managers sign in with a password.

## 1. Run the local XAMPP demo

1. Extract the ZIP. Copy its inner `rallycourt` folder into `C:\xampp\htdocs`. The entry point should be `C:\xampp\htdocs\rallycourt\public\index.php`.
2. Open the XAMPP Control Panel and start **Apache**. Leave MySQL stopped for the SQLite demo.
3. Open [http://localhost/rallycourt/public/](http://localhost/rallycourt/public/). On the first visit, PHP creates and seeds `database/rallycourt.sqlite` unless you have already configured SQL Server in `app/config.local.php`.
4. Click **Admin sign in**, enter a new password of at least 10 characters, and confirm it. Setup signs you in immediately. After signing out, use username `admin` and the password you chose.

If **Database setup needed** appears in SQLite mode, open **Apache → Config → PHP (php.ini)** in XAMPP, enable `extension=pdo_sqlite` by removing the leading semicolon, and restart Apache.

### Updating an existing copy

Open the extracted `rallycourt` folder, copy its contents, and paste them into your existing `C:\xampp\htdocs\rallycourt` folder. Choose **Replace the files in the destination**. Keep your existing `database/rallycourt.sqlite`, `app/config.local.php` (if you use SQL Server), and `app/admin.local.hash` if already set. The app updates the old sample display names as soon as the updated version runs.

### Resetting a forgotten local admin password

Stop Apache, remove only `app/admin.local.hash`, and restart Apache. Open the site using localhost and set a new password from **Admin sign in**. Your booking records stay in the database.

## 2. Use SQL Server Express if required by your class

1. In SQL Server Management Studio (SSMS), connect with the same **Server name** and **Windows Authentication** you used in class.
2. In SSMS, use **File → Open → File** to open `database/setup-sqlserver.sql`. Click **Execute**. This creates the separate `RallyCourt` database with sample users, venues, courts, 540 one-hour court slots, and an open-play session. The query at the end displays the slot count. Your Windows account needs permission to create the database.
3. In PowerShell, run `& 'C:\xampp\php\php.exe' -m | Select-String '^sqlsrv$'` (adjust the installation path if needed). If it shows `sqlsrv`, move to the next step. If it shows nothing or only `pdo_sqlsrv`, install Microsoft's ODBC Driver for SQL Server and the **SQLSRV** PHP driver. Choose the SQLSRV DLL that matches your PHP version, architecture, and thread safety (`& 'C:\xampp\php\php.exe' -i | Select-String 'Architecture|Thread Safety'`). Put it in PHP's extension directory and enable it in the loaded `php.ini` using `extension=<exact DLL filename>`. Re-run the module check. See [Microsoft's PHP driver install guide](https://learn.microsoft.com/en-us/sql/connect/php/loading-the-php-sql-driver).
4. Open PowerShell in the `rallycourt` folder. Run `Copy-Item app\config.example.php app\config.local.php`. Open the new file and replace the example server name with the exact **Server name** in SSMS. Leave the database as `RallyCourt`. Use ordinary single backslashes for a named instance such as `YOUR-PC\SQLEXPRESS`. The config is ignored by Git. Use this Windows account to run PHP.
5. Restart Apache and open [http://localhost/rallycourt/public/](http://localhost/rallycourt/public/). If the page reports a database setup error, check **Apache → Logs → Error Log** in XAMPP. Verify your driver, server name, and database.

If you prefer PHP’s built-in web server, open PowerShell in the project root and run:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
```

Keep PowerShell open and visit [http://127.0.0.1:8000](http://127.0.0.1:8000).

## 3. Demo the project

1. On **Home**, click **Book a court**. Choose a date and optionally a venue, then click **Show times**. Select a time labeled **Book**. The site saves the booking and marks that slot **Booked**.
2. Select **Open play**, then **Join session**. A spot is used and your button changes to **Joined**.
3. Select **Admin sign in**. Sign in with username `admin` and your password. Find Gio Villadarez’s booking. Choose an available time, add a title and capacity, and select **Publish session**.
4. Select **Sign out**, open **Open play**, and check that the new session appears.

The sample calendar covers 60 days from the first setup, starting the following day in Manila time. Every slot is one hour. The site is a local class demo with a single admin login and a shared sample player identity. It has no payments or player registration.

## 4. Understand the code

| File | What it does |
| --- | --- |
| `public/index.php` | Renders the Home, booking, Open Play, About, and manager screens, receives form submissions, checks the session token, and redirects after changes. |
| `app/admin.php` | Creates the local password hash and manages the authenticated admin session. |
| `app/actions.php` | Checks the demo role and slot, then writes a booking, open-play session, or signup in a database transaction. |
| `app/db.php` | Connects to SQL Server or SQLite, executes parameterized queries, and seeds SQLite. |
| `public/style.css` | Styles the responsive pages. |
| `database/setup-sqlserver.sql` | Creates the SQL Server tables, indexes, and sample records in SSMS. |
| `database/schema.sql`, `database/sample-data.sql` | Shared table definitions and starter records used by SQLite. |

A booking begins as an HTML form with a slot ID. PHP checks that the role is Player and the slot is still free, then inserts that slot and the player ID into `Bookings`. The manager dashboard reads it and joins it to the court, venue, and player records to show their names.

## Photo credits

RallyCourt includes real court photographs from Wikimedia Commons. The booking venues are sample listings. See [photo credits](public/photo-credits.html) for the creators, original files, licenses, and changes.

## 5. Upload to GitHub and submit

1. Create a [new repository](https://github.com/new) named `rallycourt`. If it is private, invite your instructor as a collaborator.
2. Choose **Add file → Upload files** (or **uploading an existing file** on an empty repository). Drag in `app`, `database`, `public`, `.gitignore`, `.htaccess`, and `README.md` from a clean extraction of the original ZIP. Upload the individual folders and files so the README appears at the root. Keep your local config, admin password hash, and generated SQLite database out of a browser upload.
3. Commit the upload with a message such as `Add RallyCourt project`. Open the **Code** tab and copy the repository URL.
4. Open the editable technical documentation, fill in your course, section, and repository URL, and save as PDF. Submit the single PDF through the class dropbox. GitHub stores the PHP source. Run the project with PHP to demonstrate it.

# WearWise Setup Guide

## A. Files needed

1. Copy the `WearWise` folder into the XAMPP `htdocs` folder.
2. Make sure the `web` and `SQL` folders are included.
3. Do not rename or move the `web` folder.

## B. Software needed

1. Install XAMPP.
2. Start **Apache** in the XAMPP Control Panel.
3. Start **MySQL** in the XAMPP Control Panel.

## C. Create the database

1. Open `http://localhost/phpmyadmin`.
2. Click **Import**.
3. Select `SQL/WearWise_Table_Structure.sql`.
4. Click **Import** and wait until it finishes.
5. Import `SQL/WearWise_Data.sql`.
6. The database name should be `wearwise`.

## D. Open the customer website

1. Open a browser.
2. Go to `http://localhost/WearWise/web/index.php`.
3. Create an account or sign in.
4. If there is a database error, check that MySQL is running.

## E. Customer database settings

1. Open `web/includes/config.php`.
2. The normal XAMPP settings are:

```text
Host: 127.0.0.1
Database: wearwise
Username: root
Password: empty
Port: 3306
```

3. If the MySQL username or password is different, update the settings in this file.

## F. Connect the teammate admin website

1. Copy the admin folder into `C:\xampp\htdocs\WearWise\admin`.
2. Open `admin/config.php`.
3. Change the database host to the IPv4 address of the computer running MySQL.
4. Keep the database name as `wearwise`.
5. Enter the admin database username and password.
6. The settings should look like this:

```php
'host' => 'YOUR_COMPUTER_IP',
'name' => 'wearwise',
'user' => 'wearwise_admin',
'password' => 'YOUR_DATABASE_PASSWORD',
```

7. On the teammate computer, open `http://localhost/WearWise/admin/dashboard.php`.

## G. Find the IPv4 address

1. Press `Windows + R`.
2. Type `cmd` and press Enter.
3. Type `ipconfig`.
4. Find the active Wi-Fi or Ethernet connection.
5. Copy the number beside `IPv4 Address`, for example `192.168.100.66`.
6. Do not use the `Default Gateway` address.

## H. Test the connection

1. Connect both computers to the same Wi-Fi or local network.
2. Make sure Apache and MySQL are running on the database computer.
3. On the teammate computer, open Command Prompt.
4. Type `ping YOUR_COMPUTER_IP`.
5. If the computer responds, open the admin website.
6. If it cannot connect, check the IP address, MySQL, Windows Firewall and password.

## I. Important notes

1. The customer website uses the shared MySQL database.
2. The customer website normally uses `127.0.0.1` on the database computer.
3. The teammate admin website uses the database computer's IPv4 address.
4. Do not upload real database passwords to a public GitHub repository.
5. The optional API files are `web/api/index.php` and `web/includes/api_client.php`. They are not required for the basic local test.

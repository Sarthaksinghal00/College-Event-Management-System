# College Event Management System (EventLogix)

PHP and MySQL application for college event registration, faculty assignments, judging, results and administration.

## Setup

1. Install PHP with mysqli and MySQL.
2. Import `database/schema.sql`.
3. Set the environment variables listed in `.env.example` in your PHP server environment. The application does not automatically load .env files. Set DB_USERNAME and DB_PASSWORD for your local database.
4. Create an administrator account in the users table using a PHP password_hash-generated password and the admin role. No real accounts are included.
5. Configure optional API endpoints, email credentials and spreadsheet template paths privately. Python spreadsheet scripts require openpyxl.
6. Ensure storage directories are writable and blocked from direct web access.

## Security and limitations

This is a sanitized source snapshot, not a production-ready security release. Existing faculty password storage and email/export logic require security review. No live data or generated documents are included. Database and integration testing is required.

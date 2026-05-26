Attendee App Deployment Guide

Best host for this project: Railway (PHP + MySQL).
Vercel is not recommended for this app because it is a stateful PHP + MySQL web app.

What was prepared in this repo
- Dockerfile added for production PHP/Apache runtime.
- db.php now auto-creates required tables on first run.
- db.php now auto-creates a default admin account if missing.
- Environment variables are documented in .env.example.

Quick deploy on Railway (recommended)
1) Push this folder to GitHub.
2) Go to Railway and create a new project.
3) Add a MySQL service in the same Railway project.
4) Add a service from GitHub and select this repository.
5) Railway will detect Dockerfile and build automatically.
6) In the web service Variables tab, set these values:
   - DB_HOST = your Railway MySQL host
   - DB_USER = your Railway MySQL user
   - DB_PASS = your Railway MySQL password
   - DB_PORT = your Railway MySQL port (usually 3306)
   - DB_NAME = your Railway MySQL database name
   - DEFAULT_ADMIN_USERNAME = admin
   - DEFAULT_ADMIN_PASSWORD = choose-a-strong-password
7) Deploy/redeploy the web service.
8) Open the generated Railway domain URL.

First login
- Username: value from DEFAULT_ADMIN_USERNAME
- Password: value from DEFAULT_ADMIN_PASSWORD

Important notes
- Change DEFAULT_ADMIN_PASSWORD to a strong value before sharing the link.
- Do not commit your real .env file with production credentials.

Optional: Use setup.php
- You no longer need setup.php for first deployment because db.php initializes schema automatically.

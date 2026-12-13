# NorthWind Gym – Gym Management System

A web-based gym management system for a single gym, built with **PHP 8, MySQL/MariaDB and Bootstrap 5**.
It covers the day-to-day running of a gym: members and their memberships, trainers, class schedules and
bookings, equipment maintenance, and reports for the manager.

The system has three kinds of users:

| Role | What they do |
|---|---|
| **Member** | Registers online, books classes, requests a membership plan, manages their profile |
| **Staff** | Runs the front desk: members, plans, trainers, classes, bookings, equipment |
| **Manager** | Everything staff can do, plus managing staff accounts and viewing reports |

---

## Features

### Member side
- **Register and log in.** Members create their own account; forgot-password sends a one-time reset link by email.
- **Home page.** Shows a membership pass with days left, the next booked class with a countdown, this week's classes and a weekly attendance streak.
- **Class schedule and booking.** Members browse upcoming classes, book a spot and cancel before the class starts. Full classes can't be booked.
- **My bookings.** Lists upcoming bookings and past history (attended / no-show / cancelled).
- **Trainers.** Shows trainer profiles with their specialisation and upcoming classes.
- **Membership plans.** Members request a plan and pay at the front desk, then staff activate it.
- **Profile.** Members update their contact details, emergency contact and password.

### Staff side
- **Dashboard.** Gives a "today at the gym" view: active members, memberships expiring this week, today's classes, pending plan requests and equipment due for service. Every number links to the page where it is handled.
- **Members.** Staff search and filter members (valid membership / needs renewal / deactivated), add and edit members, and deactivate or re-activate them. Each member has a colour-coded badge: *Active*, *Expiring soon*, *Expired* or *No plan*.
- **Memberships.** Staff assign or renew plans and approve plan requests. Every sale is kept in a membership history.
- **Plans.** Staff create and edit membership plans with a price and duration.
- **Trainers.** Staff manage trainer profiles with photos. A trainer can't be deactivated while they still have upcoming classes.
- **Classes and schedule.** Staff create class types and schedule sessions with a trainer, room and capacity. A trainer can't be double-booked at overlapping times.
- **Bookings and attendance.** Staff see who is booked into each class, book members in, and mark attendance or no-shows.
- **Equipment.** Staff track equipment status (*Operational / Under Maintenance / Out of Order / Retired*), log maintenance with cost, and filter by service alert (*Overdue / Due soon / OK*).

### Manager only
- **Staff accounts.** The manager adds staff with a temporary password and can deactivate or re-activate them.
- **Reports.** Covers the most popular plans and sales, returning members, the most booked trainers, the equipment that needs the most maintenance, and maintenance cost by category.
- **Monthly / yearly summary.** Compares a month or year with the previous one, and can be printed or saved as a PDF.

---

## Security

- Passwords are stored as **bcrypt hashes** (`password_hash`), never as plain text.
- All database queries use **PDO prepared statements**, which prevents SQL injection.
- All output is escaped, which prevents XSS.
- Every form is protected with a **CSRF token**, including logout.
- An account **locks for 15 minutes after 5 wrong passwords**.
- Users are **logged out automatically after 30 minutes** of inactivity.
- The session ID is regenerated on login.
- Password reset links are **single-use and expire after 30 minutes**. Only a hash of the link is stored. The forgot-password page never reveals whether a username or email exists.
- Bookings are checked inside a database transaction with a row lock, so **two people can't take the last spot**.
- Pages send `Cache-Control: no-store`, so private pages aren't shown again after logout.
- `.htaccess` blocks direct browser access to `config/`, `includes/` and `database.sql`. Uploaded photos can never run as code.
- Records with history (members, trainers, plans, equipment, staff) are **deactivated instead of deleted**.

---

## Tech stack

| Part | Technology |
|---|---|
| Backend | PHP 8 (no framework) with PDO |
| Database | MySQL 8 / MariaDB 10.4+ |
| Frontend | HTML, CSS, Bootstrap 5.3, Bootstrap Icons, vanilla JavaScript |
| Server | Apache (XAMPP) |
| Email | Built-in SMTP sender (e.g. Gmail with an app password) |

---

## Project structure

```
gym_system/
├── config/
│   ├── config.php        # app, database, email and security settings
│   └── database.php      # PDO connection: db()
├── includes/             # shared code (auth, helpers, header/footer, per-module helpers)
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── uploads/trainers/     # trainer photos (random file names)
├── database.sql          # full database schema and the starting manager account
├── *.php                 # one file per page, e.g. members.php, schedule.php, reports.php
└── README.md
```

---

## Getting started (XAMPP)

1. **Install [XAMPP](https://www.apachefriends.org/)** and start **Apache** and **MySQL**.
2. **Download this repository** (**Code → Download ZIP**) and copy the `gym_system` folder into `C:\xampp\htdocs\`,
   so you have `C:\xampp\htdocs\gym_system`.
3. **Create the database:**
   - open `http://localhost/phpmyadmin`;
   - go to **Import**, choose `database.sql`, and click **Import**.

   This creates the `gym_db` database with all tables.
4. **Check the settings** in `config/config.php`:
   - `BASE_URL`: the folder name, `/gym_system` by default;
   - `DB_*`: the database login (XAMPP default: user `root`, no password).
5. **Open** `http://localhost/gym_system/`.

### Default login

| Role | Username | Password |
|---|---|---|
| Manager | `Asuka` | `1234` |

Change this password after your first login (**Staff → Change my password**). Members can sign up from the
**Register** page, and the manager can add staff from the **Staff** page.

### Email (optional)

Forgot-password emails need an SMTP account. With Gmail:
1. Turn on 2-step verification.
2. Create an **App Password**.
3. Put the address and the app password in `SMTP_USER` / `SMTP_PASS` in `config/config.php`.

If email isn't set up and you are on `localhost`, the reset link is shown on screen instead (debug mode).

> **Never commit real credentials.** Leave `SMTP_USER` and `SMTP_PASS` empty in the version you upload.

---

## Business rules (examples)

- **Membership dates:** a 30-day plan bought on 1 March is valid until 30 March. Renewing early adds days to the current end date, so no days are lost. Renewing after expiry starts a new period today.
- **Membership badges:** *Expiring soon* means the membership ends within 7 days.
- **Booking:** a class can be booked only if:
  - the member's membership is valid on the class date;
  - there is a free spot;
  - the class hasn't started;
  - the member has no other class at the same time.
- **Cancelling classes:** cancelling a session also cancels its bookings. Deactivating a member frees their upcoming class spots.
- **Plan requests:** a member can have only one pending plan request at a time. The database enforces this.
- **Equipment status:** equipment status changes only through a maintenance entry or Retire, so the history always explains the current status.

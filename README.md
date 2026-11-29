<div align="center">

<img src="assets/icons/favicon-512.png" alt="CampusCare logo" width="110" height="110" />

# 🏫 CampusCare
### Campus Complaint Portal

**Report issues. Track progress. Build a better campus.**

A modern, responsive campus complaint management system built with **plain PHP (PDO), MySQL, HTML, CSS, and JavaScript** for XAMPP.

<p>
  <img src="https://img.shields.io/badge/PHP-8%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP" />
  <img src="https://img.shields.io/badge/MySQL-Database-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL" />
  <img src="https://img.shields.io/badge/HTML5-Markup-E34F26?style=for-the-badge&logo=html5&logoColor=white" alt="HTML5" />
  <img src="https://img.shields.io/badge/CSS3-Styling-1572B6?style=for-the-badge&logo=css3&logoColor=white" alt="CSS3" />
  <img src="https://img.shields.io/badge/JavaScript-Interactions-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black" alt="JavaScript" />
</p>

<a href="#-features">Features</a> ·
<a href="#-getting-started">Getting Started</a> ·
<a href="#-demo-credentials">Demo Credentials</a> ·
<a href="#-configuration">Configuration</a> ·
<a href="#-project-structure">Structure</a>

</div>

---

## ✨ About the Project

CampusCare makes it easier for students to report campus problems, link issues to campus assets, and follow resolution from submission through verification. Staff members manage their assigned repair queue, and administrators triage priorities, assign staff, monitor SLA overdue alerts, and track asset health.

## 🚀 Features

### 🎓 Student Experience
- 🔐 Self-registration restricted to the configured college email domain (`register.php`) and dedicated student sign-in (`login.php`)
- 🏛️ Browse campus facilities (`facilities.php`) with search, type filter, and "Available only" filter
- 📝 Submit campus complaints with category, optional campus facility (auto-fills location), optional linked campus asset, and image upload
- 🧭 5-stage progress tracking (`Pending → Assigned → In Progress → Resolved → Verified`) with activity timeline and mini-stepper
- ⭐ Verify resolved complaints with a 1–5 star rating and feedback, or reopen with a reason if not fixed
- 🔒 Anonymous reporting: only the student who filed a complaint sees their own name/email; admin, staff, and other students see `Anonymous #XXXX`
- 🔔 In-app notification bell and full notification history

### 🧰 Staff Portal
- 🔐 Dedicated staff sign-in (`staff_login.php`)
- ⚒️ Assigned work queue (`staff.php`) showing priority, linked facility/asset details, and status controls (`In Progress` / `Resolved`) with work notes
- 🔒 Resolved complaints are locked from staff/admin edits; only the reporting student can reopen them
- 🛠️ Option to auto-log an asset maintenance record when resolving a linked complaint

### 🛡️ Admin Operations
- 🔐 Dedicated admin sign-in (`admin_login.php`)
- 📊 Admin dashboard (`admin.php`) with resolution metrics, student feedback average rating, and **Assets needing replacement** alerts
- 📋 Complaint management (`manage_complaints.php`) with search, priority/status/category filters, Critical-first sorting, staff assignment dropdown, priority setting, and resolved-lock enforcement
- 🏛️ Campus facilities management (`manage_facilities.php`) to add, edit, delete, and change facility status (`Available`, `Under Maintenance`, `Closed`)
- 👥 Staff account management (`manage_staff.php`) to create and activate/deactivate staff accounts
- ▣ Campus asset management (`assets.php`, `asset.php`) with maintenance logs and automatic replacement flagging
- ⏰ Automatic SLA overdue notifications checked on admin page loads (`notifications.php`)

## 🏁 Getting Started

### Prerequisites
- [XAMPP](https://www.apachefriends.org/) with Apache and MySQL (PHP 8+ recommended)
- A modern web browser

### Fresh Installation
1. Place the project folder inside XAMPP's `htdocs` directory:
   ```text
   C:\xampp\htdocs\campus-complaint-portal\
   ```
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin` and import **`database.sql`**. This creates the `campus_complaint_portal` database, all tables, and the demo accounts.
4. Check `config.php` and verify the database credentials (`$host`, `$db`, `$user`, `$pass`) match your XAMPP MySQL setup.
5. Open `http://localhost/campus-complaint-portal/` in your browser.

### Upgrading an Existing Database
- **From v1**: Import **`migration_v2.sql`** and then **`migration_v3.sql`** in `http://localhost/phpmyadmin` against `campus_complaint_portal`.
- **From v2**: Import **`migration_v3.sql`** in `http://localhost/phpmyadmin` against `campus_complaint_portal` to add the `facilities` table, seed sample facilities, and add `complaints.facility_id`.

## 🔑 Demo Credentials

| Role | Login Page | Email | Password |
|---|---|---|---|
| **Student** | `login.php` | `student@campus.local` | `password123` |
| **Staff** | `staff_login.php` | `staff@campus.edu` | `staff123` |
| **Admin** | `admin_login.php` | `admin@campus.local` | `admin123` |

> Students registering via `register.php` must use an email ending with `COLLEGE_EMAIL_DOMAIN` (default `@campus.edu`).

## ⚙️ Configuration

All configurable application constants live in **`config.php`**:

| Constant | Default | Purpose |
|---|---|---|
| `COLLEGE_EMAIL_DOMAIN` | `'@campus.edu'` | Required email domain suffix for student registration |
| `SLA_HOURS` | `['Critical' => 24, 'High' => 48, 'Medium' => 96, 'Low' => 168]` | Hours before an unresolved complaint triggers an overdue admin notification |
| `ASSET_REPLACEMENT_COMPLAINT_THRESHOLD` | `3` | Number of complaints within the window that flags an asset for replacement |
| `ASSET_REPLACEMENT_DAYS` | `90` | Rolling day window used to count recurring asset complaints |
| `ANONYMOUS_REPORTER_SALT` | `'campuscare_anon_v3_9f4a2c7e'` | Salt used by `reporter_label()` for stable pseudonymous `Anonymous #XXXX` IDs |

## 🗂️ Project Structure

```text
campus-complaint-portal/
├── assets/
│   ├── css/style.css           # Light/dark theme styles and responsive layout
│   ├── js/app.js               # Theme toggle, toasts, character counter, file picker
│   └── icons/                  # Favicons and app icons
├── includes/
│   ├── auth.php                # Session, role guards, badges, redirects
│   ├── notifications.php       # Notification helper and SLA overdue checker
│   ├── assets.php              # Asset stats and replacement evaluation helpers
│   ├── header.php              # Topbar, notification bell, role-aware sidebar
│   └── footer.php              # Shared closing layout and toast container
├── uploads/                    # Uploaded complaint images
├── index.php                   # Role-based entry redirect
├── login.php                   # Student sign-in
├── register.php                # Student registration (college email domain check)
├── staff_login.php             # Staff sign-in
├── admin_login.php             # Admin sign-in
├── logout.php                  # Role-aware logout
├── dashboard.php               # Student dashboard
├── facilities.php              # Campus facilities directory & availability filters
├── submit_complaint.php        # Submit complaint (+ optional facility & asset)
├── my_complaints.php           # Student complaint list with 5-step indicator
├── complaint.php               # Complaint details, timeline, verification, reopen, updates
├── staff.php                   # Staff assigned work queue & progress updates
├── admin.php                   # Admin dashboard, feedback summary, replacement alerts
├── manage_complaints.php       # Admin complaint operations & priority sorting
├── update_status.php           # Admin complaint status, priority & assignment handler
├── manage_facilities.php       # Admin campus facilities CRUD & status management
├── manage_staff.php            # Admin staff account creation & activation toggle
├── assets.php                  # Admin asset list, search/filter & add/edit
├── asset.php                   # Admin asset details, maintenance logs & linked complaints
├── notifications.php           # Notification centre & history with pagination
├── config.php                  # PDO connection, constants & CSRF helpers
├── database.sql                # Full fresh-install schema + seed accounts & facilities
├── migration_v2.sql            # Upgrade script for v1 -> v2
├── migration_v3.sql            # Upgrade script for v2 -> v3 (facilities)
└── README.md
```

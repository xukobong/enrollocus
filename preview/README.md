# Enrollocus — Local Preview

Spin up a full Moodle with the plugin installed, demo data seeded, and the
dashboard working — one command.

## Choose your path

| Path | When to use | Prerequisites |
|---|---|---|
| **Docker** (recommended) | You have Docker Desktop + WSL2 working | Docker Desktop with WSL2 enabled |
| **XAMPP** (walkaround) | Docker fails with "virtualization not detected" | XAMPP + Node.js |

## Path A: Docker Desktop

### Prerequisites (one-time)

1. Install **Docker Desktop** for Windows (enable WSL2 during install).
2. Start Docker Desktop and wait until the whale icon shows it's running.
3. Make sure the drive containing your projects (usually `C:`) is shared —
   Docker Desktop shares `C:` by default.

No PHP, MySQL or Node needed on your machine — everything runs in containers.

### Run

```powershell
cd c:\Users\saviour.ukobong\Downloads\personal_projects\lms-specialist\preview
.\setup.ps1
```

First run (10–20 min depending on connection): downloads Moodle 4.5 LTS
(~200 MB zip), pulls the MariaDB/PHP/node images (~1 GB), installs Moodle,
installs the plugin, seeds demo data, precomputes stats, and builds the AMD JS.

## Path B: XAMPP (no virtualization needed)

If Docker fails with "virtualization support not detected", use XAMPP instead.
It runs Moodle natively on Windows — no virtualization required.

### Prerequisites (one-time)

1. **XAMPP** with PHP 8.2+ and MariaDB:
   - Download from https://www.apachefriends.org/download.html
   - Install to `C:\xampp` (default)
   - During install, ensure **PHP** and **MariaDB** are checked
2. **Node.js** (for the one-time JS build):
   - Download from https://nodejs.org
   - Install with default options

### Run

```powershell
cd c:\Users\saviour.ukobong\Downloads\personal_projects\lms-specialist\preview
.\setup-xampp.ps1
```

The script:
- Starts Apache + MariaDB if not running
- Downloads Moodle 4.5 LTS (~200 MB)
- Creates the database
- Installs Moodle core
- Copies the plugin and runs the upgrade
- Seeds demo data
- Builds the AMD JS (if Node.js is installed)

First run takes 5–15 min depending on connection.

When it finishes, your browser opens:

| What | Docker URL | XAMPP URL |
|---|---|---|
| Moodle login | http://localhost:8000 | http://localhost/moodle |
| Site-wide dashboard | http://localhost:8000/local/enrollocus/dashboard.php | http://localhost/moodle/local/enrollocus/dashboard.php |
| Course dashboard | http://localhost:8000/local/enrollocus/dashboard.php?courseid=2 | http://localhost/moodle/local/enrollocus/dashboard.php?courseid=2 |
| Demo students | `demostudent1` … `demostudent5` / `Demo1234!` | `demostudent1` … `demostudent5` / `Demo1234!` |

**Login:** `admin` / `Admin123!`

## What you get

- **Demo Course 1** with completion tracking enabled, 3 modules, 5 students:
  students 1–3 completed everything, student 4 is at 33%, student 5 hasn't
  started.
- **At-risk flags**: student 5 (no activity at all) and student 4 (inactive
  20 days, incomplete) get the red row highlight.
- **Live polling**: leave the dashboard open, enrol a new user or complete an
  activity in another tab, and watch the cards/tables refresh within the poll
  interval (30s default).

## Everyday commands

### Docker

Run from the `preview` folder:

```powershell
docker compose start                # start everything after a reboot
docker compose stop                 # stop everything
docker compose exec -T -u www-data web php admin/cli/cron.php   # refresh stats now
docker compose run --rm node        # rebuild JS after editing amd/src/*.js
docker compose down -v              # full teardown (containers + data)
```

### XAMPP

Run from the `preview` folder:

```powershell
.\setup-xampp.ps1                   # re-run to re-copy plugin + upgrade
C:\xampp\php\php.exe C:\xampp\htdocs\moodle\admin\cli\cron.php   # refresh stats
cd C:\xampp\htdocs\moodle && npm ci && npx grunt amd              # rebuild JS
```

Or use the XAMPP Control Panel (`C:\xampp\xampp-control.exe`) to start/stop Apache + MariaDB.

## Rebuilding after code changes

1. Edit plugin files in `...\lms-specialist\` (workspace).
2. Re-run the setup script — it re-copies the plugin, runs the upgrade and
   rebuilds JS automatically. (Or copy only what changed and re-run grunt.)

## Layout

### Docker

```
moodle-preview/          <- sibling of lms-specialist (created by setup.ps1)
└── moodle/              <- Moodle 4.5 source (bind-mounted into the web + node containers)
    └── local/enrollocus/  <- a copy of THIS plugin (kept in sync by setup.ps1)
```

The Moodle source lives outside this workspace on purpose — it would drown the
plugin repo. If your IDE flags undefined Moodle functions in `seed.php`, add
`moodle-preview\moodle` as a workspace folder so the index can resolve them.

### XAMPP

```
C:\xampp\
├── htdocs\moodle\       <- Moodle 4.5 source
│   └── local\enrollocus\  <- a copy of THIS plugin (kept in sync by setup-xampp.ps1)
├── moodledata\          <- Moodle data directory
└── php\, mysql\, apache\  <- PHP, MariaDB, Apache
```

## Troubleshooting

### Docker

- **"Docker is not available"** — Docker Desktop isn't running; start it, wait
  for the whale icon, re-run.
- **"Virtualization support not detected"** — BIOS/UEFI virtualization is disabled.
  Reboot → enter BIOS (F2/Del/F10) → enable "Intel VT-x" or "AMD-V" → save & reboot.
  If you can't access BIOS (corporate machine), use the XAMPP path instead.
- **Port 8000 busy** — change `8000:80` to `8080:80` in `docker-compose.yml`
  and update `$CFG->wwwroot` in the generated `config.php` (in
  `moodle-preview\moodle\config.php`).
- **Cron staleness** — containers don't run cron; numbers refresh when you run
  the cron command above (or wait — the dashboard still polls, it just shows
  the same precomputed numbers).
- **grunt fails after a Moodle upgrade** — delete the `nodemodules` volume:
  `docker compose down -v` then re-run setup.

### XAMPP

- **"XAMPP not found at C:\xampp"** — install XAMPP from https://www.apachefriends.org/download.html
  or adjust `$XAMPPDir` in `setup-xampp.ps1` if you installed elsewhere.
- **Apache/MariaDB won't start** — another app is using port 80 or 3306 (Skype, IIS, etc.).
  Stop the conflicting app, or change ports in XAMPP config (`C:\xampp\apache\conf\httpd.conf`,
  `C:\xampp\mysql\bin\my.ini`).
- **"Node.js not found"** — install Node.js from https://nodejs.org, then re-run the script.
  Without Node, the AMD JS won't build and the dashboard tables won't populate (but
  the summary cards will still work).
- **Port 80 busy** — change Apache's port in `C:\xampp\apache\conf\httpd.conf` (search for `Listen 80`),
  then update `$CFG->wwwroot` in `C:\xampp\htdocs\moodle\config.php`.
- **Permission errors** — run the script as Administrator, or ensure your user has write access to `C:\xampp`.
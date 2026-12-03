# NaijaVote — Election Results Explorer & Analytics

**Tagline:** *Explore Results. Understand Elections.*

NaijaVote is a production-quality PHP 8.5+ and MySQL (PDO) web application built for the **Bincom Dev Center PHP/MySQL Technical Assessment**. It connects directly to the historical `bincomphptest` database without modifying or replacing the original assessment tables, and runs out of the box on Windows XAMPP and standard cPanel PHP hosting with zero build tools or frameworks.

---

## Features

1. **Analytics Dashboard (`index.php` / `pages/dashboard.php`)**
   - Live SQL aggregate KPIs: states, LGAs, wards, polling units (located vs. coordinate-only stubs), announced polling-unit result records, total recorded votes (`88,805`), and registered parties (`9`).
   - Chart.js visualizations for party performance and LGA totals aggregated from `announced_pu_results`.
   - Ranked party overview, active LGA breakdown, and latest polling units list.
2. **Polling-Unit Results Explorer (`pages/polling-results.php`)** — *Assessment Requirement 1*
   - Dynamic cascading AJAX dropdowns: **State &rarr; LGA &rarr; Ward &rarr; Polling Unit** (no page reload).
   - Direct unique-ID lookup (`?pu_uniqueid=...` or quick-jump form).
   - Clean party score table, vote share percentages, Chart.js horizontal bar chart, anomaly notices (e.g., multi-batch entries for PU `#10`, cross-LGA ward reference for PU `#16`), and collapsible raw submission log.
3. **LGA Summed Results (`pages/lga-results.php`)** — *Assessment Requirement 2*
   - Dynamically calculates total votes per party across all polling units belonging to a selected LGA strictly from `announced_pu_results` joined to `polling_unit` (never reading from `announced_lga_results`).
   - Displays associated PUs, reporting PUs, result rows included, ranked party totals table, bar chart, doughnut vote-share chart, and contributing polling-unit drill-down table.
4. **Polling-Unit Registration (`pages/add-polling-unit.php` & `actions/save-polling-unit.php`)** — *Assessment Requirement 3*
   - Cascading **State &rarr; LGA &rarr; Ward** selector and full polling-unit metadata form.
   - Dynamically renders vote inputs for every registered party in `party`, accepting `0` votes and never omitting any party.
   - Executes inside an atomic **PDO database transaction** (`polling_unit` insert &rarr; `PDO::lastInsertId()` &rarr; `announced_pu_results` inserts for all parties) with full rollback on error.
   - Protected with CSRF tokens, strict server-side validation, and single-use submission nonces to prevent duplicate submissions.
5. **Polling Units Directory (`pages/polling-units.php`)**
   - Search by polling-unit name, PU code, or unique ID; filter by state, LGA, and result coverage; server-side SQL pagination.
6. **Reports & Database Diagnostics (`pages/reports.php` & `database/diagnostics.php`)**
   - Print-ready layouts (`@media print`) for polling-unit reports, LGA totals reports, and live database quality audits.
   - Sanitized CSV exports protected against spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`).

---

## Technology Stack

- **Backend:** PHP 8.5+, PDO (`PDO::ATTR_EMULATE_PREPARES => false`)
- **Database:** MySQL / MariaDB (`bincomphptest`)
- **Frontend:** HTML5, CSS3, Vanilla JavaScript (`fetch` API), Bootstrap 5.3 (CDN), Bootstrap Icons (CDN), Chart.js 4 (CDN)
- **Server Compatibility:** Apache (XAMPP on Windows 11 / standard cPanel Linux hosting) — no Node.js, npm, Composer, Laravel, Docker, or build step required.

---

## Project Structure

```text
naijavote/
├── index.php                     # Front controller & allowlisted page router
├── .htaccess                     # Directory listing disabled, blocks .sql/.md/.env/dotfiles
├── .gitignore                    # Excludes config/local.php, .env, *.sql, logs
├── README.md
│
├── config/
│   ├── .htaccess                 # Denies direct HTTP access
│   ├── app.php                   # App metadata, dynamic base URL, party mapping registry
│   ├── database.php              # PDO connection factory (env / local.php / XAMPP defaults)
│   └── local.example.php         # Template for production/cPanel credentials
│
├── includes/
│   ├── .htaccess                 # Denies direct HTTP access
│   ├── bootstrap.php             # Unified request bootstrap & HTTP security headers
│   ├── csrf.php                  # Secure session config, CSRF, single-use submission tokens, flash
│   ├── functions.php             # Output escaping, validation, CSV sanitizer, SQL queries
│   ├── header.php                # Shared document head, topbar, theme switcher
│   ├── sidebar.php               # Desktop sidebar & mobile offcanvas drawer
│   └── footer.php                # Shared footer, JS runtime config, CDN scripts
│
├── pages/
│   ├── dashboard.php             # Live overview dashboard & charts
│   ├── polling-units.php         # Searchable, paginated polling-unit directory
│   ├── polling-results.php       # Requirement 1: Cascading PU results explorer
│   ├── lga-results.php           # Requirement 2: Summed LGA results from PU records
│   ├── add-polling-unit.php      # Requirement 3: Transactional PU + all-party registration
│   ├── reports.php               # Print reports, CSV export, live diagnostics tab
│   └── not-found.php             # 404 page
│
├── actions/
│   └── save-polling-unit.php     # POST handler with CSRF, validation & PDO transaction
│
├── api/
│   ├── get-states.php            # JSON: all states with LGA counts
│   ├── get-lgas.php              # JSON: LGAs for a state with PU counts
│   ├── get-wards.php             # JSON: wards for an LGA (keyed by ward.uniqueid)
│   ├── get-polling-units.php     # JSON: polling units for LGA / ward
│   ├── get-polling-results.php   # JSON: PU details, party scores, raw submission audit
│   └── get-lga-results.php       # JSON: LGA totals aggregated from announced_pu_results
│
├── assets/
│   ├── css/style.css             # GovTech light-first design system, dark mode & print CSS
│   ├── js/app.js                 # Fetch wrapper, HTML escaping, URL helpers, theme toggle
│   ├── js/charts.js              # Theme-aware Chart.js bar & doughnut builders
│   ├── js/polling-units.js       # Reusable State -> LGA -> Ward -> PU cascade controller
│   └── images/naijavote-mark.svg # Application icon
│
└── database/
    ├── .htaccess                 # Denies direct HTTP access
    ├── README.md                 # Complete schema & historical anomaly audit
    └── diagnostics.php           # CLI database integrity verification script
```

---

## XAMPP Installation Instructions (Windows)

1. Place the `naijavote` folder inside `C:\xampp\htdocs\naijavote\`.
2. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
4. Create a database named `bincomphptest` (if not already present) and import your Bincom assessment SQL dump (for example `bincom_test.sql`, excluded from public Git commits via `.gitignore`).
   - Or import via Windows PowerShell (when `bincom_test.sql` is placed in the project folder):
     ```powershell
     C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS bincomphptest;"
     Get-Content C:\xampp\htdocs\naijavote\bincom_test.sql | C:\xampp\mysql\bin\mysql.exe -u root bincomphptest
     ```
5. Open the application in your browser:
   ```text
   http://localhost/naijavote/
   ```

---

## Using Core Features

1. **View Polling-Unit Announced Results (`pages/polling-results.php`):**
   - Select **State → LGA → Ward → Polling Unit** using the cascading dropdowns (or enter a polling unit `uniqueid` such as `8`, `10`, or `19` in the **ID #** lookup box).
   - Inspect the party breakdown table, vote percentages, total votes summary, horizontal Chart.js bar chart, and any historical submission audit logs.
2. **Calculate LGA Summed Party Totals (`pages/lga-results.php`):**
   - Select a **State** and **Local Government Area** (e.g., `Ethiope West`, `Uvwie`, `Warri South West`, or `Ughelli North`).
   - View the dynamically summed totals computed strictly from `announced_pu_results`, including associated/reporting PU counts, ranked party table, bar chart, doughnut vote-share chart, and contributing polling units drill-down.
3. **Register a New Polling Unit (`pages/add-polling-unit.php`):**
   - Select **State → LGA → Ward**, enter the polling-unit name, code, description, and optional latitude/longitude.
   - Enter integer vote scores (`0` or higher) for every registered political party retrieved from `party`, then submit. Both the `polling_unit` record and all `announced_pu_results` rows are committed atomically via a PDO transaction.
4. **Search Directory, Print & Export CSV (`pages/polling-units.php`, `pages/reports.php`):**
   - Search polling units by name, PU code, or unique ID with state/LGA/status filters and pagination.
   - Generate print-friendly reports, inspect live data-quality diagnostics, or download formula-safe CSV files.

---

## Database Configuration

`config/database.php` resolves credentials in the following order:

1. Untracked `config/local.php` (copy from `config/local.example.php`).
2. Environment variables: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET`.
3. Local XAMPP defaults (`127.0.0.1`, port `3306`, database `bincomphptest`, user `root`, empty password).

No production database passwords are stored in source control (`config/local.php` and `.env` are excluded via `.gitignore`).

---

## How LGA Totals Are Calculated (Requirement 2)

`pages/lga-results.php` and `api/get-lga-results.php` compute party totals **exclusively** by aggregating polling-unit records from `announced_pu_results`:

```sql
SELECT
    apr.party_abbreviation,
    SUM(apr.party_score) AS total_votes,
    COUNT(apr.result_id) AS record_count,
    COUNT(DISTINCT pu.uniqueid) AS pu_count
FROM announced_pu_results apr
INNER JOIN polling_unit pu
    ON pu.uniqueid = CAST(apr.polling_unit_uniqueid AS UNSIGNED)
WHERE apr.polling_unit_uniqueid REGEXP '^[0-9]+$'
  AND pu.lga_id = :lga_id
GROUP BY apr.party_abbreviation
ORDER BY total_votes DESC, apr.party_abbreviation ASC;
```

- **Why `announced_lga_results` is excluded:** `announced_lga_results` contains pre-existing synthetic LGA figures (`11,469,573` total votes across 25 LGAs, including LGAs with 0 polling units). Requirement 2 mandates calculating real sums from `announced_pu_results`.
- **Why `ward` is not joined in the sum query:** Avoiding a join on `ward` eliminates any possibility of row multiplication before aggregation.
- **LGA identifier distinction:** `polling_unit.lga_id` joins against `lga.lga_id` (not `lga.uniqueid`, which differs in 23 of the 25 LGAs).

---

## Party Abbreviation Mapping (`LABOUR` vs `LABO`)

Inspection of `bincomphptest` confirmed:

- The `party` table contains 9 parties: `PDP`, `DPP`, `ACN`, `PPA`, `CDC`, `JP`, `ANPP`, `LABOUR`, and `CPP`.
- `announced_pu_results.party_abbreviation` is `CHAR(4)` and stores `LABO` for all 13 historical Labour Party polling-unit records (and all 25 `announced_lga_results` rows).
- Rather than blindly truncating unknown strings, `config/app.php` and `includes/functions.php` define an explicit verified mapping (`PARTY_CANONICAL_TO_STORAGE` and `PARTY_STORAGE_TO_CANONICAL`) mapping `LABOUR` ↔ `LABO` (`Labour Party`), while rejecting unrecognized codes exceeding 4 characters.
- When registering a new polling unit, all 9 parties are retrieved dynamically from `party` and saved into `announced_pu_results` (including `0`-vote parties).

---

## Known Database Limitations & Data Quality Findings

Detailed diagnostics are documented in `database/README.md`, accessible via **Reports &rarr; Database Diagnostics**, or runnable via CLI (`C:\xampp\php\php.exe database\diagnostics.php`):

- **Ward ID `0` and duplicates:** In 5 LGAs (`31, 32, 33, 34, 35`), every `ward` row has `ward_id = 0` (`52` rows), and LGAs `2, 15, 21` each contain duplicate `(lga_id, ward_id)` pairs. NaijaVote resolves wards 1-to-1 via `polling_unit.uniquewardid = ward.uniqueid` so ward lookups never cause Cartesian row multiplication.
- **Cross-LGA ward reference (`PU #16`):** Polling unit `#16` (`school in ethiope west`) is assigned `lga_id = 7` (Ika North-East) while its `uniquewardid = 59` points to `Oghara I` (`lga_id = 6`, Ethiope West). NaijaVote preserves `pu.lga_id` for LGA aggregation and flags the anomaly clearly on the PU results view.
- **Multi-batch submissions (`PU #10`):** `announced_pu_results` contains 14 rows across 2 submission batches for `polling_unit_uniqueid = '10'` (6 parties appear twice). Party scores are summed consistently across PU (`8,606`) and LGA (`12,280` for Ughelli North) views, with an expandable raw audit log showing both batches.
- **Coordinate-only PU stubs:** `170` rows (`uniqueid` `110..279`) have `lga_id = 0` and blank names/codes (GPS coordinates only).
- **Empty & orphaned legacy tables:** `announced_state_results` (`0` rows) and `announced_ward_results` (`0` rows) are empty; `agentname` (`4` rows) references `pollingunit_uniqueid` `1` and `2`, which do not exist in `polling_unit`.
- **Legacy zero-dates:** `lga`, `ward`, and historical `polling_unit` rows store `'0000-00-00 00:00:00'`, handled safely under MariaDB/MySQL `NO_ZERO_DATE`.

---

## Security Measures

- **SQL Injection Prevention:** PDO native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`) with explicit parameter binding (`PDO::PARAM_INT` for pagination limits/offsets).
- **XSS Prevention:** All dynamic output escaped with `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` via `e()` and `escapeHtml()` in JS.
- **CSRF & Duplicate Submit Protection:** Cryptographic CSRF tokens verified with `hash_equals()`, plus single-use submission nonces (`consumeSubmissionToken()`) and Post-Redirect-Get (PRG).
- **Atomic Transactions:** `polling_unit` and all `announced_pu_results` rows commit or roll back together via `beginTransaction()`, `commit()`, and `rollBack()`.
- **File & Route Hardening:** `.htaccess` blocks `.sql`, `.md`, `.env`, dotfiles, and direct HTTP access to `config/`, `includes/`, and `database/`; `index.php` uses an explicit page allowlist.
- **CSV Formula Injection Protection:** `sanitizeCsvCell()` prefixes leading `=`, `+`, `-`, `@`, `\t`, and `\r` characters with `'`.
- **Production Error Handling:** `display_errors` disabled; exceptions logged server-side without exposing database credentials or SQL traces.

---

## Testing Checklist & Verified Results

The following automated and CLI checks were executed directly against XAMPP (`PHP 8.5.12`, `Apache`, `MariaDB 10.11.16`, `bincomphptest`):

- [x] `php -l` syntax check passed across all 25 PHP files (`0` failures).
- [x] `php database/diagnostics.php` verified table counts (`150` PU result rows, `272` polling units, `25` LGAs, `263` wards, `37` states, `9` parties).
- [x] Security `.htaccess` & routing checks passed: direct HTTP requests to `/bincom_test.sql`, `/config/database.php`, `/includes/functions.php`, `/database/README.md`, and `/.gitignore` returned `403 Forbidden`; invalid `?page=../config/database` returned `404`.
- [x] **Test 1 (Polling-unit results):** Verified `get-states` (37), `get-lgas(25)` (25), `get-wards(34)` (12 wards with `ward_id=0` handled), PU `#8` (`3,369` votes matching SQL), PU `#10` (`8,606` votes & multi-batch flag), PU `#19` (`LABO` &rarr; `LABOUR` / `Labour Party`), PU `#14` (empty results state), PU `#999999` (`404`), and invalid ID `abc` (`400`).
- [x] **Test 2 (LGA aggregation):** Verified `get-lga-results.php` totals match independent raw SQL queries on `announced_pu_results` across all 8 active LGAs (`6`: 24,692; `7`: 4,780; `17`: 3,369; `19`: 12,280; `21`: 3,722; `22`: 20,420; `34`: 3,718; `35`: 15,824) and empty LGA `#31` (`0`).
- [x] **Test 3 (Polling-unit registration):** Tested invalid negative/incomplete submission rejection, bad CSRF rejection, valid transactional registration with `0`-vote parties (`LABOUR = 0`, `CPP = 0`) inserting 1 `polling_unit` + 9 `announced_pu_results` rows referencing `lastInsertId()`, duplicate submission rejection with consumed token, explicit PDO rollback check (`0` orphaned rows), and cleanup of the synthetic test row.
- [x] **Test 4 (CSV, DOM, Assets & Live Chrome DevTools):** Verified CSV export for Uvwie (`20,420` votes, `text/csv`), formula-injection escaping (`sanitizeCsvCell`), rendered DOM/asset integrity across all routes, and live Chrome DevTools inspection covering Dashboard, cascading dropdowns, Chart.js bar & doughnut charts, Search/Pagination, Reports, Dark/Light theme toggle, and mobile (`390x844`) responsiveness (`0` JS console errors, `0` failed network requests).

---

## Deploying to cPanel & GitHub

1. **GitHub Preparation:**
   - Ensure `bincom_test.sql` is **not** committed to a public repository unless explicitly authorized (`.gitignore` already excludes `*.sql`, `config/local.php`, and `.env`).
2. **cPanel Deployment:**
   - Upload project files into `public_html/naijavote/` (or `public_html/` for root domain).
   - Create a MySQL database and user in cPanel &rarr; **MySQL Databases**, and import the SQL dump via cPanel **phpMyAdmin**.
   - Copy `config/local.example.php` to `config/local.php` on the server and set `'env' => 'production'` along with your cPanel `dbname`, `username`, and `password`.
   - Remove `bincom_test.sql` from the web root after importing (even though `.htaccess` blocks `.sql` downloads).
   - `getBaseUrl()` automatically adapts to root `/` or `/naijavote/` subdirectories with no hardcoded `localhost` URLs.

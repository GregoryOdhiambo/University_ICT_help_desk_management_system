# UHMS – University ICT Helpdesk Management System
CIT 417 Data-Driven Websites – Integrated Practical Class Exercise (Weeks 1–8)

Stack: PHP 8.0+ (PDO), MySQL / MariaDB, HTML, CSS, and a small same-origin JavaScript enhancement (no external services).

## Installation (XAMPP / WAMP / LAMP)
1. Rename this folder to `UHMS_<YourRegistrationNumber>` and copy it into the web root
   (`C:\xampp\htdocs\` or `/var/www/html/`).
2. Start **Apache** and **MySQL/MariaDB**.
3. Import the database: open phpMyAdmin → *Import* → choose `database/ict_helpdesk.sql`
   (or run `mysql -u root -p < database/ict_helpdesk.sql`). This creates `ict_helpdesk`,
   all application tables, starter knowledge articles, and sample data. **This setup script
   drops and recreates the application tables; back up any existing data before importing it again.**
   To preserve an existing installation of the original schema, take a database backup and run
   `database/additional_features_migration.sql` once instead.
4. If your MySQL account is not `root` with an empty password, edit the constants at the top of `db.php`.
5. Open `http://localhost/UHMS_<YourRegistrationNumber>/`.

## Test accounts
| Role | Email | Password |
|------|-------|----------|
| Student | student@example.com | Student123! |
| Administrator | admin@example.com | Admin123! |

## Project structure
```
db.php                 PDO connection component (Task 2)
login.php / logout.php Authentication, sessions (Task 3)
dashboard.php          Read – role-aware ticket list (Task 4.2)
submit_ticket.php      Create – students only (Task 4.1)
update_status.php      Update – admin only, POST + CSRF (Task 4.3)
delete_ticket.php      Delete – confirmation page, then POST + CSRF (Task 4.4)
view_ticket.php        Single ticket; students limited to their own
api/tickets.php        REST API: GET, GET?id, PATCH?id (Task 6)
api/dashboard.php      Role-scoped ticket data for asynchronous dashboard filtering
reports.php            Administrator summaries and CSV report export
knowledge_base.php     Searchable support articles and ticket recommendations
notifications.php      User-scoped notifications and read state
download_attachment.php Authorized download route for ticket files
submit_feedback.php    Customer feedback for resolved tickets
includes/              bootstrap (session, CSRF, auth helpers, audit/notification helpers), header, footer
assets/                Responsive styling and async dashboard filtering
uploads/               Private ticket attachment storage (Apache access denied)
database/ict_helpdesk.sql  Exported schema + sample data (Task 1)
database/additional_features_migration.sql  One-time, data-preserving upgrade from the original schema
testing/               cURL script, manual checklist, evidence template (Task 7)
```

## Security controls implemented
- **Passwords:** `password_hash()` (bcrypt) in the database; verified with `password_verify()`.
- **SQL injection:** PDO real prepared statements (`ATTR_EMULATE_PREPARES = false`).
- **XSS:** every dynamic value is output through `e()` (`htmlspecialchars`); a CSP header blocks inline scripts.
- **CSRF:** per-session token required on every state-changing form (login, ticket submit, status update, delete, logout) and, for the API, in the `X-CSRF-Token` header.
- **Authorization:** checked on the server in every protected script (`require_role()`); students cannot open admin pages, the API, or other students' tickets by typing URLs.
- **Sessions:** HttpOnly + SameSite cookies, `session_regenerate_id()` on login, idle timeout (30 min).
- **Delete** uses POST only; the GET request shows a confirmation page and changes nothing.
- **Errors:** database details are written to the server log, never shown to users.
- **Advanced ticket search:** filter by text, status, priority, category, and assignee; all filters
  are role-scoped and use prepared statements. Dashboard results refresh asynchronously.
- **Operations:** administrators can manage priority and assignment. New tickets are routed to
  the administrator with the fewest active assignments. Priority sets a target SLA (Critical 4h,
  High 24h, Medium 48h, Low 72h); overdue tickets are highlighted.
- **Engagement and traceability:** ticket changes create audit entries and user notifications.
  Students can rate resolved tickets and access category-matched knowledge articles and similar
  resolved-ticket recommendations.
- **Attachments:** one optional PDF/JPG/PNG/TXT file up to 5 MB per submission. Files are stored
  under `uploads/`, blocked from direct web access, and delivered only after ticket ownership checks.
- **Reporting:** administrators can filter summary reports and export ticket data as CSV.
- **Responsive interface:** dashboard, forms, and knowledge articles adapt to narrow screens.

## Using the API
The API requires an **administrator session cookie**. In Postman: log in through the browser or `POST login.php`
(with a `csrf_token` from the login form), and keep the cookie jar.
For `PATCH`, send the header `X-CSRF-Token: <token>`; the token is shown on the admin dashboard
("API testing helper") and is also returned in the `X-CSRF-Token` response header of every API call.

```
GET   /api/tickets.php            -> 200 {success, data:[...]}
GET   /api/tickets.php?id=1       -> 200 | 404
PATCH /api/tickets.php?id=1       -> body {"status":"Resolved"} or status/priority/assigned_to -> 200 | 400 | 403 | 404
other methods                      -> 405
no session -> 401, student session -> 403
```

`GET /api/dashboard.php` provides authenticated, role-scoped filtered results for the dashboard
(`q`, `status`, `priority`, `category`, and admin-only `assignee` query parameters).
Automated cURL run: `BASE=http://localhost/UHMS_<RegNo> bash testing/api_tests.sh | tee testing/api_test_output.txt`

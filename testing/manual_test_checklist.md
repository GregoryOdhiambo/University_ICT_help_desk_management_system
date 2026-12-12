# Manual acceptance & validation tests

Tester: ______  Date: ______  Registration No.: ______

| # | Test | Expected | Result (Pass/Fail) | Evidence (screenshot file) |
|---|------|----------|--------------------|----------------------------|
| 1 | Open `login.php` (DB connected) | Login page loads, no error | | |
| 2 | Login `student@example.com` / `Student123!` | Student dashboard (own tickets only) | | |
| 3 | Student submits valid ticket | Ticket created, status Open, appears on dashboard | | |
| 4 | Student: empty description | Rejected with message | | |
| 5 | Student: description < 10 chars | Rejected | | |
| 6 | Student: priority tampered to `Urgent` (edit the HTML select value in dev tools) | Rejected | | |
| 7 | Student: description `<script>alert(1)</script>` (≥10 chars) | Stored and displayed as plain text, no alert | | |
| 8 | Student opens `delete_ticket.php?id=1` | 403 Access denied | | |
| 9 | Student opens `view_ticket.php?id=<other user's ticket>` | 403 Access denied | | |
| 10 | Student opens `/api/tickets.php` | 403 JSON | | |
| 11 | Submit ticket form with CSRF token removed (dev tools) | 403 Invalid CSRF token | | |
| 12 | Logout | Redirected to login; Back button / dashboard URL requires login | | |
| 13 | Login `admin@example.com` / `Admin123!` | Admin dashboard, all tickets + submitter | | |
| 14 | Admin changes ticket status | Saved; shown on dashboard | | |
| 15 | Admin clicks Delete → Cancel | Nothing deleted | | |
| 16 | Admin clicks Delete → confirm | Ticket removed; updated list shown | | |
| 17 | Admin opens `submit_ticket.php` | 403 Access denied | | |
| 18 | Wrong password / invalid email format | Error message, no login | | |
| 19 | `GET delete_ticket.php?id=N` | Shows confirmation only, does not delete | | |
| 20 | API tests (`api_tests.sh` or Postman) | See `api_test_output.txt` | | |
| 21 | Search dashboard by ticket ID/category/description and combine filters | Only matching tickets for the signed-in user/role appear | | |
| 22 | Submit tickets with each allowed priority and inspect due date | SLA target follows priority and overdue tickets are highlighted | | |
| 23 | Submit a ticket with a PDF/JPG/PNG/TXT attachment | Authorized ticket viewers can download; other students are denied | | |
| 24 | Create/assign/update a ticket as administrator | Assigned administrator and ticket owner receive notifications; changes appear in activity | | |
| 25 | Mark a notification read | Only the signed-in user's notification changes state | | |
| 26 | Resolve a student's ticket and submit a rating | Rating appears on the ticket and in report metrics | | |
| 27 | Search knowledge base and view a recommended article | Search results and category-matched recommendations load | | |
| 28 | Export filtered administrator report | CSV contains matching records and opens as a spreadsheet | | |
| 29 | Resize dashboard/forms to a narrow viewport | Controls remain usable without page-level horizontal overflow | | |

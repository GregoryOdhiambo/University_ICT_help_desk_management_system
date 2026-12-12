# API testing evidence
Registration No.: ______   Date: ______

Run `testing/api_tests.sh` (or Postman) and paste/attach the output here.
Save the raw cURL output as `testing/api_test_output.txt` and add Postman screenshots to `testing/screenshots/`.

| Test | Request | Expected | Actual |
|------|---------|----------|--------|
| No session | GET /api/tickets.php | 401 | |
| Student session | GET /api/tickets.php | 403 | |
| All tickets | GET /api/tickets.php | 200 + JSON list | |
| One ticket | GET /api/tickets.php?id=1 | 200 | |
| Nonexistent ticket | GET /api/tickets.php?id=9999 | 404 "Ticket not found" | |
| Invalid id | GET /api/tickets.php?id=abc | 400 | |
| PATCH without CSRF | PATCH ?id=1 | 403 | |
| PATCH invalid status | PATCH ?id=1 {"status":"Closed"} | 400 | |
| PATCH valid | PATCH ?id=1 {"status":"Resolved"} | 200 | |
| Unsupported method | DELETE /api/tickets.php?id=1 | 405 | |

MEDIQUEUE PHP STUDENT PROTOTYPE
================================

STACK
- PHP 8.1+ (PDO, fileinfo)
- MySQL 8 / MariaDB
- HTML, CSS and JavaScript
- Designed for XAMPP on Windows

INSTALLATION (XAMPP)
1. Copy the MediQueue_Project folder into C:\xampp\htdocs\
2. Start Apache and MySQL from XAMPP Control Panel.
3. Open http://localhost/phpmyadmin
4. Import database/mediqueue.sql (it creates the mediqueue database).
5. Open config.php and set DB_USER / DB_PASS if your MySQL account is not root with a blank password.
6. Visit http://localhost/MediQueue_Project/seed.php once to create demonstration accounts.
7. Delete seed.php after it confirms the accounts have been created.
8. Open http://localhost/MediQueue_Project/

DEMO ACCOUNTS
Patient:       patient@mediqueue.test / Patient123!
Reception:     reception@mediqueue.test / Staff123!
Clinician:     clinician@mediqueue.test / Doctor123!
Administrator: admin@mediqueue.test / Admin123!

ROLE CAPABILITIES
- Patient: appointments, own queue, own symptom reports, library, alerts, own health summary.
- Receptionist: create walk-in tickets, progress queue tickets.
- Clinician: view symptom reports and mark them under review.
- Admin: staff functions plus publish sourced demonstration notices.

IMPORTANT
- Use fictional data only.
- This is a student demonstration, not a deployed medical service.
- No diagnosis, treatment recommendation, prescription, emergency monitoring, live hospital data, SMS or verified outbreak integration is implemented.
- Krio language selector is a draft placeholder. Obtain fluent-speaker review before use with real patients.
- Demo article content is general placeholder content. Clinical content and alert publishing require qualified review and verified sources.
- Audio uploads are limited to 8 MB. Files are stored in uploads/audio and served through audio.php with role checks. Configure server-level protection and retention before deployment.
- For deployment, use HTTPS, secure cookie settings, least-privilege database credentials, CSRF protection, rate limiting, backups, malware scanning and a formal retention policy.
- Do not use real patient records or real voice recordings in the classroom demonstration.

TESTING CHECKLIST
[ ] Register a new patient account.
[ ] Sign in and sign out.
[ ] Request an appointment and verify it is labelled requested.
[ ] Join a queue and view the ticket.
[ ] Sign in as receptionist and change queue status.
[ ] Submit a symptom report with consent.
[ ] Upload an optional audio file and verify the record appears.
[ ] Sign in as clinician and mark the report under review.
[ ] Browse the health library.
[ ] Sign in as admin and publish a sourced demo notice.
[ ] Try opening staff/clinical pages with a patient account; access should be denied.
[ ] Test layout at desktop and mobile widths.

FIGMA
Import assets/MediQueue_Figma_UI_Reference.png into Figma as a visual reference. The file is a reference board, not an editable Figma project. Recreate components as native Figma frames if the lecturer requires a native Figma file.

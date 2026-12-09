# Changelog

All notable changes to the Client portal (local_clientportal) are listed here.

## [v2.5.0] - 2026-12-10

### Added
- **Procedures** (*Compliance > Procedures*). Staff read a procedure and tick "I have read and understood this procedure and will follow it".
  - A library of procedures with a code, owner, category and review date (the owner is reminded on that date).
  - Content as a file (PDF, Word, images), written in the editor, or both.
  - Versions: a **major** change asks everyone to read and acknowledge it again; a **minor** change (typo, formatting) keeps their acknowledgements. People reading it again see "What changed".
  - Optional minimum time on the page and "must open the file first" before the tick box works.
  - Every acknowledgement records who, when, which version, time on the page, whether the file was opened and the IP address. Acknowledgements can't be edited or deleted in the portal, and "Log in as" can't acknowledge for someone.
  - Reports: who has read each procedure (with "needs to read the new version"), a people-by-procedure matrix, CSV and PDF.
  - Site staff can share a procedure with every client.
- **Licences and tickets** (*Compliance > Licences and tickets*): working at heights, confined space, high risk work licences and any other ticket or card.
  - Ticket types per client, with the details to ask for, licence classes, usual validity, expiry reminders and checking. A ready-made Australian list (Working at Heights, Confined Space Entry, High Risk Work Licence with its classes, White Card, First Aid, CPR, Gas Test Atmospheres, EWP, Forklift, Driver's licence) is ready to use with one click.
  - Learners upload a photo of the front and back (or a PDF) from *My licences and tickets*; client staff can add one for them. Photos are scaled to 2000 px and their EXIF data (including location) is removed.
  - Checking: a verifier compares the photo with the details and accepts or rejects it with a reason; "checked against the regulator's register" can be recorded. Nobody checks their own. Or self-declared, labelled as such.
  - Expiry reminders (default 90, 60, 30, 7 and 0 days), weekly while expired, and a managers' summary when tickets expire. Renewing replaces the old ticket and keeps the history.
  - When a ticket expires: a warning on the learner's dashboard, or (per ticket type) client-owned enrolments in chosen courses are suspended until a renewed ticket counts. Refresher courses are never blocked, and access comes back by itself.
  - Reports: who holds what, a to-check queue, a 12-month expiry calendar, who is missing a ticket, CSV, and an evidence pack (ZIP of the proof with a PDF summary) per person or ticket type.
  - A valid ticket can meet a Training Matrix competency (Training Matrix 1.3.0).
- Rules can now require a **procedure** or a **licence or ticket** as well as a course, for everyone, a group, a department or a position, with the same due dates, reminders, manager summaries, "Run now" and Due training page.
- *Compliance > Settings*: each client's own procedure and ticket settings, over the site defaults in *Client portal > Settings > Procedures, licences and tickets*.
- Team page: "Checks tickets" marks a representative or trainer as a verifier.
- Learner dashboard: procedures and tickets due appear in "Training you need to complete", and expired tickets show a warning. With the Premium SaaS theme 1.7.3, *My procedures* and *My licences and tickets* are in the left menu.
- Dashboard cards: procedures overdue, tickets expiring in 30 days and tickets waiting to be checked.
- New messages (each can be email and notification): Procedures, Licences and tickets, and the verifiers' daily list of tickets to check.
- Daily tasks: licence and ticket expiry, and procedure review reminders.
- Help centre: 19 new guides with screenshots (procedures, licences and tickets, and what learners see).

### Upgrade notes
- Existing rules keep working unchanged: they become course rules. The upgrade adds the new tables and the shared starter ticket types (switched off for each client until used).
- Pairs with Training Matrix 1.3.0 (tickets meeting competencies) and Premium SaaS theme 1.7.3 (left menu items). Both are optional.
- Privacy: acknowledgements and tickets (with their photos) are exported and deleted with a person's data.

## [v2.4.2] - 2026-12-07

### Fixed
- Training pathways in the portal keep working with Training Pathways 1.1.1 and later, which renamed
  its database tables. Older Training Pathways versions keep working too. Nothing to do after upgrading.

## [v2.4.1] - 2026-12-07

### Fixed
- A client's sign-in page shows the logo uploaded in Cohort Branding (1.4.4 or later). It only looked at the older Logo URL box, so an uploaded logo was missing from the sign-in page.

### Upgrade notes
- Nothing to do. Pairs with Cohort Branding 1.4.5, which lets the sign-in page load an uploaded logo before anyone has signed in.

## [v2.4.0] - 2026-11-25

### Added
- Shared courses (*Client portal > Shared courses*). A shared course is one of your courses with learners from more than one client. "Keep clients apart":
  - gives each client its own Moodle group in the course (in a "Clients" grouping), named after the client;
  - keeps each learner in their client's group automatically: when enrolled, when an enrolment is assigned to a client, and when it is released. Memberships are marked as Client Portal's, so teachers can't remove them by accident;
  - sets the course to separate (or visible) groups, and optionally the activities already in it. "Lock it" forces the group mode, but is off by default so the course author's choices stand;
  - shows exactly what will change before you confirm, and Undo puts the course and every activity back the way they were (keeping or deleting the client groups).
- Setting *Shared courses*: Off, Suggest (default: listed for one-click set-up) or Automatic (set up as soon as a second client has learners in the course), with defaults for group mode, existing activities and locking.
- Shared courses that need attention are flagged: groups made by the course author that mix clients, client staff in the course who can see every group, and learners not yet in their client's group (with "Fix now"). An hourly task repairs missed memberships (bulk enrolments, restores) and, in Automatic mode, sets up new shared courses.
- *Keep clients apart* checklist: new "Shared courses" item, with Fix all.
- Add a learner (Learners > "+ Add a learner"), for client managers, and representatives when *Representatives can add learners* is on:
  - name, email, optional username and password (generated when empty, checked against the site password policy), must change password at first sign-in, groups, and the client's own courses;
  - no emails at all unless "Send emails" is ticked: no new-account email and no course welcome message;
  - a sign-in card with the client's branded sign-in link, username and password, with Copy and Print. The password is shown once and never stored in plain text or logged;
  - an email that already has an account adds that account to the organisation, with its username and password unchanged and nothing said about where else it is enrolled;
  - "Add many learners": paste rows from a spreadsheet, see the results, and download the sign-in details as a CSV made in the browser.
- Help guides: "Add a learner without sending an email" and "Your learners' sign-in details".

### Changed
- Portal reports, exports and the Marking tab are unchanged: they stay scoped by owned enrolments, never by group membership.

## [v2.3.0] - 2026-11-20

### Added
- Required training (Compliance > Rules). A client manager picks a course and who must complete it (all learners, a group, a department or a position) and sets:
  - when it is due: a number of days after being assigned, or a fixed date;
  - how often it repeats: every so many months or days after completion, or the same date every year;
  - reminders before the due date (for example 14, 3 and 0 days), reminders while overdue, and when managers are told;
  - an extra message added to every reminder.
- Learners are enrolled automatically and get a message when training is assigned. Rules run every hour, and a rule can be run straight away.
- Renewals: when a course repeats, the next round opens a set number of days before it is due. That learner's progress in the course is cleared so they can do it again: activity and course completion, quiz, SCORM, H5P and lesson attempts. Assignments get a new attempt, and earlier submissions stay. A summary of what was cleared is kept with the completed round, and the gradebook history keeps the old grades.
- Managers get one summary of who is overdue. It goes to the learner's manager in Training Matrix when one is set, otherwise to the client's managers.
- Compliance > Due training: on track, overdue, due soon and completed, with filters, a CSV export and "Remind now".
- "Required training due" on the portal dashboard, "Required training" on the learner page, and "Training you need to complete" at the top of the learner's own Dashboard and My courses page.
- Messages come from the client's name through Moodle messaging, so learners can choose email or notifications.

### Changed
- Compliance is always in the portal menu and opens Due training. The Training Matrix view is now its "By position" tab.

## [v2.2.1] - 2026-11-19

### Fixed
- After Build your structure with AI creates items, the message now uses singular words for one item ("1 department", not "1 departments").

## [v2.2.0] - 2026-11-18

### Changed
- Build your structure with AI and Ask about this report now run through LMS Labs AI credits, like every LMS Labs plugin, using the site's LMS Labs connection (AI Grader Central Config). The credits charged (currently 20 for a structure suggestion and 3 for a report question) are set by LMS Labs and billed to the client. Sending the same request twice is charged once. Moodle's own AI providers are no longer used, and the Moodle AI policy step is gone.
- A clear message when the site is out of AI credits.

## [v2.1.1] - 2026-11-17

### Changed
- Changing a person's main organisation updates their branding straight away (with Cohort Branding 1.4.3, which brands people by their main organisation).

## [v2.1.0] - 2026-11-17

### Added
- One account across organisations. A person can be a learner with one client and a trainer, assessor or manager with another, with a single sign-in. Adding staff by email reuses their existing account instead of creating a second one. Staff who are also learners can open their own courses, dashboard and learner pages as well as the portal, and get a "My learning" button in the portal bar. New setting *One account across organisations* (on).
- Main organisation. Everyone in a client has a main organisation, set automatically when they first join a client and moved when they leave it. When usage cannot be tied to a client's course, the main organisation is billed. Training providers can change it on the learner's page.
- "Also with another organisation" badge on the learners list, team list and learner page. The other organisation's name is never shown.
- A person can hold a Training Matrix position with several clients. Each client sees only its own position for that person.
- Branded sign-in. Each client has its own sign-in link (Team page) that opens the sign-in page with the client's logo, colours and name, using its Cohort Branding. The link cannot be guessed, and inactive clients have none. With the Premium SaaS theme the theme's sign-in panel takes on the client's colour and logo.
- Course catalogue for learners. Every course from their organisations, plus the site's courses open to join (self enrolment or a fee), in tiles or a list, sorted by newest, name or price, with search. Another client's courses are never listed. Linked from the main navigation.
- Build your structure with AI (Onboarding page). A manager describes the organisation and the AI suggests departments, positions and the competencies each position needs. The manager unticks or renames items, then creates them in Training Matrix in one go. Existing departments, positions and competencies are reused, never duplicated.
- Ask about this report (Reports page). Plain-language questions about the progress report, with suggested questions. Learner names are not sent to the AI (they are sent as codes and put back on screen), and the rows shown with the answer come from the report itself. Uses up to 500 rows with the current filters.
- Both AI features use the site's Moodle AI providers, ask people to accept the site's AI policy first, and bill the AI credits to the client.

### Changed
- Moodle 5.3: new staff accounts are created with \core\user::create_user() (user_create_user() is deprecated).

## [v2.0.5] - 2026-11-15

### Fixed
- Counts of one read correctly, for example "1 learner doesn't have a role yet" and "1 person", instead of "1 learners" and "1 people".

## [v2.0.4] - 2026-11-15

### Added
- LMS Labs plugins can say which client an AI action was for. The credits are then billed to that client, whoever clicked. AI Training Matrix 1.1.5 uses this for a client's own positions.

## [v2.0.3] - 2026-11-13

### Fixed
- Works with AI Training Matrix 1.1.3, which renamed its database tables. Client Portal finds the tables under either name, so it works with Training Matrix before and after the update.

## [v2.0.2] - 2026-11-13

### Fixed
- The New course button showed "[[createcourse]]" instead of "Create course".
- The first column on *Keep clients apart* showed "[[setting]]" instead of "Setting".
- *Usage and billing* by plugin showed "core_ai" instead of "Moodle AI credits".
- Clients report cards no longer read "1 assessors" or "in 1 categories".
- The Team page's activity log showed a course number instead of the course name for teacher and enrolment changes.

## [v2.0.1] - 2026-11-13

### Added
- **Clients report** for the site owner (*Site administration > Client portal > Clients report*, and under *Reports* in the Premium SaaS theme's menu and the Quick links block). Cards for clients, courses built, trainers, learners, active learners, enrolments, LMS Labs credits and the amount to invoice; charts of credits by client, by week and by plugin; a table of every client with a total row; this week, last week, this month, last month or any dates; CSV export.
- LMS Labs credits are counted per client from the LMS Labs AI plugins:
  - Read from the records the plugins already keep: AI Safety Hazards, AI Soft Skills, AI Visual Learning, AI Advent Speaking and Writing, AI Science, AI Anatomy, AI Slideshow, AI Video Conference, AI Virtual Classroom live classes (1 credit per 2 learner-hours, trainers not counted), AI Quiz Remedial, AI Course Builder, AI PDF feedback and RTO Compliance certificates. Finished records only; each record is counted once.
  - Reported by the plugins themselves from their next release (AI Content Creator, AI Course Format, AI Quiz, AI Quiz Maker, AI Knowledge Check, AI Video Activity, AI Interactive Video, AI Branched Scenario, AI Language Teacher, AI Course Information, AI Mapping, AI Slide Flow, AI Smart Workbook, AI Essay Grader, AI SCORM Voiceover, AI Training Matrix and the AI Virtual Classroom quiz).
- `\local_clientportal\api::record_lmslabs_call()`: plugins pass the LMS Labs reply as it came back. The credits it says were charged are used (`creditsCharged`, `creditsUsed`, `credits_used` and similar), otherwise the plugin's own price; failed calls are not counted, and a job id makes a polled job count once. When a plugin can only pass the system context, the page's course decides the client.

- Client representatives saw the "Mark work" help guide, though marking is only for managers, trainers and assessors.

## [v2.0.0] - 2026-11-13

### Added
- **Client courses.** Tick what each client may do (*Site administration > Client portal > Clients > Edit*):
  - *Build courses*: the client gets its own course category, hidden from everyone else. Its managers create categories and courses from the new **Courses** tab, choose the layout (including AI Course Format), edit content in Moodle, and enrol their own learners: one by one, a whole group, or everyone in the organisation (including people who join later).
  - *Trainers*: managers add their own trainers from the Team page (a new account, emailed a password) and make them editing or non-editing teachers in their courses. Trainers sign in to the portal and see only the courses they teach, the work to mark and help.
  - *Assessors*: managers mark staff as assessors, who mark work in every one of the client's courses without being enrolled.
- **Marking** tab: assignment submissions and quiz attempts waiting to be marked in the client's courses, oldest first, with a link to the marking screen.
- Client staff can now work inside their own client's courses (and only those). A "Back to the portal" bar shows at the top of those course pages.
- **Keep clients apart** (*Site administration > Client portal*): a checklist of the site settings that stop one client's people or courses showing to another (messaging, site search, the course list, profiles, blogs, tags, guest access, the site home page, the online users block), with Fix and Fix all.
- **Usage and billing** report per client and week or month: AI credits, AI actions, active learners, new enrolments, completions, and the amount at each client's prices; CSV export. Moodle AI actions are counted automatically (credits per action are settings), and other plugins can report usage with `\local_clientportal\api::record_usage()`.
- **Xero**: connect once, then every Monday the portal adds each billed client's usage to a draft invoice in Xero (one draft per client per month, a line per week); the contact is found by name or created. Supports Xero apps made before and after March 2026 (granular scopes).
- Six new help guides.

### Changed
- Every enrolment in a client's own course is owned by that client automatically.
- Staff accounts can be created with the Trainer role on the admin Staff page as well.

## [v1.1.0] - 2026-11-13

### Added
- Staff onboarding and monitoring inside the portal, aligned to the client's departments, positions, competencies and pathways (needs AI Training Matrix and/or Training Pathways):
  - **Onboarding** tab (managers): who has no role yet, new starters and anyone overdue; set a learner's position, department, start date, direct manager and employee ID; add pathways with a finish-by date; enrol them in every course their role and pathways need. Courses that can't take a manual enrolment are listed instead.
  - **Compliance** tab: compliance rate, expired, expiring in 30 days, in progress and not started; a people × competencies grid with group, department, position and status filters; CSV export.
  - **Pathways** tab: pathway cards, each person's current stage, progress, finish-by date and overdue flag; managers sign off "Manager sign-off" steps and add people.
  - Learner page: role, competencies with expiry dates, and pathways with sign-off buttons. Learners list: role and compliance columns. Dashboard: compliance and onboarding cards.
  - Six new help guides with screenshots.
- Settings: *Onboarding enrols learners* and *Client managers can sign off pathway steps* (both on).
- Everything is limited to the client: its own learners, and its own or shared definitions and pathways. Each action is in the activity log.

## [v1.0.6] - 2026-11-12

### Fixed
- Client staff who open one of the portal's site-admin pages (for example by an old bookmark to Clients) are now sent to their portal. Before, they saw Moodle's "Access denied" page in the full site layout. No data was exposed.

## [v1.0.5] - 2026-11-12

### Fixed
- Passes the full GitHub CI (moodle-plugin-ci) on every branch in the matrix:
  - Code checker: no warnings (inline comments start with a capital letter; tests declare coverage in the doc block as well as attributes).
  - Mustache lint: the header template no longer leaves the page wrappers open; ui::header() opens them and ui::footer() closes them.
  - Grunt/stylelint: no `!important` except where the portal must beat the theme's layout or Cohort Branding's heading colours (marked with stylelint comments), and blank lines before `@media`.
- Now installs on Moodle 4.4 (`requires` 2024042200, supported 4.4 to 5.3). Every API it uses exists in 4.4.

## [v1.0.4] - 2026-11-11
### Changed
- The new-staff email field uses PARAM_EMAIL and the "Extra allowed pages" setting uses PARAM_TEXT (no PARAM_RAW anywhere).
- Added an empty thirdpartylibs.xml (the plugin bundles no third-party libraries).

## [v1.0.3] - 2026-11-11
### Fixed
- The portal tabs no longer show a tiny scroll bar in the Premium SaaS theme.

## [v1.0.2] - 2026-11-11
### Changed
- All portal CSS classes and variables now start with `cport-` (were `lcp-`), so styles from other plugins that also use `lcp-` (for example local_custompage) can't change the portal.
- Install notes: purge all caches after installing an update from a ZIP.

## [v1.0.1] - 2026-11-11
### Fixed
- Restored the full text of 13 longer help and intro strings (for example the staff page intro and "Create a new user" note) that 1.0.0 cut short.

## [v1.0.0] - 2026-11-11
### Added
- Help tab for client staff: 17 short guides to every portal page (getting started, dashboard, learners, groups, reports, certificates, team, privacy), each with a screenshot, numbered pins and steps. The team guide shows only to client managers.
### Changed
- PHPUnit metadata uses attributes (ready for PHPUnit 12).

## [v0.1.1] - 2026-11-11

### Fixed
- Certificate downloads work with Custom certificate 5.2 and later (Moodle 5.2 and 5.3), which changed how certificates are made.

### Changed
- Opening a course the client did not enrol the learner in shows a calm "This course is private" notice instead of an error.
- Course totals show as a percentage, and activity grades as "85 / 100".
- Links use the client's brand colour.

### Tested
- Moodle 4.5 and Moodle 5.3 (Premium SaaS theme, Cohort Branding, Custom certificate).

## [v0.1.0] - 2026-11-11

### Added
- Clients (one per cohort), with client managers and client representatives who sign in straight to the portal and are kept out of the rest of the site.
- Dashboard, learners, learner detail with activity drill-down, client groups, reports with CSV and Excel export, certificates with ZIP download, team page and activity log.
- Enrolment ownership: clients see only the enrolments they own. New enrolments are assigned automatically when the learner belongs to one client.
- Cohort Branding support for the portal's logo and colours.
- Privacy provider, and a "Client portal user" role created on install.

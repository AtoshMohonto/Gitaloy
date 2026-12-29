# GITALOY_PROMPT.md

Project brief for **Gitaloy (গীতালয়)**, an app for running Gita schools in Bangladesh. Read it before extending the system.
README.md covers folders, installation and hosting.

## Context

Children gather in a temple yard, a natmandir or a home courtyard every **Friday** for a Gita class.
Classes are free. From 2027 there may be a yearly **admission fee**, which buys harmoniums, tablas, sound
systems, notebooks, pens and photocopies. Families may also give **pranami**, rice or other things by
choice; that is never a fee. Many **organizations** run many schools each, in many areas.

## Domain rules

- Geography: **Division → District → Upazila → Village**. Every student and center belongs to a village.
- **Gita school** (table `centers`): belongs to a village and, unless independent, to one organization.
- **Para**: the part of a village a child comes from; written on the student and counted in reports.
- **Offering** (table `offerings`): pranami, rice or other gifts, entered with attendance or on their own.
- **Inspection**: a field inspector's visit report, open until its action is done.
- **Class**: optional. There are no Gita levels; every student is followed on their own. A teacher can write a class that is not in the
  list; it is kept for that school only (`classes.center_id`, `classIdFor()`).
- **Verses** (table `student_verses`): which of the 700 verses in 18 chapters a student knows by heart (`includes/verses.php`).
- **Lesson** (table `syllabuses`): what is taught, with kind, book, homework and method. Written for everyone (admin), for an
  organization or for one school. A teacher's own copy (`copied_from`) replaces the original in that school only.
  `syllabus_progress` holds how far each school is.
- **Account of money** (`modules/finance/`): each school and each organization has its own. `donations.center_id` or
  `organization_id` is the receiver; `from_organization_id` marks money an organization gave to a school, so one row serves both accounts.
- **Independent teacher**: a teacher whose school has no organization. They manage their own school.
- **School options** (`centers.hidden_options`, `centers.rules`): a teacher switches off what the school does not do. Wrap such a part in
  `schoolUses('pranami', $centerId)`; the list is `SCHOOL_OPTIONS`. It only tidies the pages, permissions stay separate.
- **Instrument** (table `instruments`): what a school owns and its condition.
- **Message** (`modules/chat/`): text only, deleted after one month, never in backups. The rules on who may write to whom are in `chatPeopleSql()`.
- **Academic year**: a named period (e.g. 2026–2027). Exactly one year is active at a time; all
  sessions, fees, tasks, and distributions link to a year.
- **Session**: the class a school held on one date; one per school and date (`findSession()`). Attendance is recorded
  per student as Present/Absent. `sessions.type` is filled from the date and not shown.
- **Class days** (`centers.class_day`): one or more days, such as `Monday,Friday`; read with `classDays()`. A class can also be held on any other date.
- **Attendance + Friday fee**: when marking attendance, staff can also collect the Friday fee
  per student in the same step, creating a paid fee record.
- **Fee**: billed per head (`Admission` once a year per student, `Monthly` or `Friday`), with amount, paid amount, status
  (Paid / Partial / Unpaid), and optional linked session/month.
- **Homework and tests** (table `tasks`, column `kind`): marks are optional for homework. `task_results.completed` is 1 (done) or 0 (not done);
  no row means the teacher has not checked it yet. Students see their work before it is checked.
- **Student ranking** (`studentScores()` in `modules/performance/performance_db.php`): attendance 40, homework 20, marks 20, new verses 20.
- **Distribution**: a plan scoped to a division or district for one item with a target quantity.
  Actual per-student distributions are recorded against the plan.
- **Student ID**: auto-generated as `GIT-#####` (e.g. GIT-00001), used as the student's login username. Typing it in any
  student search opens the profile (`findStudentByCode()`), inside the user's own schools only.

## Roles

| Role | Scope | Capabilities |
|------|-------|--------------|
| Admin | Global | Everything incl. geography, centers, users, setup |
| Divisional Manager | One division | All modules across the division |
| District Manager | One district | All modules across the district |
| Organization Head | One organization | Its schools, teachers, fees and reports |
| Field Inspector | An organization or area | Inspection reports |
| Accountant | An organization or area | Fees, expenses, attendance, students, reports |
| Teacher | One center | Their center's students, sessions, attendance, fees, tasks |
| Student | Self | Own profile, progress, report card |

Zone scoping is enforced in SQL filters: students/centers are filtered through the
village → upazila → district → division chain.

## Default accounts

- Admin: `admin@gitaloy.com` / `admin123`
- Everyone else gets a random temporary password, shown once, and must choose their own at first sign-in.
- Student login: username = student ID (e.g. `GIT-00001`)

## Core workflows

1. **Setup**: admin builds geography, centers, classes, subjects, years, fee heads, items, users.
2. **Registration**: staff register students (name, guardian, village, center, class).
3. **Weekly rhythm**: teacher opens a session at a center, marks attendance, and collects Friday fees.
4. **Monitoring**: managers watch progress dashboards, fees, and distribution completion.
5. **Reporting**: print attendance sheets, report cards, receipts, distribution reports.

## Technical notes

- Stack: PHP 8, MySQL/MariaDB, prebuilt Tailwind CSS and Lucide icons, all served locally. No Composer.
- **CSRF protection** (added 2026-08-10): `csrfToken()`, `csrfField()`, `validateCsrf()` in
  `includes/auth.php`. Every `method="post"` form emits `<?= csrfField() ?>` as its first
  line; every POST handler validates `$_POST['csrf_token']` before touching anything else
  (as a `throw new RuntimeException(...)` at the top of the existing try/catch where one
  exists, or as an `if`/`else` guard where it doesn't). Follow this pattern for any new form.
- `includes/migrations.php` creates and upgrades the database when `SCHEMA_VERSION` rises. New tables or columns go there and in `database_schema.sql`.
- `includes/i18n.php`: write page text as `t('English')` and add the Bangla to `lang/bn.php`. `num()`, `money()` and `dateText()` give Bangla digits.
- New pages use `includes/ui.php` (`pageStart()`, `handlePost()`, `alerts()`, `UI_*` classes). `requirePermission()` also checks sign-in.
- Layout: `includes/header.php` + `includes/sidebar.php` + `includes/footer.php`.
  The sidebar becomes a drawer with a bottom bar on phones.
- Helpers in `includes/helpers.php` provide the scope filters (`centerScopeSql`, `centerInScope`, `getStudentScopeFilter`).
  Every query and every POST must use them, so nobody reaches another school's data.
- `modules/centers/places.php` drives cascading geography selects.
- Key/value site settings live in the `settings` table (`skey`/`svalue`), read/written via
  `getSettings()` and `saveSetting()` in `includes/helpers.php`. Consumed by Site Settings,
  Frontend Content, the login page, and the dashboard announcement banner.
- Repeatable landing-page content (stats/counters, program/cause cards, gallery photos, update
  posts, testimonials) lives in the `content_blocks` table (`section`, `title`, `subtitle`, `body`,
  `icon`, `image`, `stat_value`, `link_url`, `sort_order`, `is_active`), managed via
  `getContentBlocks()`/`createContentBlock()`/`updateContentBlock()`/`deleteContentBlock()`/
  `toggleContentBlock()`/`moveContentBlock()` in `includes/helpers.php` and the admin UI at
  `modules/content/blocks.php` (`?section=stat|program|gallery|update|testimonial|faq`). This is the
  extension point for adding new landing-page items without a schema change — reuse the `section`
  column rather than adding new tables when a future item is "one more of the same shape."
- `index.php` is a public landing page (the main page of the app) showing the program's
  features and the role descriptions, with Sign in / Create account options. Logged-in
  visitors see a "Go to dashboard" button instead. The hero title/subtitle, hero picture
  (uploaded to `uploads/`), and the notice board are all controlled from the Frontend Content
  module (`hero_title`, `hero_subtitle`, `hero_image`, `notice`, `notice_active`).
- Dark mode: `tools/tailwind.config.js` gives backgrounds, texts and borders their own variables, so pages need no `dark:` classes.
- Offline: `sw.js` keeps the assets and `modules/attendance/offline.php`; `app.js` sends the saved classes to `modules/attendance/sync.php`.
- Files: `includes/spreadsheet.php` (xlsx and csv, both ways), `includes/zip.php`, `modules/backup/` (whole site). A new table is part of the backup by itself.
- Toasts: `window.showToast(message, type)` in `assets/js/app.js` (success/error/info).
- Admin-only modules: `modules/settings/` (site settings) and `modules/content/` (frontend
  content). `modules/account/` (profile + password change) is available to every logged-in user.
- Print documents use `.report-doc`, `.sig-rule`, and `@media print` rules in `tools/app.css`.

## Source documents (in `others/`)

- `30 STUDENTS LIST.pdf`, `gitaloy base.xlsx`, `joypurhatApril25.pptx` — original student lists/presentations
- `daily attendance.xlsx`, `monthly attendence.xlsx` — attendance sheets
- `BRC/Birth Cirtificate_*.pdf`, `Mondir Documents/` — student documents and Mondir legal papers
- `Anukul Chondro 138 dob gita phat.pdf`, `application.jpg` — sample records

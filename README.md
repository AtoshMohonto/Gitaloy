# Gitaloy (গীতালয়)

A PHP and MySQL app for running Gita schools in Bangladesh: schools, organizations, teachers,
students, Friday attendance, Gita verses known by heart, syllabus, income and spending, donors,
instruments, inspections, messages and reports. The pages are in
Bangla first, with English one tap away.

## Who can do what

| Role | Sees | Main work |
|---|---|---|
| Admin | Everything | Setup, organizations, accounts, home page, map |
| Organization Head | Own organization's schools | Schools, teachers, fees, reports |
| Divisional / District Manager | Own area | Supervision and reports |
| Field Inspector | Own organization or area | Visits schools and writes reports |
| Accountant | Own organization or area | Fees, expenses, fund |
| Teacher | Own school, with or without an organization | Students, attendance, verses, syllabus, money of the school |
| Student | Own record | Progress, marks, step-by-step lessons |

The admin can change what each role may do under **Roles & permissions**.

## Folders

```
index.php, privacy.php, terms.php   public pages
robots.php, sitemap.php, llms.php   for search engines and AI search
admin/          setup: map, geography, lists, years, activity log
modules/        one folder per feature; *_db.php files hold its database code
includes/       shared code: sign-in, permissions, layout, translations, database upgrades
config/         database connection
lang/bn.php     Bangla text for every t('English text') in the pages
data/           divisions, districts, upazilas and the map outline
assets/         CSS, JavaScript, fonts, images
uploads/        photos and documents people add (scripts cannot run here)
tools/          source of assets/css/app.css
```

## Run it on your computer

Needs PHP 8.1 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `zlib` and `simplexml`, and MySQL or MariaDB.
Start Apache and MySQL in XAMPP and open the folder in the browser. The database `gitaloy` is
created on the first visit.

First sign-in: `admin@gitaloy.com` / `admin123`. The app asks for a new password straight away.

## Put it on Hostinger

1. In hPanel, create the subdomain and turn on its SSL certificate.
2. Under **Databases**, create a MySQL database and user. Note the name, user and password.
3. Set the PHP version to 8.2 or newer.
4. Upload everything except `.git` into the subdomain's folder. Include the hidden file `.htaccess`.
5. Copy `config/config.sample.php` to `config/config.local.php` and fill in the database details.
6. Open the site. The tables, divisions, districts and upazilas are created on the first visit.
7. Sign in at once with the first password above and choose your own. Until then anyone could use it.
8. Turn on Hostinger's daily backup, or export the database every week.
9. Add the site to Google Search Console and submit `/sitemap.xml`.

**Moving the data from another computer:** on the old site open **Backup** and download the file. On the new
site sign in as admin, open **Backup** and restore it. If the file is larger than the upload limit, put it in
the folder `data/` as `backup.zip` with the File Manager; the page then offers to use it. A restore replaces
everything, also the accounts and passwords.

To update later, upload the new files but keep `config/config.local.php` and `uploads/`.
Database changes run by themselves on the next visit. Take a backup first.

## First steps after signing in

1. **Site settings**: name, WhatsApp number, social media links, admission fee.
2. **Organizations**: add each organization, if there are any.
3. **Gita schools**: add each school with its upazila, village and para.
4. **User accounts**: create the organization heads, inspectors and teachers. The password is shown once.
   People who apply themselves appear on the dashboard; **Approve** also opens their school or organization.
5. The teacher adds students and takes attendance from a phone.

## Good to know

- **Download the app** in the menu installs the site on a phone or computer. It needs HTTPS (or localhost).
- **Attendance without internet** works after the teacher has opened the site once on that phone while online.
  Saved classes are sent when the site is opened again with internet. This also needs HTTPS.
- **Rules and options** (teacher's menu): the teacher writes the rules of the school and switches off what it does not do,
  such as pranami, rice, prasad, tests, weekly results or fees. Everything is on at first.
- **Class days**: a school may have class on several days a week (**Rules and options**). The calendar under **Attendance** shows them;
  tap a date to write attendance, pranami, lesson, prasad and spending of that class, also for an earlier date.
- **Homework and tests**: the teacher gives the work and later ticks who did it. Students see it on their first page.
- **Student ID** (such as `GIT-00012`, or just `12`): type it in the search box at the top to open the profile.
- **Student ranking** shows who is regular and good, and who needs help. A score out of 100: attendance 40, homework 20,
  marks 20, new verses 20.
- **Classes**: choose “Write another class” when a class is not in the list; the school keeps it.
- **Messages** are text only and are deleted after one month. They are not part of backups. People of one
  organization write to each other; the admin can connect others with a group.
- **News to guardians** opens WhatsApp or SMS on the phone with the text ready; the teacher presses send.

## Changing the design or text

- Bangla text: `lang/bn.php`. Keep every `%s`.
- After using new Tailwind classes, rebuild the CSS with Tailwind 3.4:
  `npx tailwindcss@3.4.17 -c tools/tailwind.config.js -i tools/app.css -o assets/css/app.css --minify`

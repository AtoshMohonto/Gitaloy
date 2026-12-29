-- Gitaloy database (MySQL 5.7+ / MariaDB 10.4+).
-- The app applies this file by itself on first run and after an update
-- (see includes/migrations.php). You can also import it by hand in phpMyAdmin.

-- ------------------------------------------------------------------
-- Geography (admin managed)
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS divisions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  name_en VARCHAR(100) DEFAULT NULL,
  code VARCHAR(10) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS districts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  division_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  name_en VARCHAR(100) DEFAULT NULL,
  CONSTRAINT fk_districts_division FOREIGN KEY (division_id) REFERENCES divisions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS upazilas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  district_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  name_en VARCHAR(100) DEFAULT NULL,
  CONSTRAINT fk_upazilas_district FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS villages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  upazila_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  CONSTRAINT fk_villages_upazila FOREIGN KEY (upazila_id) REFERENCES upazilas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Structure
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS academic_years (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  start_date DATE DEFAULT NULL,
  end_date DATE DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- An organization (sangathan) runs many Gita schools.
CREATE TABLE IF NOT EXISTS organizations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  contact_name VARCHAR(100) DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  email VARCHAR(150) DEFAULT NULL,
  address VARCHAR(255) DEFAULT NULL,
  admission_fee DECIMAL(10,2) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  principles TEXT DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- A center is one Gita school.
CREATE TABLE IF NOT EXISTS centers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  organization_id INT DEFAULT NULL,
  village_id INT DEFAULT NULL,
  para VARCHAR(100) DEFAULT NULL,
  description TEXT DEFAULT NULL,
  class_day VARCHAR(100) DEFAULT 'Friday', -- one or more days: Monday,Friday
  class_time VARCHAR(50) DEFAULT NULL,
  admission_fee DECIMAL(10,2) DEFAULT NULL,
  hidden_options VARCHAR(255) DEFAULT NULL,
  rules TEXT DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_centers_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL,
  CONSTRAINT fk_centers_village FOREIGN KEY (village_id) REFERENCES villages(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS classes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  age_min INT DEFAULT NULL,
  age_max INT DEFAULT NULL,
  center_id INT DEFAULT NULL -- a class one school wrote for itself; empty = for everyone
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Users (1 admin, 2 divisional manager, 3 district manager,
-- 4 accountant, 5 teacher, 6 student/guardian, 7 organization head,
-- 8 field inspector)
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(100) DEFAULT NULL,
  email VARCHAR(150) DEFAULT NULL,
  password VARCHAR(255) NOT NULL,
  role_id INT NOT NULL DEFAULT 5,
  phone VARCHAR(30) DEFAULT NULL,
  scope_type ENUM('division','district') DEFAULT NULL,
  scope_id INT DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  center_id INT DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  request_note VARCHAR(500) DEFAULT NULL,
  request_data TEXT DEFAULT NULL,
  chat_open TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  photo VARCHAR(255) DEFAULT NULL,
  KEY idx_users_username (username),
  KEY idx_users_email (email),
  KEY idx_users_org (organization_id),
  KEY idx_users_center (center_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id VARCHAR(50) NOT NULL UNIQUE,
  user_id INT DEFAULT NULL,
  name VARCHAR(100) NOT NULL,
  guardian_name VARCHAR(100) DEFAULT NULL,
  guardian_phone VARCHAR(30) DEFAULT NULL,
  dob DATE DEFAULT NULL,
  gender ENUM('Male','Female') DEFAULT NULL,
  village_id INT DEFAULT NULL,
  para VARCHAR(100) DEFAULT NULL,
  center_id INT NOT NULL,
  class_id INT DEFAULT NULL,
  admission_date DATE DEFAULT NULL,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  photo VARCHAR(255) DEFAULT NULL,
  xp_total INT NOT NULL DEFAULT 0,
  KEY idx_students_center_status (center_id, status),
  CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_students_village FOREIGN KEY (village_id) REFERENCES villages(id) ON DELETE SET NULL,
  CONSTRAINT fk_students_center FOREIGN KEY (center_id) REFERENCES centers(id),
  CONSTRAINT fk_students_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sdocuments_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Class updates (teacher newsfeed with Daily/Weekly/Custom schedule)
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS class_updates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id INT NOT NULL,
  center_id INT DEFAULT NULL,
  class_id INT DEFAULT NULL,
  title VARCHAR(200) NOT NULL,
  body TEXT DEFAULT NULL,
  photo VARCHAR(255) DEFAULT NULL,
  update_type ENUM('Daily','Weekly','Custom') NOT NULL DEFAULT 'Daily',
  custom_label VARCHAR(100) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cupdates_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cupdates_center FOREIGN KEY (center_id) REFERENCES centers(id) ON DELETE SET NULL,
  CONSTRAINT fk_cupdates_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Academics
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS syllabuses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  class_id INT DEFAULT NULL,
  subject_id INT DEFAULT NULL,
  year_id INT DEFAULT NULL,
  title VARCHAR(200) NOT NULL,
  kind VARCHAR(100) DEFAULT NULL,
  description TEXT DEFAULT NULL,
  book VARCHAR(255) DEFAULT NULL,
  homework TEXT DEFAULT NULL,
  method TEXT DEFAULT NULL,
  copied_from INT DEFAULT NULL,
  term VARCHAR(50) DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  center_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_syllabus_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_syllabus_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_syllabus_year FOREIGN KEY (year_id) REFERENCES academic_years(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- How far each school is with a lesson.
CREATE TABLE IF NOT EXISTS syllabus_progress (
  syllabus_id INT NOT NULL,
  center_id INT NOT NULL,
  state ENUM('planned','now','done','skip') NOT NULL DEFAULT 'planned',
  PRIMARY KEY (syllabus_id, center_id),
  CONSTRAINT fk_sprogress_syllabus FOREIGN KEY (syllabus_id) REFERENCES syllabuses(id) ON DELETE CASCADE,
  CONSTRAINT fk_sprogress_center FOREIGN KEY (center_id) REFERENCES centers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Messages between teachers and organizers. A thread with a pair_key ("3-9") is a
-- conversation of two people, any other is a group. Messages live for one month.
CREATE TABLE IF NOT EXISTS chat_threads (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pair_key VARCHAR(30) DEFAULT NULL UNIQUE,
  title VARCHAR(100) DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cthreads_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
  CONSTRAINT fk_cthreads_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_members (
  thread_id INT NOT NULL,
  user_id INT NOT NULL,
  last_read_id INT NOT NULL DEFAULT 0,
  PRIMARY KEY (thread_id, user_id),
  KEY idx_cmembers_user (user_id),
  CONSTRAINT fk_cmembers_thread FOREIGN KEY (thread_id) REFERENCES chat_threads(id) ON DELETE CASCADE,
  CONSTRAINT fk_cmembers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  thread_id INT NOT NULL,
  user_id INT NOT NULL,
  body VARCHAR(1000) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cmessages_thread (thread_id, id),
  KEY idx_cmessages_created (created_at),
  CONSTRAINT fk_cmessages_thread FOREIGN KEY (thread_id) REFERENCES chat_threads(id) ON DELETE CASCADE,
  CONSTRAINT fk_cmessages_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT NOT NULL,
  year_id INT DEFAULT NULL,
  teacher_id INT DEFAULT NULL,
  session_date DATE NOT NULL,
  type ENUM('Friday','Weekly') NOT NULL DEFAULT 'Friday',
  notes TEXT DEFAULT NULL,
  food VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sessions_center_date (center_id, session_date),
  CONSTRAINT fk_sessions_center FOREIGN KEY (center_id) REFERENCES centers(id),
  CONSTRAINT fk_sessions_year FOREIGN KEY (year_id) REFERENCES academic_years(id) ON DELETE SET NULL,
  CONSTRAINT fk_sessions_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  student_id INT NOT NULL,
  status ENUM('Present','Absent') NOT NULL DEFAULT 'Present',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_attendance_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  UNIQUE KEY uq_attendance (session_id, student_id),
    KEY idx_attendance_totals (session_id, student_id, status)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Money
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fee_heads (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  head_id INT DEFAULT NULL,
  year_id INT DEFAULT NULL,
  period_type ENUM('Friday','Monthly','Admission') NOT NULL DEFAULT 'Admission',
  session_id INT DEFAULT NULL,
  month VARCHAR(7) DEFAULT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status ENUM('Paid','Partial','Unpaid') NOT NULL DEFAULT 'Unpaid',
  due_date DATE DEFAULT NULL,
  paid_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fees_year_status (year_id, status),
  CONSTRAINT fk_fees_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_fees_head FOREIGN KEY (head_id) REFERENCES fee_heads(id) ON DELETE SET NULL,
  CONSTRAINT fk_fees_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE SET NULL,
  CONSTRAINT fk_fees_year FOREIGN KEY (year_id) REFERENCES academic_years(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  year_id INT DEFAULT NULL,
  user_id INT DEFAULT NULL,
  category VARCHAR(100) DEFAULT NULL,
  description VARCHAR(255) DEFAULT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  expense_date DATE DEFAULT NULL,
  save_key VARCHAR(80) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_expenses_save (save_key),
  KEY idx_expenses_center_date (center_id, expense_date),
  KEY idx_expenses_org_date (organization_id, expense_date),
  KEY idx_expenses_year (year_id, expense_date),
  CONSTRAINT fk_expenses_center FOREIGN KEY (center_id) REFERENCES centers(id) ON DELETE SET NULL,
  CONSTRAINT fk_expenses_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Voluntary gifts (pranami, rice, other), kept apart from the fees.
CREATE TABLE IF NOT EXISTS offerings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT NOT NULL,
  session_id INT DEFAULT NULL,
  student_id INT DEFAULT NULL,
  donor_name VARCHAR(100) DEFAULT NULL,
  year_id INT DEFAULT NULL,
  kind ENUM('Pranami','Rice','Other') NOT NULL DEFAULT 'Pranami',
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  unit VARCHAR(20) DEFAULT NULL,
  note VARCHAR(255) DEFAULT NULL,
  offered_on DATE NOT NULL,
  added_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_offering_session (session_id, student_id, kind),
  KEY idx_offerings_center_date (center_id, offered_on),
  KEY idx_offerings_year (year_id),
  CONSTRAINT fk_offerings_center FOREIGN KEY (center_id) REFERENCES centers(id),
  CONSTRAINT fk_offerings_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE SET NULL,
  CONSTRAINT fk_offerings_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL,
  CONSTRAINT fk_offerings_user FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- People who give money. A donor is kept either by one school or by one organization.
CREATE TABLE IF NOT EXISTS donors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  address VARCHAR(255) DEFAULT NULL,
  frequency ENUM('Once','Weekly','Monthly','Yearly') NOT NULL DEFAULT 'Once',
  pledge DECIMAL(10,2) DEFAULT NULL,
  note VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_donors_center (center_id, is_active),
  KEY idx_donors_org (organization_id, is_active),
  CONSTRAINT fk_donors_center FOREIGN KEY (center_id) REFERENCES centers(id),
  CONSTRAINT fk_donors_org FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB;

-- Money received by a school (center_id) or an organization (organization_id).
-- Money an organization gives to a school is one row: center_id = the school,
-- from_organization_id = the giver. Both accounts read the same row.
CREATE TABLE IF NOT EXISTS donations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  from_organization_id INT DEFAULT NULL,
  donor_id INT DEFAULT NULL,
  donor_name VARCHAR(150) DEFAULT NULL,
  kind ENUM('Donation','Pranami') NOT NULL DEFAULT 'Donation',
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  method VARCHAR(20) DEFAULT NULL,
  note VARCHAR(255) DEFAULT NULL,
  donated_on DATE NOT NULL,
  year_id INT DEFAULT NULL,
  added_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_donations_center_date (center_id, donated_on),
  KEY idx_donations_org_date (organization_id, donated_on),
  KEY idx_donations_from_date (from_organization_id, donated_on),
  CONSTRAINT fk_donations_center FOREIGN KEY (center_id) REFERENCES centers(id),
  CONSTRAINT fk_donations_org FOREIGN KEY (organization_id) REFERENCES organizations(id),
  CONSTRAINT fk_donations_from FOREIGN KEY (from_organization_id) REFERENCES organizations(id),
  CONSTRAINT fk_donations_donor FOREIGN KEY (donor_id) REFERENCES donors(id) ON DELETE SET NULL,
  CONSTRAINT fk_donations_user FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Musical instruments and other lasting things a school owns.
CREATE TABLE IF NOT EXISTS instruments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  state ENUM('Good','Needs repair','Broken') NOT NULL DEFAULT 'Good',
  received_on DATE DEFAULT NULL,
  price DECIMAL(10,2) DEFAULT NULL,
  source VARCHAR(150) DEFAULT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_instruments_center (center_id),
  CONSTRAINT fk_instruments_center FOREIGN KEY (center_id) REFERENCES centers(id)
) ENGINE=InnoDB;

-- One row for each verse a student knows by heart (chapters 1-18).
CREATE TABLE IF NOT EXISTS student_verses (
  student_id INT NOT NULL,
  chapter TINYINT UNSIGNED NOT NULL,
  verse TINYINT UNSIGNED NOT NULL,
  known_on DATE NOT NULL,
  marked_by INT DEFAULT NULL,
  PRIMARY KEY (student_id, chapter, verse),
  CONSTRAINT fk_sverses_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_sverses_user FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Visits by the field inspector.
CREATE TABLE IF NOT EXISTS inspections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  center_id INT NOT NULL,
  inspector_id INT DEFAULT NULL,
  visited_on DATE NOT NULL,
  students_present INT NOT NULL DEFAULT 0,
  teacher_present TINYINT(1) NOT NULL DEFAULT 1,
  lesson VARCHAR(255) DEFAULT NULL,
  rating TINYINT NOT NULL DEFAULT 3,
  remarks TEXT DEFAULT NULL,
  action_needed VARCHAR(500) DEFAULT NULL,
  status ENUM('Open','Resolved') NOT NULL DEFAULT 'Resolved',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_inspections_center_date (center_id, visited_on),
  CONSTRAINT fk_inspections_center FOREIGN KEY (center_id) REFERENCES centers(id) ON DELETE CASCADE,
  CONSTRAINT fk_inspections_user FOREIGN KEY (inspector_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Performance
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  class_id INT DEFAULT NULL,
  subject_id INT DEFAULT NULL,
  year_id INT DEFAULT NULL,
  teacher_id INT DEFAULT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'Homework',
  title VARCHAR(200) NOT NULL,
  description TEXT DEFAULT NULL,
  due_date DATE DEFAULT NULL,
  total_marks INT NOT NULL DEFAULT 10,
  organization_id INT DEFAULT NULL,
  center_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tasks_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_tasks_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_tasks_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS task_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  student_id INT NOT NULL,
  obtained_marks DECIMAL(5,2) DEFAULT NULL, -- NULL: no marks written, so it does not count
  completed TINYINT(1) NOT NULL DEFAULT 0,
  remarks VARCHAR(255) DEFAULT NULL,
  marked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tresults_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  CONSTRAINT fk_tresults_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  UNIQUE KEY uq_task_student (task_id, student_id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Distribution
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS distribution_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  unit VARCHAR(50) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS distribution_plans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  scope_type ENUM('division','district') DEFAULT NULL,
  scope_id INT DEFAULT NULL,
  organization_id INT DEFAULT NULL,
  item_id INT DEFAULT NULL,
  quantity INT NOT NULL DEFAULT 0,
  year_id INT DEFAULT NULL,
  status ENUM('Planned','In Progress','Completed') NOT NULL DEFAULT 'Planned',
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_dplans_item FOREIGN KEY (item_id) REFERENCES distribution_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_dplans_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS distributions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plan_id INT DEFAULT NULL,
  student_id INT NOT NULL,
  item_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  distributed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  added_by INT DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  CONSTRAINT fk_distributions_plan FOREIGN KEY (plan_id) REFERENCES distribution_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_distributions_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_distributions_item FOREIGN KEY (item_id) REFERENCES distribution_items(id) ON DELETE RESTRICT,
  CONSTRAINT fk_distributions_user FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  skey VARCHAR(50) NOT NULL UNIQUE,
  svalue TEXT DEFAULT NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Step-by-Step Learning ("lc_" = learning center): a concept-first, 5-level
-- progression per chapter (Concept Explorer -> Practice Player -> Skill
-- Builder -> Logic Master -> Exam Challenger), matching the Step-By-Step-
-- Learning-Center project's framework. Reuses the existing classes/subjects
-- tables as its taxonomy instead of a separate one. Prefixed lc_ so this
-- feature stays cleanly separable from the attendance/fee/village schema.
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS lc_chapters (
  id INT AUTO_INCREMENT PRIMARY KEY,
  class_id INT DEFAULT NULL,
  subject_id INT DEFAULT NULL,
  title VARCHAR(200) NOT NULL,
  concept_card_body TEXT DEFAULT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_lc_chapters_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL,
  CONSTRAINT fk_lc_chapters_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
  CONSTRAINT fk_lc_chapters_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lc_levels (
  id INT AUTO_INCREMENT PRIMARY KEY,
  chapter_id INT NOT NULL,
  level_no TINYINT NOT NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  UNIQUE KEY uq_lc_level (chapter_id, level_no),
  CONSTRAINT fk_lc_levels_chapter FOREIGN KEY (chapter_id) REFERENCES lc_chapters(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lc_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  level_id INT NOT NULL,
  question_text TEXT NOT NULL,
  option_a VARCHAR(255) NOT NULL,
  option_b VARCHAR(255) NOT NULL,
  option_c VARCHAR(255) NOT NULL,
  option_d VARCHAR(255) NOT NULL,
  correct_option ENUM('a','b','c','d') NOT NULL,
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_lc_questions_level FOREIGN KEY (level_id) REFERENCES lc_levels(id) ON DELETE CASCADE,
  CONSTRAINT fk_lc_questions_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lc_student_progress (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  level_id INT NOT NULL,
  status ENUM('locked','unlocked','completed') NOT NULL DEFAULT 'locked',
  score INT NOT NULL DEFAULT 0,
  attempts INT NOT NULL DEFAULT 0,
  completed_at DATETIME DEFAULT NULL,
  UNIQUE KEY uq_lc_progress (student_id, level_id),
  CONSTRAINT fk_lc_progress_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_lc_progress_level FOREIGN KEY (level_id) REFERENCES lc_levels(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lc_badges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  icon VARCHAR(50) DEFAULT NULL,
  criteria_type ENUM('concepts_mastered','chapters_finished','total_attempts') NOT NULL,
  criteria_value INT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lc_student_badges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  badge_id INT NOT NULL,
  earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lc_student_badge (student_id, badge_id),
  CONSTRAINT fk_lc_sbadges_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_lc_sbadges_badge FOREIGN KEY (badge_id) REFERENCES lc_badges(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO lc_badges (code, name, description, icon, criteria_type, criteria_value) VALUES
  ('concept_clear', 'Concept Clear', '5 concepts mastered', 'brain', 'concepts_mastered', 5),
  ('level_finisher', 'Level Finisher', 'Completed all 5 levels of a chapter', 'trophy', 'chapters_finished', 1),
  ('never_give_up', 'Never Give Up', '10 attempts across any levels — persistence pays off', 'repeat', 'total_attempts', 10)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

-- ------------------------------------------------------------------
-- Content blocks: generic repeatable items for the landing page
-- (stats/counters, programs/causes, gallery photos, updates, testimonials).
-- Lets the admin add as many items per section as needed without a code change.
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS content_blocks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  section VARCHAR(30) NOT NULL,
  title VARCHAR(200) DEFAULT NULL,
  subtitle VARCHAR(200) DEFAULT NULL,
  body TEXT DEFAULT NULL,
  icon VARCHAR(50) DEFAULT NULL,
  image VARCHAR(255) DEFAULT NULL,
  stat_value VARCHAR(50) DEFAULT NULL,
  link_url VARCHAR(255) DEFAULT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_blocks_section (section, is_active, sort_order)
) ENGINE=InnoDB;

-- Failed sign-ins, used to slow down password guessing.
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  login VARCHAR(150) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempts_login (login, attempted_at),
  KEY idx_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Activity log (site-wide audit trail shown in the admin panel)
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT DEFAULT NULL,
  user_name VARCHAR(100) DEFAULT NULL,
  role_id INT DEFAULT NULL,
  module VARCHAR(50) DEFAULT NULL,
  description VARCHAR(255) NOT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_created (created_at),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------------
-- Roles & permissions (admin can create roles and assign actions)
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE,
  description TEXT DEFAULT NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pkey VARCHAR(100) NOT NULL UNIQUE,
  label VARCHAR(150) NOT NULL,
  pgroup VARCHAR(100) NOT NULL,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id INT NOT NULL,
  permission_id INT NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_role_permissions_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO roles (id, name, slug, description, is_system) VALUES
  (1, 'Admin', 'admin', 'Global access to everything.', 1),
  (2, 'Divisional Manager', 'div_manager', 'All modules across their division.', 1),
  (3, 'District Manager', 'dist_manager', 'All modules across their district.', 1),
  (4, 'Accountant', 'accountant', 'Fees, expenses, attendance, students, reports.', 1),
  (5, 'Teacher', 'teacher', 'Students, sessions, attendance, fees, tasks at their center.', 1),
  (6, 'Student', 'student', 'Own profile, progress, and report card.', 1),
  (7, 'Organization Head', 'org_head', 'Runs every Gita school of one organization.', 1),
  (8, 'Field Inspector', 'inspector', 'Visits schools and writes inspection reports.', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), slug = VALUES(slug), description = VALUES(description);

INSERT INTO permissions (id, pkey, label, pgroup, sort) VALUES
  (1, 'dashboard.view', 'View dashboard', 'Dashboard', 10),
  (2, 'students.view', 'View students', 'Students', 10),
  (3, 'students.manage', 'Add & edit students', 'Students', 20),
  (4, 'students.delete', 'Delete students', 'Students', 30),
  (5, 'attendance.view', 'View sessions & attendance', 'Attendance', 10),
  (6, 'attendance.manage', 'Create sessions & mark attendance', 'Attendance', 20),
  (7, 'fees.view', 'View fees & expenses', 'Fees', 10),
  (8, 'fees.manage', 'Record payments & expenses', 'Fees', 20),
  (9, 'syllabus.view', 'View syllabuses', 'Syllabus', 10),
  (10, 'syllabus.manage', 'Manage syllabuses', 'Syllabus', 20),
  (11, 'tasks.view', 'View tasks & marks', 'Tasks', 10),
  (12, 'tasks.manage', 'Manage tasks & marks', 'Tasks', 20),
  (13, 'progress.view', 'View progress', 'Progress', 10),
  (14, 'distribution.view', 'View distribution plans', 'Distribution', 10),
  (15, 'distribution.manage', 'Manage distribution', 'Distribution', 20),
  (16, 'reports.view', 'View & print reports', 'Reports', 10),
  (17, 'users.manage', 'Manage user accounts', 'Users', 10),
  (18, 'roles.manage', 'Manage roles & permissions', 'Roles & Permissions', 10),
  (19, 'settings.manage', 'Manage site settings', 'Site Settings', 10),
  (20, 'content.manage', 'Manage frontend content', 'Frontend Content', 10),
  (21, 'admin.geography', 'Geography setup', 'Admin Setup', 10),
  (22, 'admin.centers', 'Centers setup', 'Admin Setup', 20),
  (23, 'admin.classes', 'Classes, subjects & years', 'Admin Setup', 30),
  (24, 'admin.fees', 'Fee heads & items', 'Admin Setup', 40),
  (25, 'updates.view', 'View class updates', 'Class Updates', 10),
  (26, 'updates.manage', 'Post class updates', 'Class Updates', 20),
  (27, 'learning.view', 'Browse step-by-step learning', 'Step-by-Step Learning', 10),
  (28, 'learning.manage', 'Author chapters & questions', 'Step-by-Step Learning', 20),
  (29, 'learning.play', 'Play levels & earn XP', 'Step-by-Step Learning', 30),
  (30, 'centers.manage', 'Add & edit Gita schools', 'Schools', 10),
  (31, 'offerings.view', 'View pranami & offerings', 'Offerings', 10),
  (32, 'offerings.manage', 'Record pranami & offerings', 'Offerings', 20),
  (33, 'inspections.view', 'View inspection reports', 'Inspections', 10),
  (34, 'inspections.manage', 'Write inspection reports', 'Inspections', 20),
  (35, 'verses.manage', 'Mark which verses a student knows', 'Progress', 20),
  (36, 'donations.view', 'View income, donors & donations', 'Income & spending', 10),
  (37, 'donations.manage', 'Record donors & donations', 'Income & spending', 20),
  (38, 'instruments.view', 'View instruments', 'Instruments', 10),
  (39, 'instruments.manage', 'Add & edit instruments', 'Instruments', 20),
  (40, 'performance.view', 'View school performance', 'Schools', 20),
  (41, 'messages.send', 'Send news to guardians', 'Messages', 10),
  (42, 'chat.use', 'Write to teachers & organizers', 'Messages', 20)
ON DUPLICATE KEY UPDATE label = VALUES(label), pgroup = VALUES(pgroup), sort = VALUES(sort);

-- Default role permissions are granted once by includes/migrations.php, so
-- changes made on the Roles & Permissions page are never overwritten.

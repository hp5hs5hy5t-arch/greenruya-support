<?php
declare(strict_types=1);

/** Table definitions. Portable between SQLite and MySQL/MariaDB. Times are stored in UTC. */
function schema_statements(): array
{
    $my = db_driver() === 'mysql';
    $pk = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $ts = 'DATETIME';

    return [
"CREATE TABLE IF NOT EXISTS users (
  id $pk,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'employee',
  active TINYINT(1) NOT NULL DEFAULT 1,
  department VARCHAR(120) NULL,
  job_title VARCHAR(120) NULL,
  employee_no VARCHAR(40) NULL,
  phone VARCHAR(40) NULL,
  location VARCHAR(120) NULL,
  company VARCHAR(80) NULL,
  m365_license VARCHAR(120) NULL,
  ms_oid VARCHAR(64) NULL,
  last_login $ts NULL,
  created_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS payment_methods (
  id $pk,
  label VARCHAR(120) NOT NULL,
  kind VARCHAR(20) NOT NULL,
  details VARCHAR(190) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at $ts NOT NULL,
  updated_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS requests (
  id $pk,
  ref VARCHAR(30) NULL,
  requester_id INT NOT NULL,
  kind VARCHAR(20) NOT NULL,
  category VARCHAR(30) NOT NULL,
  title VARCHAR(200) NOT NULL,
  vendor VARCHAR(160) NULL,
  quantity INT NOT NULL DEFAULT 1,
  est_cost DECIMAL(12,2) NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'SAR',
  billing_cycle VARCHAR(20) NOT NULL DEFAULT 'one_time',
  needed_by DATE NULL,
  urgency VARCHAR(10) NOT NULL DEFAULT 'normal',
  justification TEXT NOT NULL,
  link_url VARCHAR(400) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'in_review',
  payment_method_id INT NULL,
  payment_date DATE NULL,
  period_start DATE NULL,
  period_end DATE NULL,
  approved_cost DECIMAL(12,2) NULL,
  created_at $ts NOT NULL,
  updated_at $ts NOT NULL,
  completed_at $ts NULL,
  FOREIGN KEY (requester_id) REFERENCES users(id),
  FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id)
)$tail",

"CREATE TABLE IF NOT EXISTS request_steps (
  id $pk,
  request_id INT NOT NULL,
  seq INT NOT NULL,
  role VARCHAR(20) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'waiting',
  actor_id INT NULL,
  comment TEXT NULL,
  override_note VARCHAR(160) NULL,
  activated_at $ts NULL,
  decided_at $ts NULL,
  UNIQUE (request_id, seq),
  FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  FOREIGN KEY (actor_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS request_comments (
  id $pk,
  request_id INT NOT NULL,
  user_id INT NOT NULL,
  body TEXT NOT NULL,
  created_at $ts NOT NULL,
  FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS devices (
  id $pk,
  user_id INT NULL,
  type VARCHAR(20) NOT NULL,
  make_model VARCHAR(160) NOT NULL,
  serial VARCHAR(120) NULL,
  asset_tag VARCHAR(60) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'assigned',
  os VARCHAR(80) NULL,
  purchase_date DATE NULL,
  warranty_end DATE NULL,
  accessories TEXT NULL,
  notes TEXT NULL,
  request_id INT NULL,
  created_at $ts NOT NULL,
  updated_at $ts NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (request_id) REFERENCES requests(id)
)$tail",

"CREATE TABLE IF NOT EXISTS subscriptions (
  id $pk,
  user_id INT NULL,
  seat_email VARCHAR(190) NULL,
  company VARCHAR(80) NULL,
  name VARCHAR(160) NOT NULL,
  vendor VARCHAR(160) NULL,
  plan VARCHAR(120) NULL,
  seats INT NULL,
  unit_price DECIMAL(12,2) NULL,
  cost DECIMAL(12,2) NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'SAR',
  billing_cycle VARCHAR(20) NOT NULL DEFAULT 'monthly',
  auto_renew TINYINT(1) NOT NULL DEFAULT 1,
  payment_method_id INT NULL,
  start_date DATE NULL,
  renewal_date DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  notes TEXT NULL,
  request_id INT NULL,
  confirmed_by INT NULL,
  confirmed_at $ts NULL,
  created_at $ts NOT NULL,
  updated_at $ts NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id),
  FOREIGN KEY (request_id) REFERENCES requests(id)
)$tail",

"CREATE TABLE IF NOT EXISTS subscription_payments (
  id $pk,
  subscription_id INT NOT NULL,
  due_date DATE NOT NULL,
  amount DECIMAL(12,2) NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'SAR',
  status VARCHAR(20) NOT NULL DEFAULT 'due',
  payment_method_id INT NULL,
  reference VARCHAR(120) NULL,
  invoice_no VARCHAR(80) NULL,
  comment TEXT NULL,
  notified_3d TINYINT(1) NOT NULL DEFAULT 0,
  notified_1d TINYINT(1) NOT NULL DEFAULT 0,
  confirmed_by INT NULL,
  confirmed_at $ts NULL,
  paid_by INT NULL,
  paid_at $ts NULL,
  created_at $ts NOT NULL,
  UNIQUE (subscription_id, due_date),
  FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
  FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id)
)$tail",

"CREATE TABLE IF NOT EXISTS subscription_users (
  subscription_id INT NOT NULL,
  user_id INT NOT NULL,
  PRIMARY KEY (subscription_id, user_id),
  FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS files (
  id $pk,
  kind VARCHAR(20) NOT NULL,
  ref_id INT NULL,
  label VARCHAR(40) NULL,
  orig_name VARCHAR(190) NOT NULL,
  stored_name VARCHAR(80) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  size INT NOT NULL,
  uploaded_by INT NULL,
  created_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS companies (
  id $pk,
  name VARCHAR(80) NOT NULL UNIQUE,
  name_ar VARCHAR(120) NULL,
  domains VARCHAR(400) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS subscription_companies (
  subscription_id INT NOT NULL,
  company VARCHAR(80) NOT NULL,
  PRIMARY KEY (subscription_id, company),
  FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE
)$tail",

"CREATE TABLE IF NOT EXISTS profile_changes (
  id $pk,
  user_id INT NOT NULL,
  field VARCHAR(30) NOT NULL,
  old_value VARCHAR(190) NULL,
  new_value VARCHAR(190) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  decided_by INT NULL,
  decided_at $ts NULL,
  created_at $ts NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) PRIMARY KEY,
  v TEXT NOT NULL,
  updated_by INT NULL,
  updated_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS trash (
  id $pk,
  kind VARCHAR(20) NOT NULL,
  ref_id INT NOT NULL,
  label VARCHAR(220) NOT NULL,
  detail VARCHAR(220) NULL,
  data MEDIUMTEXT NOT NULL,
  deleted_by INT NULL,
  deleted_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS payment_skips (
  subscription_id INT NOT NULL,
  due_date DATE NOT NULL,
  PRIMARY KEY (subscription_id, due_date)
)$tail",

"CREATE TABLE IF NOT EXISTS kv (
  k VARCHAR(60) PRIMARY KEY,
  v VARCHAR(200) NULL
)$tail",

"CREATE TABLE IF NOT EXISTS tickets (
  id $pk,
  ref VARCHAR(30) NULL,
  requester_id INT NOT NULL,
  subject VARCHAR(200) NOT NULL,
  category VARCHAR(30) NOT NULL,
  priority VARCHAR(10) NOT NULL DEFAULT 'normal',
  status VARCHAR(20) NOT NULL DEFAULT 'open',
  description TEXT NOT NULL,
  created_at $ts NOT NULL,
  updated_at $ts NOT NULL,
  closed_at $ts NULL,
  FOREIGN KEY (requester_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS ticket_comments (
  id $pk,
  ticket_id INT NOT NULL,
  user_id INT NOT NULL,
  body TEXT NOT NULL,
  created_at $ts NOT NULL,
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS notifications (
  id $pk,
  user_id INT NOT NULL,
  kind VARCHAR(40) NOT NULL,
  title_en VARCHAR(300) NOT NULL,
  title_ar VARCHAR(300) NOT NULL,
  link VARCHAR(200) NULL,
  read_at $ts NULL,
  created_at $ts NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
)$tail",

"CREATE TABLE IF NOT EXISTS email_log (
  id $pk,
  to_email VARCHAR(190) NOT NULL,
  subject VARCHAR(300) NOT NULL,
  status VARCHAR(20) NOT NULL,
  error VARCHAR(400) NULL,
  created_at $ts NOT NULL
)$tail",

"CREATE TABLE IF NOT EXISTS audit_log (
  id $pk,
  at $ts NOT NULL,
  user_id INT NULL,
  user_email VARCHAR(190) NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NULL,
  entity_id INT NULL,
  detail TEXT NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(200) NULL
)$tail",

"CREATE INDEX idx_req_requester ON requests (requester_id)",
"CREATE INDEX idx_req_status ON requests (status)",
"CREATE INDEX idx_steps_req ON request_steps (request_id)",
"CREATE INDEX idx_dev_user ON devices (user_id)",
"CREATE INDEX idx_sub_user ON subscriptions (user_id)",
"CREATE INDEX idx_pay_due ON subscription_payments (due_date, status)",
"CREATE INDEX idx_audit_user ON audit_log (user_id, at)",
"CREATE INDEX idx_files_ref ON files (kind, ref_id)",
"CREATE INDEX idx_trash_kind ON trash (kind, deleted_at)",
"CREATE INDEX idx_subcomp_company ON subscription_companies (company)",
"CREATE INDEX idx_pchg_user ON profile_changes (user_id, status)",
"CREATE INDEX idx_subusers_user ON subscription_users (user_id)",
"CREATE INDEX idx_tick_requester ON tickets (requester_id)",
"CREATE INDEX idx_notif_user ON notifications (user_id, read_at)",
"CREATE INDEX idx_audit_at ON audit_log (at)",
    ];
}

function install_schema(): void
{
    // Safe to run again: tables use IF NOT EXISTS and a repeated index is ignored.
    foreach (schema_statements() as $sql) {
        try { db()->exec($sql); }
        catch (PDOException $e) {
            if (!str_starts_with($sql, 'CREATE INDEX')) throw $e;
        }
    }
    ensure_column('users', 'company', 'VARCHAR(80) NULL');
    migrate_subscriptions();
    ensure_column('subscriptions', 'seats', 'INT NULL');
    ensure_column('subscriptions', 'unit_price', 'DECIMAL(12,2) NULL');
    ensure_column('subscription_payments', 'invoice_no', 'VARCHAR(80) NULL');
    ensure_column('devices', 'accessories', 'TEXT NULL');
    ensure_column('users', 'preferred_name', 'VARCHAR(80) NULL');
    ensure_column('users', 'deleted_at', 'DATETIME NULL');
    ensure_column('users', 'pin_hash', 'VARCHAR(255) NULL');
    ensure_column('users', 'pin_set_at', 'DATETIME NULL');
    ensure_column('users', 'pin_fails', 'INT NOT NULL DEFAULT 0');
    ensure_column('users', 'pin_locked_until', 'DATETIME NULL');
    seed_companies();
    backfill_user_companies();
}

/** Older installs had subscriptions that always belonged to one employee. Rebuild the table so shared accounts, companies and renewals fit. */
function migrate_subscriptions(): void
{
    $cols = db_driver() === 'sqlite' ? array_column(q('PRAGMA table_info(subscriptions)'), 'name') : array_column(q('SHOW COLUMNS FROM subscriptions'), 'Field');
    if (in_array('seat_email', $cols, true)) return;
    if (db_driver() === 'sqlite') {
        db()->exec('PRAGMA foreign_keys = OFF');
        db()->exec('ALTER TABLE subscriptions RENAME TO subscriptions_old');
        db()->exec('DROP INDEX IF EXISTS idx_sub_user');
        foreach (schema_statements() as $sql) {
            if (str_contains($sql, 'CREATE TABLE IF NOT EXISTS subscriptions (')) db()->exec($sql);
        }
        $keep = array_intersect($cols, array_column(q('PRAGMA table_info(subscriptions)'), 'name'));
        $list = implode(', ', $keep);
        db()->exec("INSERT INTO subscriptions ($list) SELECT $list FROM subscriptions_old");
        db()->exec('DROP TABLE subscriptions_old');
        db()->exec('CREATE INDEX idx_sub_user ON subscriptions (user_id)');
        db()->exec('PRAGMA foreign_keys = ON');
    } else {
        db()->exec('ALTER TABLE subscriptions MODIFY user_id INT NULL');
        ensure_column('subscriptions', 'seat_email', 'VARCHAR(190) NULL');
        ensure_column('subscriptions', 'company', 'VARCHAR(80) NULL');
        ensure_column('subscriptions', 'auto_renew', 'TINYINT(1) NOT NULL DEFAULT 1');
    }
}

function ensure_column(string $table, string $col, string $ddl): void
{
    $have = db_driver() === 'sqlite'
        ? array_column(q("PRAGMA table_info($table)"), 'name')
        : array_column(q("SHOW COLUMNS FROM $table"), 'Field');
    if (!in_array($col, $have, true)) db()->exec("ALTER TABLE $table ADD COLUMN $col $ddl");
}

/** Creates the four fixed staff accounts from config if missing. */
function seed_staff(): void
{
    // Staff emails that were changed in config.php: turn off the old, unused accounts so nobody keeps a staff role by accident.
    $staff = array_map('strtolower', array_keys((array)cfg('staff', [])));
    if ($staff) {
        $in = implode(',', array_fill(0, count($staff), '?'));
        run("UPDATE users SET active = 0 WHERE role <> 'employee' AND last_login IS NULL AND LOWER(email) NOT IN ($in)", $staff);
    }
    foreach ((array)cfg('staff', []) as $email => $s) {
        $email = strtolower($email);
        if (!one('SELECT id FROM users WHERE email = ?', [$email])) {
            insert('users', ['email' => $email, 'name' => $s['name'], 'role' => $s['role'], 'company' => $s['company'] ?? null, 'active' => 1, 'created_at' => now()]);
        }
        // A first PIN for a staff account, as a hash made with `php bin/set-pin.php`. It only fills an empty PIN and never replaces one.
        if (!empty($s['pin_hash']) && is_string($s['pin_hash'])) {
            run('UPDATE users SET pin_hash = ?, pin_set_at = ? WHERE email = ? AND pin_hash IS NULL', [$s['pin_hash'], now(), $email]);
        }
    }
}

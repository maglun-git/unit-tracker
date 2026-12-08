<?php
// ============================================================
// DATABASE UPGRADES
// Brings an existing database up to date with the code.
// The deploy from GitHub runs this on the host after every upload:
//   php migrate.php
// Each step checks first, so running it again changes nothing.
// It only works from the command line, not from a browser.
// ============================================================
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require __DIR__ . '/includes/bootstrap.php';

function column_exists(string $table, string $column): bool
{
    return (bool)q('SELECT 1 FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column])->fetch();
}

function table_exists(string $table): bool
{
    return (bool)q('SELECT 1 FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->fetch();
}

$done = 0;

// October 2026: Register (users.approved) and Forgot password (password_resets).
if (!column_exists('users', 'approved')) {
    q('ALTER TABLE users ADD COLUMN approved TINYINT(1) NOT NULL DEFAULT 1 AFTER password_hash');
    echo "Added users.approved\n"; $done++;
}
if (!table_exists('password_resets')) {
    q('CREATE TABLE password_resets (
         id         INT AUTO_INCREMENT PRIMARY KEY,
         user_id    INT NOT NULL,
         token_hash CHAR(64) NOT NULL UNIQUE,
         expires_at DATETIME NOT NULL,
         created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
         FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    echo "Created table password_resets\n"; $done++;
}

// October 2026: Admin portal (users.is_admin). Magnus becomes the first admin.
if (!column_exists('users', 'is_admin')) {
    q('ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER approved');
    $n = q("UPDATE users SET is_admin = 1 WHERE email = 'magnus.lundegard@gmail.com'")->rowCount();
    echo "Added users.is_admin ($n admin set)\n"; $done++;
}

// October 2026: editable email templates (E-mail page). Filled with the
// texts the tracker already used, so emails look the same until edited.
if (!table_exists('email_templates')) {
    q("CREATE TABLE email_templates (
         code       VARCHAR(50) PRIMARY KEY,
         subject    VARCHAR(255) NOT NULL,
         body       MEDIUMTEXT NOT NULL,
         updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
         updated_by VARCHAR(100) NULL
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "Created table email_templates\n"; $done++;
}
foreach (default_templates() as $code => $t) {
    // INSERT IGNORE skips templates that are already there, so edits are kept.
    $n = q('INSERT IGNORE INTO email_templates (code, subject, body, updated_by) VALUES (?, ?, ?, ?)',
           [$code, $t['subject'], $t['body'], 'Standard text'])->rowCount();
    if ($n) { echo "Added email template: {$t['name']}\n"; $done++; }
}

// Nobody is admin yet? Make the first account (the one made in setup.php) admin.
if (!q('SELECT 1 FROM users WHERE is_admin = 1')->fetch()) {
    $first = q('SELECT id, name, email FROM users ORDER BY id LIMIT 1')->fetch();
    if ($first) {
        q('UPDATE users SET is_admin = 1 WHERE id = ?', [$first['id']]);
        echo "Made the first account admin: {$first['name']} <{$first['email']}>\n"; $done++;
    }
}

// October 2026: Profile page (users.title, users.phone).
if (!column_exists('users', 'title')) {
    q('ALTER TABLE users ADD COLUMN title VARCHAR(100) NULL AFTER email');
    echo "Added users.title\n"; $done++;
}
if (!column_exists('users', 'phone')) {
    q('ALTER TABLE users ADD COLUMN phone VARCHAR(50) NULL AFTER title');
    echo "Added users.phone\n"; $done++;
}

// October 2026: phone and notes for salespeople.
if (!column_exists('salespeople', 'phone')) {
    q('ALTER TABLE salespeople ADD COLUMN phone VARCHAR(50) NULL AFTER email');
    echo "Added salespeople.phone\n"; $done++;
}
if (!column_exists('salespeople', 'notes')) {
    q('ALTER TABLE salespeople ADD COLUMN notes TEXT NULL AFTER region');
    echo "Added salespeople.notes\n"; $done++;
}

// November 2026: part number (P/N) on units, read from label photos.
if (!column_exists('units', 'part_number')) {
    q('ALTER TABLE units ADD COLUMN part_number VARCHAR(30) NULL AFTER serial_number');
    echo "Added units.part_number\n"; $done++;
}

// December 2026: editable list of loan purposes (Demo, POC, Certification, AEC, ...).
// loans.purpose becomes plain text so new purposes can be used.
if (!table_exists('loan_purposes')) {
    q("CREATE TABLE loan_purposes (
         id         INT AUTO_INCREMENT PRIMARY KEY,
         name       VARCHAR(50) NOT NULL UNIQUE,
         sort_order INT NOT NULL DEFAULT 0
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (['Demo', 'POC', 'Certification', 'AEC'] as $i => $name) {
        q('INSERT IGNORE INTO loan_purposes (name, sort_order) VALUES (?, ?)', [$name, $i + 1]);
    }
    echo "Created table loan_purposes (Demo, POC, Certification, AEC)\n"; $done++;
}
$type = q("SELECT DATA_TYPE FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'purpose'")->fetchColumn();
if ($type === 'enum') {
    q("ALTER TABLE loans MODIFY purpose VARCHAR(50) NOT NULL DEFAULT 'Demo'");
    echo "Changed loans.purpose to text\n"; $done++;
}

echo $done ? "Database upgraded ($done change" . ($done === 1 ? '' : 's') . ").\n" : "Database already up to date.\n";

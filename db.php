<?php
// Set Ethiopian Timezone (Africa/Addis_Ababa - EAT UTC+3)
date_default_timezone_set('Africa/Addis_Ababa');

// ============================================
// DATABASE CONFIGURATION
// ============================================
/**
 * db.php - Database connection and shared functions
 */

// Database configuration
defined('DB_HOST') or define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
defined('DB_USER') or define('DB_USER', getenv('DB_USER') ?: 'root');
defined('DB_PASS') or define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');  
defined('DB_NAME') or define('DB_NAME', getenv('DB_NAME') ?: 'atsede_sunday_school'); 
defined('DB_PORT') or define('DB_PORT', getenv('DB_PORT') ? intval(getenv('DB_PORT')) : 3306);
defined('DB_SSL')  or define('DB_SSL', in_array(strtolower(trim((string)getenv('DB_SSL'))), ['1', 'true', 'yes', 'on'], true));

// Debug mode (off by default for security)
defined('APP_DEBUG') or define('APP_DEBUG', getenv('APP_DEBUG') === '1');

// Base URL configuration — fully automatic, works on localhost, IP, and any hosting.
// Auto-detects: scheme (http/https), hostname, and subfolder path.
// Override by setting BASE_URL environment variable (e.g. in .env or hosting panel).
if (!defined('BASE_URL')) {
    if (getenv('BASE_URL')) {
        // Manual override wins (useful for reverse proxies / CDN / hosting panels)
        define('BASE_URL', rtrim(getenv('BASE_URL'), '/') . '/');
    } elseif (isset($_SERVER['HTTP_HOST'])) {
        // Auto-detect scheme (supports direct HTTPS and cloud reverse proxies like Render/Cloudflare)
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                   ((isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) : '') === 'https') ||
                   ((isset($_SERVER['HTTP_X_FORWARDED_SSL']) ? strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) : '') === 'on');
        $scheme = $isHttps ? 'https' : 'http';
        // Auto-detect subfolder: find this file's directory relative to the web root
        $docRoot = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])), '/');
        $appDir  = rtrim(str_replace('\\', '/', realpath(__DIR__)), '/');
        $subPath = '/' . trim(str_replace($docRoot, '', $appDir), '/');
        if ($subPath !== '/') { $subPath .= '/'; }
        define('BASE_URL', $scheme . '://' . $_SERVER['HTTP_HOST'] . $subPath);
    } else {
        // CLI / cron fallback — no HTTP request available
        define('BASE_URL', '/');
    }
}

// OpenSSL configuration fallback for Windows / XAMPP environments
if (!getenv('OPENSSL_CONF') && file_exists('C:/xampp/apache/conf/openssl.cnf')) {
    putenv('OPENSSL_CONF=C:/xampp/apache/conf/openssl.cnf');
}

// Error handling: XAMPP's default php.ini often has display_errors On, which
// would leak file paths, SQL, and stack traces to end users on a live site.
// APP_DEBUG=1 (local dev) keeps full errors visible; otherwise show a single
// friendly Amharic message and log the real error to the PHP error log.
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
    set_exception_handler(function ($e) {
        error_log('Uncaught exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        http_response_code(500);
        echo "እባክዎ እንደገና ይሞክሩ። ችግሩ ከቀጠለ ትምህርት ክፍልን ያነጋግሩ።";
        exit;
    });
    register_shutdown_function(function () {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            error_log('Fatal error: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
            if (!headers_sent()) http_response_code(500);
            echo "እባክዎ እንደገና ይሞክሩ። ችግሩ ከቀጠለ ትምህርት ክፍልን ያነጋግሩ። (Something went wrong - please try again.)";
        }
    });
}

// Create connection
$conn = mysqli_init();
if (!$conn) {
    error_log("mysqli_init failed");
    http_response_code(500);
    die("እባክዎ እንደገና ይሞክሩ። ችግሩ ከቀጠለ ትምህርት ክፍልን ያነጋግሩ።");
}

mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 10);

if (defined('DB_SSL') && DB_SSL) {
    $caPath = getenv('MYSQL_ATTR_SSL_CA') ?: (file_exists('/etc/ssl/certs/ca-certificates.crt') ? '/etc/ssl/certs/ca-certificates.crt' : null);
    if (!$caPath) {
        // Fail closed: never silently downgrade to an unverified TLS connection
        error_log("DB_SSL enabled but no CA bundle found; refusing to connect");
        http_response_code(500);
        die("እባክዎ እንደገና ይሞክሩ። ችግሩ ከቀጠለ ትምህርት ክፍልን ያነጋግሩ።");
    }
    mysqli_ssl_set($conn, NULL, NULL, $caPath, NULL, NULL);
    $connected = @mysqli_real_connect($conn, DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT, NULL, MYSQLI_CLIENT_SSL);
} else {
    $connected = @mysqli_real_connect($conn, DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
}

if (!$connected) {
    error_log("DB connection failed: " . mysqli_connect_error());
    http_response_code(500);
    die(APP_DEBUG ? ("Connection failed: " . mysqli_connect_error()) : "እባክዎ እንደገና ይሞክሩ። ችግሩ ከቀጠለ ትምህርት ክፍልን ያነጋግሩ።");
}

// The codebase is written for classic mysqli false-return semantics
// (if (!$stmt), @dbExecute, graceful degradation). PHP 8.1+ defaults to
// throwing mysqli_sql_exception, which would turn recoverable query
// failures (e.g. TiDB DDL races in the ensure* helpers) into 500s.
mysqli_report(MYSQLI_REPORT_OFF);

mysqli_set_charset($conn, "utf8mb4");
// Keep SQL NOW()/CURDATE() on Ethiopian local time (PHP already uses
// Africa/Addis_Ababa); offset form avoids TiDB named-zone dependence.
@mysqli_query($conn, "SET time_zone = '+03:00'");
@mysqli_query($conn, "SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))");

// Start unified session if not started
if (session_status() === PHP_SESSION_NONE) {
    // Detect HTTPS (direct or via reverse proxy like Render) for the Secure cookie flag
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
              (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) ||
              ((isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) : '') === 'https') ||
              ((isset($_SERVER['HTTP_X_FORWARDED_SSL']) ? strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) : '') === 'on');

    @ini_set('session.gc_maxlifetime', '604800'); // 7 days
    @ini_set('session.cookie_lifetime', '2592000'); // 30 days
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 2592000, // 30 days
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();

    // Session inactivity timeout (extended to 24 hours for hosting stability)
    $maxIdleTime = 86400;
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $maxIdleTime)) {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
        session_start();
    }
    $_SESSION['last_activity'] = time();
}

// Fast Auto-Login from persistent Remember Me token
if (isset($conn)) {
    checkRememberMeCookie($conn);
}

// ============================================
// CSRF PROTECTION FUNCTIONS
// ============================================

function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    if (empty($token)) {
        return false;
    }
    if (!empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) {
        return true;
    }
    if (!empty($_SESSION['csrf_token_prev']) && hash_equals($_SESSION['csrf_token_prev'], $token)) {
        return true;
    }
    return false;
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
}

// ============================================
// PREPARED STATEMENTS HELPER FUNCTIONS
// ============================================

function dbQuery($conn, $sql, $types = "", $params = []) {
    if (empty($params)) {
        // Static-SQL-only path: NEVER pass interpolated user input here.
        // Dynamic values must go through $types/$params (prepared).
        return mysqli_query($conn, $sql);
    }
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return false;
    }
    if (!empty($types) && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
    return $result;
}

function dbFetchAll($conn, $sql, $types = "", $params = []) {
    $result = dbQuery($conn, $sql, $types, $params);
    if (!$result) return [];
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

function dbFetchOne($conn, $sql, $types = "", $params = []) {
    $result = dbQuery($conn, $sql, $types, $params);
    if (!$result || mysqli_num_rows($result) === 0) return null;
    return mysqli_fetch_assoc($result);
}

function dbInsert($conn, $sql, $types = "", $params = []) {
    if (empty($params)) {
        $res = mysqli_query($conn, $sql);
        return $res ? mysqli_insert_id($conn) : false;
    }
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if (!empty($types) && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    $success = mysqli_stmt_execute($stmt);
    $insertId = $success ? mysqli_insert_id($conn) : false;
    mysqli_stmt_close($stmt);
    return $insertId;
}

function dbExecute($conn, $sql, $types = "", $params = []) {
    if (empty($params)) {
        return mysqli_query($conn, $sql);
    }
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if (!empty($types) && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $success;
}

// ============================================
// PASSWORD & AUTHENTICATION FUNCTIONS
// ============================================


// ============================================
// REMEMBER ME / FAST PERSISTENT LOGIN
// ============================================

function createRememberMeToken($conn, $userId, $role = "teacher") {
    $token = bin2hex(random_bytes(32));
    $expires = date("Y-m-d H:i:s", time() + (60 * 86400)); // 60 days
    // Store only the SHA-256 hash: a database leak must not yield usable tokens
    dbExecute($conn, "INSERT INTO auth_tokens (user_id, token, role, expires_at, revoked) VALUES (?, ?, ?, ?, 0)", "isss", [$userId, hash('sha256', $token), $role, $expires]);

    $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["SERVER_PORT"]) && $_SERVER["SERVER_PORT"] == 443)
              || ((isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) ? strtolower($_SERVER["HTTP_X_FORWARDED_PROTO"]) : "") === "https");
    if (!headers_sent()) { setcookie("ats_remember", $token, [
        "expires" => time() + (60 * 86400),
        "path" => "/",
        "domain" => "",
        "secure" => $secure,
        "httponly" => true,
        "samesite" => "Lax"
    ]); }
    return $token;
}

function clearRememberMeCookie($conn) {
    if (!empty($_COOKIE["ats_remember"])) {
        $token = $_COOKIE["ats_remember"];
        dbExecute($conn, "UPDATE auth_tokens SET revoked = 1 WHERE token = ?", "s", [hash('sha256', (string)$token)]);
    }
    if (!headers_sent()) { setcookie("ats_remember", "", time() - 3600, "/"); }
}

function checkRememberMeCookie($conn) {
    if (!empty($_SESSION["user_id"]) || !empty($_SESSION["student_id"])) {
        return; // Already logged in
    }
    if (empty($_COOKIE["ats_remember"])) {
        return; // No cookie
    }
    $token = trim((string)$_COOKIE["ats_remember"]);
    if (strlen($token) < 20) return;

    $row = dbFetchOne($conn, "SELECT user_id, role FROM auth_tokens WHERE token = ? AND revoked = 0 AND expires_at > NOW() LIMIT 1", "s", [hash('sha256', $token)]);
    if ($row && !empty($row["user_id"])) {
        $userId = intval($row["user_id"]);
        $role = $row["role"];
        // Privilege change (anonymous -> logged in): rotate the session id
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        if ($role === "student") {
            $student = dbFetchOne($conn, "SELECT id, name, class_id FROM students WHERE id = ? AND (is_deleted = 0 OR is_deleted IS NULL)", "i", [$userId]);
            if ($student) {
                $_SESSION["student_id"] = (int)$student["id"];
                $_SESSION["student_name"] = trim($student["name"]);
                $_SESSION["student_class_id"] = (int)$student["class_id"];
            }
        } else {
            $user = dbFetchOne($conn, "SELECT id, name, username, role, first_login, dark_mode FROM users WHERE id = ? AND status = 'active'", "i", [$userId]);
            if ($user) {
                $_SESSION["user_id"] = (int)$user["id"];
                $_SESSION["user_name"] = trim($user["name"]);
                $_SESSION["username"] = trim($user["username"]);
                $_SESSION["role"] = $user["role"];
                $_SESSION["first_login"] = $user["first_login"];
                $_SESSION["dark_mode"] = intval($user["dark_mode"] ?? 0);
                if (empty($_SESSION["csrf_token"])) {
                    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                }
            }
        }
    }
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Random one-time initial password for new/reset staff accounts.
 * Unambiguous characters only (no 0/O, 1/l/I) so it can be read aloud or
 * copied from the admin's screen without mistakes. The account is created
 * with first_login = 1, so this password works exactly once: the user must
 * set their own password immediately after signing in.
 */
function generateStudentPin() {
    return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
}

function generateOneTimePassword($length = 8) {
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Live-schema drift guard: a bcrypt hash is 60 characters. If the live
 * column is narrower (legacy schema), MySQL/TiDB silently truncates the
 * hash and the displayed one-time password can never sign in. Widen the
 * column to VARCHAR(255) when needed (self-migrating, runs once).
 */
function ensureHashColumnWidth($conn, $table, $column, $notNull = true) {
    static $done = [];
    $key = $table . '.' . $column;
    if (!empty($done[$key])) return;
    $done[$key] = true;
    $row = dbFetchOne(
        $conn,
        "SELECT CHARACTER_MAXIMUM_LENGTH AS len FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
        "ss",
        [$table, $column]
    );
    $len = ($row && $row['len'] !== null) ? intval($row['len']) : null;
    if ($len !== null && $len < 255) {
        $nullSql = $notNull ? 'NOT NULL' : 'NULL';
        @mysqli_query($conn, "ALTER TABLE `$table` MODIFY `$column` VARCHAR(255) $nullSql");
    }
}

/**
 * Store a user's password and prove it: re-read the stored hash and
 * password_verify() it before reporting success. If verification fails
 * (e.g. a truncated column), widen the column and store again. Callers
 * must only show a one-time password when this returns true, so the
 * password on screen always signs in.
 */
function storeUserPassword($conn, $userId, $plainPassword, $firstLogin = 1) {
    ensureHashColumnWidth($conn, 'users', 'password');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $ok = dbExecute(
            $conn,
            "UPDATE users SET password = ?, first_login = ? WHERE id = ?",
            "sii",
            [hashPassword($plainPassword), intval($firstLogin), intval($userId)]
        );
        if (!$ok) return false;
        $row = dbFetchOne($conn, "SELECT password FROM users WHERE id = ?", "i", [intval($userId)]);
        if ($row && password_verify($plainPassword, (string)$row['password'])) {
            return true;
        }
        // Stored hash does not verify (truncated column): force-widen, retry.
        @mysqli_query($conn, "ALTER TABLE `users` MODIFY `password` VARCHAR(255) NOT NULL");
    }
    return false;
}

/** True when the stored hash for this user verifies against $plainPassword. */
function verifyStoredUserPassword($conn, $userId, $plainPassword) {
    $row = dbFetchOne($conn, "SELECT password FROM users WHERE id = ?", "i", [intval($userId)]);
    return $row && password_verify($plainPassword, (string)$row['password']);
}

/** Same proven-storage guarantee for student PINs (student_logins.pin). */
function storeStudentPin($conn, $studentId, $plainPin, $firstLogin = 1) {
    ensureHashColumnWidth($conn, 'student_logins', 'pin');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $ok = dbExecute(
            $conn,
            "INSERT INTO student_logins (student_id, pin, first_login, login_attempts, locked_until)
             VALUES (?, ?, ?, 0, NULL)
             ON DUPLICATE KEY UPDATE pin = VALUES(pin), first_login = VALUES(first_login), login_attempts = 0, locked_until = NULL",
            "isi",
            [intval($studentId), hashPassword($plainPin), intval($firstLogin)]
        );
        if (!$ok) return false;
        $row = dbFetchOne($conn, "SELECT pin FROM student_logins WHERE student_id = ?", "i", [intval($studentId)]);
        if ($row && password_verify($plainPin, (string)$row['pin'])) {
            return true;
        }
        @mysqli_query($conn, "ALTER TABLE `student_logins` MODIFY `pin` VARCHAR(255) NOT NULL");
    }
    return false;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin() {
    return (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
}

function isTeacher() {
    return (isset($_SESSION['role']) && $_SESSION['role'] === 'teacher');
}

function isAttendanceSubmitter() {
    return (isset($_SESSION['role']) && $_SESSION['role'] === 'attendance_submitter');
}

/**
 * True if the logged-in user is allowed to mark attendance for at least one
 * class this semester: either admin, the attendance_submitter role, or a
 * teacher who teaches Children (Grade 1-6), or has an explicit assignment row
 * in attendance_assignments, or youth write attendance is enabled in settings.
 */
function canMarkAttendance($conn, $userId, $semesterId = null) {
    if (isAdmin()) return true;
    if (isAttendanceSubmitter()) return true;
    $userId = intval($userId);
    if (!$userId) return false;
    
    // Check role in DB if session is not active
    $userRow = dbFetchOne($conn, "SELECT role FROM users WHERE id = ?", "i", [$userId]);
    if (!$userRow) return false;
    if ($userRow['role'] === 'admin' || $userRow['role'] === 'attendance_submitter') return true;
    if ($userRow['role'] !== 'teacher') return false;

    return teacherCanWriteAttendance($conn, $userId, $semesterId);
}

/**
 * Check if a specific user/teacher is permitted to record attendance for a specific class
 */
function canTeacherMarkClassAttendance($conn, $userId, $classId, $semesterId = null) {
    $userId = intval($userId);
    $classId = intval($classId);
    $semesterId = intval($semesterId);
    if (!$userId || !$classId) return false;
    if (isAdmin()) return true;

    // Always check role from DB — works both with and without an active PHP session (token API calls)
    $userRow = dbFetchOne($conn, "SELECT role FROM users WHERE id = ?", "i", [$userId]);
    if (!$userRow) return false;
    $dbRole = $userRow['role'];

    if ($dbRole === 'admin') return true;

    // Check if explicitly assigned in attendance_assignments (works for teacher & attendance_submitter)
    if ($semesterId) {
        $aa = dbFetchOne(
            $conn,
            "SELECT id FROM attendance_assignments WHERE submitter_id = ? AND class_id = ? AND semester_id = ?",
            "iii",
            [$userId, $classId, $semesterId]
        );
        if ($aa) return true;
    } else {
        $aa = dbFetchOne(
            $conn,
            "SELECT id FROM attendance_assignments WHERE submitter_id = ? AND class_id = ?",
            "ii",
            [$userId, $classId]
        );
        if ($aa) return true;
    }

    // Dedicated attendance_submitter role: must be in attendance_assignments (already checked above)
    if ($dbRole === 'attendance_submitter' || isAttendanceSubmitter()) return false;

    // Check teacher assignment in teacher_class
    $tcSql = "SELECT tc.id, g.division_id, g.level_number
              FROM teacher_class tc
              JOIN classes c ON tc.class_id = c.id
              LEFT JOIN grades g ON c.grade_id = g.id
              WHERE tc.teacher_id = ? AND tc.class_id = ?";
    $params = [$userId, $classId];
    $types = "ii";
    if ($semesterId) {
        $tcSql .= " AND tc.semester_id = ?";
        $params[] = $semesterId;
        $types .= "i";
    }
    $tc = dbFetchOne($conn, $tcSql, $types, $params);
    if (!$tc) return false;

    // Children division (division_id = 1 or level <= 6) can always record attendance
    if (intval($tc['division_id']) === 1 || (intval($tc['level_number']) > 0 && intval($tc['level_number']) <= 6)) {
        return true;
    }

    // Youth division can write if admin enabled it
    $setting = dbFetchOne($conn, "SELECT setting_value FROM settings WHERE setting_key = 'youth_can_write_attendance'");
    return ($setting && trim($setting['setting_value']) === '1');
}

function isStudent() {
    return (isset($_SESSION['student_id']) && !empty($_SESSION['student_id']));
}

function requireLogin() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        header("Location: index.php");
        exit();
    }
    enforceFirstLoginChange();
}

/**
 * Force staff accounts still on their first-login (default) password to
 * change it before using any protected page. Directly opening a dashboard
 * URL must not bypass the change. The change/logout pages are exempt.
 */
function enforceFirstLoginChange() {
    $page = basename((string)($_SERVER['PHP_SELF'] ?? ''));
    if (in_array($page, ['change_password.php', 'logout.php'], true)) {
        return;
    }
    if (empty($_SESSION['first_login'])) {
        return;
    }
    // Re-check the DB so a password changed in another session clears the flag
    if (isset($GLOBALS['conn'])) {
        $row = dbFetchOne($GLOBALS['conn'], "SELECT first_login FROM users WHERE id = ?", "i", [intval($_SESSION['user_id'] ?? 0)]);
        if ($row && intval($row['first_login']) === 0) {
            $_SESSION['first_login'] = 0;
            return;
        }
    }
    header("Location: change_password.php");
    exit();
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        // Send logged-in staff to their own dashboard, not the login page
        $role = $_SESSION['role'] ?? '';
        if ($role === 'teacher') {
            header("Location: dashboard_teacher.php");
        } elseif ($role === 'attendance_submitter') {
            header("Location: dashboard_attendance.php");
        } else {
            header("Location: index.php");
        }
        exit();
    }
    enforceFirstLoginChange();
}

function requireTeacher() {
    requireLogin();
    if (!isTeacher() && !isAdmin()) {
        header("Location: index.php");
        exit();
    }
    enforceFirstLoginChange();
}

function requireAttendanceSubmitter() {
    requireLogin();
    if (!isAttendanceSubmitter() && !isAdmin()) {
        header("Location: index.php");
        exit();
    }
    enforceFirstLoginChange();
}

function requireStudent() {
    if (!isStudent()) {
        header("Location: student_login.php");
        exit();
    }
    $page = basename((string)($_SERVER['PHP_SELF'] ?? ''));
    if (!in_array($page, ['student_change_pin.php', 'student_logout.php'], true)
        && !empty($_SESSION['student_first_login'])) {
        header("Location: student_change_pin.php");
        exit();
    }
}

// ============================================
// MARKING SCHEME FUNCTIONS
// ============================================

function getMarkingScheme($conn, $teacher_id, $class_id, $semester_id) {
    $teacher_id = intval($teacher_id);
    $class_id = intval($class_id);
    $semester_id = intval($semester_id);
    
    $row = dbFetchOne(
        $conn, 
        "SELECT * FROM marking_schemes WHERE teacher_id = ? AND class_id = ? AND semester_id = ?",
        "iii", 
        [$teacher_id, $class_id, $semester_id]
    );
    
    if ($row) {
        $row['component1_name'] = getChurchComponentName($row['component1_name'] ?? '', 'የቤት ሥራ');
        $row['component2_name'] = getChurchComponentName($row['component2_name'] ?? '', 'የክፍል ተሳትፎ');
        $row['component3_name'] = getChurchComponentName($row['component3_name'] ?? '', 'የክፍል ክትትል');
        $row['component4_name'] = getChurchComponentName($row['component4_name'] ?? '', 'የአጋማሽ ፈተና');
        $row['component5_name'] = getChurchComponentName($row['component5_name'] ?? '', 'የማጠቃለያ ፈተና');
        return $row;
    }
    
    // Return default church scheme in Amharic
    return [
        'component1_name' => 'የቤት ሥራ',
        'component1_percentage' => 20,
        'component2_name' => 'የክፍል ተሳትፎ',
        'component2_percentage' => 20,
        'component3_name' => 'የክፍል ክትትል',
        'component3_percentage' => 10,
        'component4_name' => 'የአጋማሽ ፈተና',
        'component4_percentage' => 25,
        'component5_name' => 'የማጠቃለያ ፈተና',
        'component5_percentage' => 25
    ];
}

function getChurchComponentName($name, $default = '') {
    $trimmed = trim((string)$name);
    if (empty($trimmed) || $trimmed === '-' || strpos($trimmed, '?') !== false) {
        return $default;
    }
    $map = [
        'assignment' => 'የቤት ሥራ',
        'participation' => 'የክፍል ተሳትፎ',
        'attendance' => 'የክፍል ክትትል',
        'mid exam' => 'የአጋማሽ ፈተና',
        'mid' => 'የአጋማሽ ፈተና',
        'final exam' => 'የማጠቃለያ ፈተና',
        'final' => 'የማጠቃለያ ፈተና',
        'የቤት ስራ (assignment)' => 'የቤት ሥራ',
        'ተሳትፎ (participation)' => 'የክፍል ተሳትፎ',
        'ክትትል (attendance)' => 'የክፍል ክትትል',
        'አጋማሽ ፈተና (mid exam)' => 'የአጋማሽ ፈተና',
        'የማጠቃለያ ፈተና (final exam)' => 'የማጠቃለያ ፈተና',
        'የቤት ስራ' => 'የቤት ሥራ',
        'ተሳትፎ' => 'የክፍል ተሳትፎ',
        'ክትትል' => 'የክፍል ክትትል',
        'አጋማሽ ፈተና' => 'የአጋማሽ ፈተና',
    ];
    $key = mb_strtolower($trimmed, 'UTF-8');
    return $map[$key] ?? $trimmed;
}

function saveMarkingScheme($conn, $teacher_id, $class_id, $semester_id, $data) {
    $teacher_id = intval($teacher_id);
    $class_id = intval($class_id);
    $semester_id = intval($semester_id);
    
    $c1_name = getChurchComponentName(trim($data['c1_name'] ?? 'የቤት ሥራ'), 'የቤት ሥራ');
    $c1_perc = floatval($data['c1_perc'] ?? 0);
    $c2_name = getChurchComponentName(trim($data['c2_name'] ?? 'የክፍል ተሳትፎ'), 'የክፍል ተሳትፎ');
    $c2_perc = floatval($data['c2_perc'] ?? 0);
    $c3_name = getChurchComponentName(trim($data['c3_name'] ?? 'የክፍል ክትትል'), 'የክፍል ክትትል');
    $c3_perc = floatval($data['c3_perc'] ?? 0);
    $c4_name = getChurchComponentName(trim($data['c4_name'] ?? 'የአጋማሽ ፈተና'), 'የአጋማሽ ፈተና');
    $c4_perc = floatval($data['c4_perc'] ?? 0);
    $c5_name = getChurchComponentName(trim($data['c5_name'] ?? 'የማጠቃለያ ፈተና'), 'የማጠቃለያ ፈተና');
    $c5_perc = floatval($data['c5_perc'] ?? 0);
    
    $total = $c1_perc + $c2_perc + $c3_perc + $c4_perc + $c5_perc;
    if (abs($total - 100) > 0.01) {
        return ['success' => false, 'message' => "የውጤት መስፈርቶቹ ድምር በትክክል 100% መሆን አለበት! (አሁን: {$total}%)"];
    }
    
    $stmt = mysqli_prepare($conn, "INSERT INTO marking_schemes 
              (teacher_id, class_id, semester_id, 
               component1_name, component1_percentage,
               component2_name, component2_percentage,
               component3_name, component3_percentage,
               component4_name, component4_percentage,
               component5_name, component5_percentage)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE
              component1_name = VALUES(component1_name),
              component1_percentage = VALUES(component1_percentage),
              component2_name = VALUES(component2_name),
              component2_percentage = VALUES(component2_percentage),
              component3_name = VALUES(component3_name),
              component3_percentage = VALUES(component3_percentage),
              component4_name = VALUES(component4_name),
              component4_percentage = VALUES(component4_percentage),
              component5_name = VALUES(component5_name),
              component5_percentage = VALUES(component5_percentage)");
              
    if (!$stmt) {
        error_log('Query error: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'የመረጃ ቋት ስህተት ተከስቷል!'];
    }
    
    mysqli_stmt_bind_param($stmt, "iiisdsdsdsdsd", 
        $teacher_id, $class_id, $semester_id,
        $c1_name, $c1_perc,
        $c2_name, $c2_perc,
        $c3_name, $c3_perc,
        $c4_name, $c4_perc,
        $c5_name, $c5_perc
    );
    
    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        return ['success' => true, 'message' => 'የውጤት መስፈርቱ በትክክል ተቀምጧል!'];
    }
    
    $err = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);
    return ['success' => false, 'message' => 'ስህተት ተከስቷል፦ ' . $err];
}

// ============================================
// ETHIOPIAN CALENDAR FUNCTIONS
// ============================================

// Unified Ethiopian leap year check
function isEthiopianLeapYear($ethiopianYear) {
    // Ethiopian leap years occur when year % 4 == 3 (e.g., 2011, 2015, 2019)
    return ($ethiopianYear % 4 === 3);
}

function ethiopianToGregorian($ethYear, $ethMonth, $ethDay) {
    $ethYear = intval($ethYear);
    $ethMonth = intval($ethMonth);
    $ethDay = intval($ethDay);
    $gregYear = $ethYear + 7;
    $newYearDay = isEthiopianLeapYear($ethYear - 1) ? 12 : 11;
    $startDate = new DateTime("$gregYear-09-$newYearDay");
    
    $daysOffset = ($ethMonth - 1) * 30 + ($ethDay - 1);
    $startDate->modify("+$daysOffset days");
    return $startDate->format('Y-m-d');
}

function gregorianToEthiopian($gregorianDate = null) {
    if (!$gregorianDate) {
        $gregorianDate = date('Y-m-d');
    }
    $date = new DateTime($gregorianDate);
    $gy = (int)$date->format('Y');
    
    $prevEthLeap = isEthiopianLeapYear($gy - 8);
    $nyDay = $prevEthLeap ? 12 : 11;
    $nyDate = new DateTime("$gy-09-$nyDay");
    
    if ($date >= $nyDate) {
        $ey = $gy - 7;
        $diff = $nyDate->diff($date)->days;
    } else {
        $ey = $gy - 8;
        $prevPrevEthLeap = isEthiopianLeapYear($gy - 9);
        $prevNyDay = $prevPrevEthLeap ? 12 : 11;
        $prevNyDate = new DateTime(($gy - 1) . "-09-$prevNyDay");
        $diff = $prevNyDate->diff($date)->days;
    }
    
    $em = (int)intdiv($diff, 30) + 1;
    $ed = (int)($diff % 30) + 1;
    
    if ($em > 13) {
        $em = 13;
    }
    
    $ethiopianMonths = [
        1 => 'መስከረም', 2 => 'ጥቅምት', 3 => 'ኅዳር', 4 => 'ታኅሣሥ',
        5 => 'ጥር', 6 => 'የካቲት', 7 => 'መጋቢት', 8 => 'ሚያዝያ',
        9 => 'ግንቦት', 10 => 'ሰኔ', 11 => 'ሐምሌ', 12 => 'ነሐሴ', 13 => 'ጳጉሜን'
    ];
    
    $amharicDays = [
        'Sunday' => 'እሑድ', 'Monday' => 'ሰኞ', 'Tuesday' => 'ማክሰኞ',
        'Wednesday' => 'ረቡዕ', 'Thursday' => 'ሐሙስ', 'Friday' => 'ዓርብ', 'Saturday' => 'ቅዳሜ'
    ];
    
    return [
        'year' => (int)$ey,
        'month' => (int)$em,
        'day' => (int)$ed,
        'month_name' => $ethiopianMonths[$em] ?? 'ያልታወቀ',
        'day_of_week' => $date->format('l'),
        'day_of_week_am' => $amharicDays[$date->format('l')] ?? '',
        'formatted' => ($ethiopianMonths[$em] ?? '') . ' ' . $ed . ' ቀን ' . $ey . ' ዓ.ም',
        'full' => ($ethiopianMonths[$em] ?? '') . ' ' . $ed . ' ቀን ' . $ey . ' ዓ.ም'
    ];
}

function getCurrentEthiopianDate() {
    return gregorianToEthiopian(date('Y-m-d'));
}

function getEthiopianDateFromGregorian($gregorian_date) {
    return gregorianToEthiopian($gregorian_date);
}

function convertToEthiopianTime($time24) {
    if (!$time24) return 'N/A';
    $time = date("H:i", strtotime($time24));
    $parts = explode(':', $time);
    $hour = intval($parts[0] ?? 0);
    $minute = $parts[1] ?? '00';
    $ethiopian_hour = $hour % 12;
    if ($ethiopian_hour == 0) $ethiopian_hour = 12;
    $period = ($hour < 12) ? 'ጠዋት' : 'ማታ';
    return $ethiopian_hour . ':' . $minute . ' ' . $period;
}

function getEthiopianDaysInMonth($ethiopianYear, $ethiopianMonth) {
    if ($ethiopianMonth == 13) {
        // Pagume: 6 days in leap year, 5 days otherwise
        return isEthiopianLeapYear($ethiopianYear) ? 6 : 5;
    }
    return 30;
}

function getEthiopianMonthName($monthNumber) {
    $months = [
        1 => 'መስከረም', 2 => 'ጥቅምት', 3 => 'ኅዳር', 4 => 'ታኅሣሥ',
        5 => 'ጥር', 6 => 'የካቲት', 7 => 'መጋቢት', 8 => 'ሚያዝያ',
        9 => 'ግንቦት', 10 => 'ሰኔ', 11 => 'ሐምሌ', 12 => 'ነሐሴ', 13 => 'ጳጉሜን'
    ];
    return $months[$monthNumber] ?? 'ያልታወቀ';
}

// ============================================
// ATTENDANCE FUNCTIONS
// ============================================

/**
 * attendance_days originally had UNIQUE(date_gregorian), which made
 * per-class day overrides impossible (inserting one next to a global row
 * violated the key and, with the DELETE already done, could 500).
 * Migrate once to UNIQUE(date_gregorian, class_id) with class_id 0 =
 * global (all classes). Safe to call repeatedly; DDL failures are
 * swallowed so a TiDB DDL race degrades to the old behaviour, not a 500.
 */
function ensureTeacherClassUniqueKey($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    $exists = dbFetchOne($conn, "SHOW INDEX FROM `teacher_class` WHERE Key_name = 'unique_assignment'");
    if ($exists) return;
    $dup = dbFetchOne($conn, "SELECT COUNT(*) as cnt FROM (SELECT 1 FROM teacher_class GROUP BY teacher_id, class_id, semester_id, subject_id HAVING COUNT(*) > 1) d");
    if (intval($dup['cnt'] ?? 0) === 0) {
        @mysqli_query($conn, "ALTER TABLE `teacher_class` ADD UNIQUE KEY `unique_assignment` (teacher_id, class_id, semester_id, subject_id)");
    }
}

function ensurePerformanceIndexes($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    $wanted = [
        ['marks', 'idx_marks_teacher_sem_class', '(teacher_id, semester_id, class_id)'],
        ['teacher_class', 'idx_tc_class_sem_teacher', '(class_id, semester_id, teacher_id)'],
        ['students', 'idx_students_class_deleted', '(class_id, is_deleted)'],
    ];
    foreach ($wanted as [$table, $index, $cols]) {
        $exists = dbFetchOne($conn, "SHOW INDEX FROM `$table` WHERE Key_name = ?", "s", [$index]);
        if (!$exists) {
            @mysqli_query($conn, "ALTER TABLE `$table` ADD INDEX `$index` $cols");
        }
    }
}

// Effective open/closed state for one class on one date: a per-class row
// overrides the global (class_id 0/NULL) row; no row means open.
function isSchoolDayOpen($conn, $date, $classId) {
    ensureAttendanceDaysKey($conn);
    $row = dbFetchOne(
        $conn,
        "SELECT is_school_day FROM attendance_days WHERE date_gregorian = ? AND (class_id = ? OR class_id IS NULL OR class_id = 0) ORDER BY (class_id = ?) DESC LIMIT 1",
        "sii",
        [$date, intval($classId), intval($classId)]
    );
    return !$row || intval($row['is_school_day']) === 1;
}

// Closed dates in a range for one class, honoring per-class overrides.
function getClosedDatesForClass($conn, $from, $to, $classId) {
    ensureAttendanceDaysKey($conn);
    $rows = dbFetchAll(
        $conn,
        "SELECT date_gregorian, class_id, is_school_day FROM attendance_days WHERE date_gregorian BETWEEN ? AND ? AND (class_id = ? OR class_id IS NULL OR class_id = 0)",
        "ssi",
        [$from, $to, intval($classId)]
    );
    $byDate = [];
    foreach ($rows as $r) {
        $d = $r['date_gregorian'];
        if (!isset($byDate[$d]) || intval($r['class_id']) === intval($classId)) {
            $byDate[$d] = intval($r['is_school_day']);
        }
    }
    $closed = [];
    foreach ($byDate as $d => $open) {
        if ($open === 0) $closed[] = $d;
    }
    return $closed;
}

function ensureAttendanceDaysKey($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    $idx = dbFetchAll($conn, "SHOW INDEX FROM attendance_days WHERE Key_name = 'unique_date'");
    if (empty($idx)) return;
    @dbExecute($conn, "UPDATE attendance_days SET class_id = 0 WHERE class_id IS NULL");
    @dbExecute($conn, "ALTER TABLE attendance_days MODIFY class_id INT NOT NULL DEFAULT 0");
    @dbExecute($conn, "ALTER TABLE attendance_days DROP INDEX unique_date, ADD UNIQUE KEY unique_date_class (date_gregorian, class_id)");
}

function getAttendanceDaysForMonth($conn, $ethiopian_year, $ethiopian_month) {
    ensureAttendanceDaysKey($conn);
    $ethiopian_year = intval($ethiopian_year);
    $ethiopian_month = intval($ethiopian_month);

    $rows = dbFetchAll(
        $conn,
        "SELECT * FROM attendance_days WHERE ethiopian_year = ? AND ethiopian_month = ? ORDER BY date_gregorian, class_id ASC",
        "ii",
        [$ethiopian_year, $ethiopian_month]
    );

    $days = [];
    foreach ($rows as $row) {
        // Global row (class_id 0/NULL) wins the date slot; per-class rows
        // must not silently overwrite it.
        $is_global = empty($row['class_id']);
        if (!isset($days[$row['date_gregorian']]) || $is_global) {
            $days[$row['date_gregorian']] = $row;
        }
    }
    return $days;
}

function markAttendanceDay($conn, $date, $is_school_day, $reason = null, $admin_id = 0) {
    ensureAttendanceDaysKey($conn);
    $gregorian_date = date('Y-m-d', strtotime($date));
    $is_school = $is_school_day ? 1 : 0;
    $admin_id = intval($admin_id);
    
    $eth_date = getEthiopianDateFromGregorian($gregorian_date);
    
    $stmt = mysqli_prepare($conn, "INSERT INTO attendance_days
              (date_gregorian, ethiopian_year, ethiopian_month, ethiopian_day, day_of_week, class_id, is_school_day, reason, created_by)
              VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)
              ON DUPLICATE KEY UPDATE
              is_school_day = VALUES(is_school_day),
              reason = VALUES(reason),
              created_by = VALUES(created_by)");
              
    if (!$stmt) return false;
    
    mysqli_stmt_bind_param(
        $stmt, 
        "siiisisi", 
        $gregorian_date, 
        $eth_date['year'], 
        $eth_date['month'], 
        $eth_date['day'], 
        $eth_date['day_of_week'], 
        $is_school, 
        $reason, 
        $admin_id
    );
    
    $res = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $res;
}

function getStudentAttendance($conn, $student_id, $class_id, $start_date = null, $end_date = null) {
    $student_id = intval($student_id);
    $class_id = intval($class_id);
    
    $query = "SELECT * FROM attendance_records WHERE student_id = ? AND class_id = ?";
    $params = [$student_id, $class_id];
    $types = "ii";
    
    if ($start_date) {
        $query .= " AND attendance_date >= ?";
        $params[] = $start_date;
        $types .= "s";
    }
    if ($end_date) {
        $query .= " AND attendance_date <= ?";
        $params[] = $end_date;
        $types .= "s";
    }
    $query .= " ORDER BY attendance_date DESC";
    
    $rows = dbFetchAll($conn, $query, $types, $params);
    $attendance = [];
    foreach ($rows as $row) {
        $attendance[$row['attendance_date']] = $row;
    }
    return $attendance;
}

function saveAttendance($conn, $student_id, $class_id, $teacher_id, $date, $status, $marked_by) {
    $student_id = intval($student_id);
    $class_id = intval($class_id);
    $teacher_id = intval($teacher_id);
    $marked_by = intval($marked_by);
    $date = date('Y-m-d', strtotime($date));
    $status = in_array(strtolower($status), ['present', 'absent', 'permission', 'late', 'excused']) ? strtolower($status) : 'absent';
    
    $stmt = mysqli_prepare($conn, "INSERT INTO attendance_records 
              (student_id, class_id, teacher_id, attendance_date, status, marked_by, is_deleted)
              VALUES (?, ?, ?, ?, ?, ?, 0)
              ON DUPLICATE KEY UPDATE
              status = VALUES(status),
              marked_by = VALUES(marked_by),
              is_deleted = 0,
              last_updated = CURRENT_TIMESTAMP");
              
    if (!$stmt) return false;
    
    mysqli_stmt_bind_param($stmt, "iiissi", $student_id, $class_id, $teacher_id, $date, $status, $marked_by);
    $res = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $res;
}

function deleteAttendanceRecord($conn, $student_id, $class_id, $date) {
    $student_id = intval($student_id);
    $class_id = intval($class_id);
    $date = date('Y-m-d', strtotime($date));
    return dbExecute(
        $conn,
        "UPDATE attendance_records SET is_deleted = 1, last_updated = NOW() WHERE student_id = ? AND class_id = ? AND attendance_date = ?",
        "iis",
        [$student_id, $class_id, $date]
    );
}

function getNextSchoolDays($conn, $limit = 10) {
    $limit = intval($limit);
    return dbFetchAll(
        $conn,
        "SELECT * FROM attendance_days 
         WHERE date_gregorian >= CURDATE() 
         AND day_of_week IN ('Saturday', 'Sunday')
         AND is_school_day = 1
         ORDER BY date_gregorian ASC 
         LIMIT ?",
        "i",
        [$limit]
    );
}

// ============================================
// SEMESTER & ACADEMIC YEAR FUNCTIONS
// ============================================

function getCurrentSemester($conn) {
    static $cached = null;
    static $loaded = false;
    if (!$loaded) {
        $cached = dbFetchOne($conn, "SELECT * FROM semesters WHERE status = 'active' LIMIT 1");
        $loaded = true;
    }
    return $cached;
}

function getCurrentAcademicYear($conn) {
    return dbFetchOne($conn, "SELECT * FROM academic_years WHERE status = 'active' LIMIT 1");
}

function getTeacherClasses($conn, $teacher_id, $semester_id) {
    $teacher_id = intval($teacher_id);
    $semester_id = intval($semester_id);
    if (!$teacher_id || !$semester_id) return [];
    
    return dbFetchAll(
        $conn,
        "SELECT tc.*, c.name as class_name, c.id as class_id,
                COALESCE(s.name, tc.subject_name, '') as assigned_subject_name,
                s.id as assigned_subject_id,
                COUNT(DISTINCT st.id) as student_count
         FROM teacher_class tc
         JOIN classes c ON tc.class_id = c.id
         LEFT JOIN subjects s ON tc.subject_id = s.id
         LEFT JOIN students st ON c.id = st.class_id AND (st.is_deleted = 0 OR st.is_deleted IS NULL)
         WHERE tc.teacher_id = ? 
         AND tc.semester_id = ?
         GROUP BY c.id, tc.id
         ORDER BY c.name",
        "ii",
        [$teacher_id, $semester_id]
    );
}

// ============================================
// UTILITY FUNCTIONS
// ============================================

function formatMark($mark) {
    if ($mark === null || $mark === '') return '0.0';
    return number_format((float)$mark, 1, '.', '');
}

function getGradeStatus($total) {
    $total = floatval($total);
    if ($total >= 85) return 'እጅግ በጣም ጥሩ';
    if ($total >= 70) return 'ጥሩ';
    if ($total >= 50) return 'አጥጋቢ';
    return 'ማሻሻያ የሚሻ';
}

function getGradeColor($total) {
    $total = floatval($total);
    if ($total >= 85) return '#10B981';
    if ($total >= 70) return '#3B82F6';
    if ($total >= 50) return '#F59E0B';
    return '#EF4444';
}

function sanitize($conn, $data) {
    return mysqli_real_escape_string($conn, trim($data));
}

/**
 * Record an administrative/security-relevant action. Fails silently if the
 * audit_log table doesn't exist yet (migration 004 not applied) so this can
 * be dropped into pages before the migration runs without breaking them.
 */
function auditLog($conn, $action, $entityType = null, $entityId = null, $details = null) {
    $userId = $_SESSION['user_id'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    @dbExecute(
        $conn,
        "INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)",
        "ississ",
        [$userId, $action, $entityType, $entityId, $details, $ip]
    );
}

/**
 * Create a notification, optionally targeted. $targets is an array of
 * associative arrays, each with any of: division_id, grade_id, class_id,
 * user_id. An empty $targets array means "everyone".
 */
function createNotification($conn, $title, $message, $targets = [], $priority = 'normal', $relatedEventId = null, $relatedPage = null) {
    $createdBy = $_SESSION['user_id'] ?? null;
    dbExecute(
        $conn,
        "INSERT INTO notifications (title, message, related_event_id, related_page, priority, created_by) VALUES (?, ?, ?, ?, ?, ?)",
        "ssissi",
        [$title, $message, $relatedEventId, $relatedPage, $priority, $createdBy]
    );
    $notifId = mysqli_insert_id($conn);

    // Normalize targets
    $normTargets = [];
    if (!empty($targets)) {
        if (isset($targets['users']) && is_array($targets['users'])) {
            foreach ($targets['users'] as $uid) {
                $normTargets[] = ['user_id' => intval($uid)];
            }
        } elseif (isset($targets['user_id'])) {
            $normTargets[] = ['user_id' => intval($targets['user_id'])];
        } elseif (isset($targets['class_id'])) {
            $normTargets[] = ['class_id' => intval($targets['class_id'])];
        } elseif (isset($targets['division_id'])) {
            $normTargets[] = ['division_id' => intval($targets['division_id'])];
        } else {
            foreach ($targets as $t) {
                if (is_array($t)) {
                    $normTargets[] = [
                        'division_id' => $t['division_id'] ?? null,
                        'grade_id' => $t['grade_id'] ?? null,
                        'class_id' => $t['class_id'] ?? null,
                        'user_id' => $t['user_id'] ?? null
                    ];
                }
            }
        }
    }

    foreach ($normTargets as $t) {
        dbExecute(
            $conn,
            "INSERT INTO notification_targets (notification_id, division_id, grade_id, class_id, user_id) VALUES (?, ?, ?, ?, ?)",
            "iiiii",
            [$notifId, $t['division_id'] ?? null, $t['grade_id'] ?? null, $t['class_id'] ?? null, $t['user_id'] ?? null]
        );
    }

    // Automatically trigger Web Push to ensure 100% real notification delivery
    $pushFile = __DIR__ . '/services/push/WebPushService.php';
    if (file_exists($pushFile)) {
        require_once $pushFile;
        if (class_exists('WebPushService')) {
            $pushData = [
                'title' => $title,
                'body' => $message,
                'url' => $relatedPage ?: (BASE_URL . 'notifications.php')
            ];
            if (!empty($normTargets)) {
                foreach ($normTargets as $t) {
                    if (!empty($t['user_id'])) {
                        @WebPushService::sendToUser($conn, intval($t['user_id']), $pushData);
                    } else {
                        @WebPushService::sendToTarget($conn, $t, $pushData);
                    }
                }
            } else {
                @WebPushService::sendToTarget($conn, [], $pushData);
            }
        }
    }

    @dbExecute($conn, "UPDATE notifications SET push_sent = 1 WHERE id = ?", "i", [$notifId]);
    return $notifId;
}

/**
 * Notifications relevant to the logged-in user: untargeted (everyone) ones,
 * plus any explicitly targeted at their user id, class(es), grade, or
 * division. Simple resolution - checked against the user's current
 * assignments, not a live "your class changed division" edge case.
 */
function ensureNotificationReadsStudentColumn($conn) {
    static $checked = false;
    if ($checked || !$conn) return;
    $checked = true;
    $chk = @dbFetchOne($conn, "SHOW COLUMNS FROM notification_reads LIKE 'is_student'");
    if (!$chk) {
        @dbExecute($conn, "ALTER TABLE notification_reads ADD COLUMN is_student TINYINT(1) NOT NULL DEFAULT 0");
    }
}

function getNotificationsForUser($conn, $userId, $unreadOnly = false, $limit = 50, $isStudent = false) {
    $limit = (int)$limit;
    $userId = (int)$userId;
    ensureNotificationReadsStudentColumn($conn);
    $isStudentFlag = $isStudent ? 1 : 0;

    // Resolve the caller's role. Students and staff live in separate id
    // namespaces (students.id vs users.id overlap), so a student caller must
    // never be resolved through the users table.
    $userRole = '';
    $studentClassId = null;
    if ($isStudent) {
        $userRole = 'student';
        $student = dbFetchOne($conn, "SELECT class_id FROM students WHERE id = ?", "i", [$userId]);
        $studentClassId = $student['class_id'] ?? null;
    } else {
        $user = dbFetchOne($conn, "SELECT role FROM users WHERE id = ?", "i", [$userId]);
        $userRole = $user['role'] ?? '';
        if (empty($userRole)) {
            // Unknown staff id: fall back to untargeted notices only
            $userRole = 'unknown';
        }
    }

    $sql = "SELECT DISTINCT n.*, (r.id IS NOT NULL) AS is_read
            FROM notifications n
            LEFT JOIN notification_reads r ON r.notification_id = n.id AND r.user_id = ? AND r.is_student = ?
            LEFT JOIN notification_targets t ON t.notification_id = n.id
            WHERE (
                t.id IS NULL";

    $params = [$userId, $isStudentFlag];

    if (!$isStudent) {
        $sql .= "
                OR t.user_id = ?";
        $params[] = $userId;
    }

    // Add role-specific class lookups
    if ($userRole === 'teacher') {
        $sql .= " OR t.class_id IN (SELECT class_id FROM teacher_class WHERE teacher_id = ?)";
        $params[] = $userId;
    } elseif ($userRole === 'attendance_submitter') {
        $sql .= " OR t.class_id IN (SELECT class_id FROM attendance_assignments WHERE submitter_id = ?)";
        $params[] = $userId;
    } elseif ($userRole === 'student') {
        if ($studentClassId !== null) {
            $sql .= " OR t.class_id = ?";
            $params[] = (int)$studentClassId;
        }
    }
    
    $sql .= ")";
    
    if ($unreadOnly) $sql .= " AND r.id IS NULL";
    $sql .= " ORDER BY n.created_at DESC LIMIT $limit";
    
    return dbFetchAll($conn, $sql, str_repeat('i', count($params)), $params);
}

function markNotificationRead($conn, $notificationId, $userId, $isStudent = false) {
    ensureNotificationReadsStudentColumn($conn);
    $isStudentFlag = $isStudent ? 1 : 0;
    $existing = dbFetchOne(
        $conn,
        "SELECT id FROM notification_reads WHERE notification_id = ? AND user_id = ? AND is_student = ?",
        "iii",
        [$notificationId, $userId, $isStudentFlag]
    );
    if ($existing) {
        return dbExecute($conn, "UPDATE notification_reads SET read_at = NOW() WHERE id = ?", "i", [intval($existing['id'])]);
    }
    return dbExecute(
        $conn,
        "INSERT INTO notification_reads (notification_id, user_id, is_student) VALUES (?, ?, ?)",
        "iii",
        [$notificationId, $userId, $isStudentFlag]
    );
}

function getUnreadNotificationCount($conn, $userId, $isStudent = false) {
    $rows = getNotificationsForUser($conn, $userId, true, 200, $isStudent);
    return count($rows);
}

/**
 * Generates or retrieves a valid 30-day offline token for IndexedDB client storage
 */
function getOrCreateOfflineToken($conn, $userId, $role) {
    $userId = intval($userId);
    if (!$userId) return null;

    // Tokens are stored hashed, so an existing raw token can never be
    // re-issued: revoke older ones and mint a fresh token each time.
    dbExecute($conn, "UPDATE auth_tokens SET revoked = 1 WHERE user_id = ? AND role = ? AND revoked = 0", "is", [$userId, $role]);

    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));
    $ok = dbExecute(
        $conn,
        "INSERT INTO auth_tokens (user_id, token, role, expires_at) VALUES (?, ?, ?, ?)",
        "isss",
        [$userId, hash('sha256', $token), $role, $expiresAt]
    );
    return $ok ? $token : null;
}

/**
 * Get all subjects
 */
function getSubjects($conn = null) {
    if (!$conn) $conn = $GLOBALS['conn'];
    return dbFetchAll($conn, "SELECT * FROM subjects ORDER BY sort_order, name");
}

/**
 * Check if a teacher can create/edit lesson plans
 * Children teachers (Grade 1-6) can create plans.
 * Youth teachers (Grade 7-12) can only create plans if enabled in admin settings or overridden.
 */
function teacherCanCreatePlan($conn, $teacherId, $semesterId = null) {
    $teacherId = intval($teacherId);
    if (!$teacherId) return false;
    
    // Check if teacher teaches any Children class (grades 1-6, division_id = 1)
    $hasChildren = dbFetchOne(
        $conn,
        "SELECT COUNT(*) as cnt FROM teacher_class tc
         JOIN classes c ON tc.class_id = c.id
         JOIN grades g ON c.grade_id = g.id
         WHERE tc.teacher_id = ? AND g.division_id = 1",
        "i",
        [$teacherId]
    );
    if ($hasChildren && intval($hasChildren['cnt']) > 0) {
        return true;
    }
    
    // If only youth classes: check global setting
    $setting = dbFetchOne($conn, "SELECT setting_value FROM settings WHERE setting_key = 'youth_can_create_plans'");
    $youthAllowed = ($setting && trim($setting['setting_value']) === '1');
    if ($youthAllowed) return true;
    
    // Per-teacher check override
    $override = dbFetchOne($conn, "SELECT setting_value FROM settings WHERE setting_key = CONCAT('teacher_can_plan_', ?)", "i", [$teacherId]);
    if ($override && trim($override['setting_value']) === '1') {
        return true;
    }
    
    return false;
}

/**
 * Check if a teacher can take/write attendance
 * Children teachers (Grade 1-6) can write attendance.
 * Youth teachers only view submitted attendance unless enabled in admin settings.
 */
function teacherCanWriteAttendance($conn, $teacherId, $semesterId = null) {
    $teacherId = intval($teacherId);
    if (!$teacherId) return false;
    
    if (isAdmin() || isAttendanceSubmitter()) return true;
    
    if ($semesterId) {
        $assigned = dbFetchOne(
            $conn,
            "SELECT COUNT(*) as cnt FROM attendance_assignments WHERE submitter_id = ? AND semester_id = ?",
            "ii",
            [$teacherId, $semesterId]
        );
        if ($assigned && intval($assigned['cnt']) > 0) return true;
    }
    
    $tcSql = "SELECT COUNT(*) as cnt FROM teacher_class tc
              JOIN classes c ON tc.class_id = c.id
              LEFT JOIN grades g ON c.grade_id = g.id
              WHERE tc.teacher_id = ? AND (g.division_id = 1 OR (g.level_number > 0 AND g.level_number <= 6))";
    $params = [$teacherId];
    $types = "i";
    if ($semesterId) {
        $tcSql .= " AND tc.semester_id = ?";
        $params[] = $semesterId;
        $types .= "i";
    }
    $hasChildren = dbFetchOne($conn, $tcSql, $types, $params);
    if ($hasChildren && intval($hasChildren['cnt']) > 0) {
        return true;
    }
    
    $setting = dbFetchOne($conn, "SELECT setting_value FROM settings WHERE setting_key = 'youth_can_write_attendance'");
    return ($setting && trim($setting['setting_value']) === '1');
}

/**
 * Seed official 2019 Academic Calendar from PDF
 */
function seedOfficialCalendar2019($conn = null) {
    if (!$conn) $conn = $GLOBALS['conn'];
    $events = [
        [
            'title' => 'የተማሪዎች ምዝገባ ጊዜ',
            'desc' => 'የምዝገባ ጊዜ ከጳጉሜ 1/2018 ዓ.ም - ጥቅምት 1/2019 ዓ.ም ብቻ ይሆናል፡፡',
            'type' => 'announcement', 'priority' => 'normal',
            'ey' => 2019, 'em' => 1, 'ed' => 1
        ],
        [
            'title' => 'የትምህርት መጀመሪያ ቀን እና አጠቃላይ ገለጻ',
            'desc' => 'ለተመዘገቡ ተማሪዎች አጠቃላይ የትምህርት ካላንደርን እና የትምህርቱን ሥርዓት በተመለከተ ገለጻ የሚሰጥበት እና ትምህርት የሚጀመርበት ቀን፡፡',
            'type' => 'teaching', 'priority' => 'normal',
            'ey' => 2019, 'em' => 1, 'ed' => 24
        ],
        [
            'title' => 'የመጀመሪያ የክፍል ምዘና (Mid Exam - 20%)',
            'desc' => 'የመጀመሪያ የክፍል ምዘና ከ20% ህዳር 26-27/2019 ዓ.ም (ሳምንት ፬ ቅዳሜ እና እሁድ)፡፡',
            'type' => 'exam', 'priority' => 'high',
            'ey' => 2019, 'em' => 3, 'ed' => 26
        ],
        [
            'title' => 'የ1ኛ መንፈቀ ዓመት የትምህርት ማጠናቀቂያ ቀን',
            'desc' => 'የመጀመሪያ መንፈቅ ዓመት የትምህርት ማጠናቀቂያ ጊዜ የካቲት 13-14/2019 ዓ.ም ይሆናል፡፡',
            'type' => 'important', 'priority' => 'high',
            'ey' => 2019, 'em' => 6, 'ed' => 13
        ],
        [
            'title' => 'የ1ኛ መንፈቀ ዓመት ማጠቃለያ ምዘና (Final Exam - 30%)',
            'desc' => 'የመጀመሪያ መንፈቅ ዓመት ማጠቃለያ ምዘና ከ30% የሚሰጥበት ጊዜ የካቲት 20-21/2019 ዓ.ም ይሆናል፡፡',
            'type' => 'exam', 'priority' => 'high',
            'ey' => 2019, 'em' => 6, 'ed' => 20
        ],
        [
            'title' => 'የፈተና ወረቀት እና ከ100% ውጤት ማሳወቂያ ቀን',
            'desc' => 'ለተማሪዎች የፈተና ወረቀት እና ከ100% ውጤት የሚሰጥበት ቀን የካቲት 27-28/2019 ዓ.ም፡፡',
            'type' => 'assessment', 'priority' => 'high',
            'ey' => 2019, 'em' => 6, 'ed' => 27
        ],
        [
            'title' => 'የውጤት ማስተላለፊያ ወረቀት ማስረከቢያ የመጨረሻ ቀን',
            'desc' => 'መምህራን የመጀመሪያ መንፈቅ ዓመት ከ100% ውጤት ለተማሪዎች አሳይተው አጠናቀው በውጤት ማስተላለፊያ ወረቀት እስከ መጋቢት 4 እና 5/2019 ዓ.ም ገቢ ማድረግ ይጠበቅባቸዋል፡፡',
            'type' => 'important', 'priority' => 'high',
            'ey' => 2019, 'em' => 7, 'ed' => 4
        ]
    ];
    
    // created_by must reference a real user (FK): use the signed-in admin,
    // else the first active admin account.
    $creator_id = intval($_SESSION['user_id'] ?? 0);
    if (!$creator_id) {
        $adm = dbFetchOne($conn, "SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id LIMIT 1");
        $creator_id = $adm ? intval($adm['id']) : 0;
    }
    if (!$creator_id) return 0;

    $inserted = 0;
    foreach ($events as $ev) {
        $chk = dbFetchOne($conn, "SELECT id FROM calendar_events WHERE title = ? AND ethiopian_year = ? AND is_deleted = 0", "si", [$ev['title'], $ev['ey']]);
        if (!$chk) {
            $gdate = ethiopianToGregorian($ev['ey'], $ev['em'], $ev['ed']);
            $ok = dbExecute(
                $conn,
                "INSERT INTO calendar_events (title, description, event_type, event_date, ethiopian_year, ethiopian_month, ethiopian_day, priority, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                "ssssiiisi",
                [$ev['title'], $ev['desc'], $ev['type'], $gdate, $ev['ey'], $ev['em'], $ev['ed'], $ev['priority'], $creator_id]
            );
            if ($ok) $inserted++;
        }
    }
    return $inserted;
}

// ============================================
// PER-ACCOUNT DARK MODE FUNCTIONS (ETHIOPIAN DAY/NIGHT AWARE)
// ============================================

function getEthiopianCurrentHour() {
    $dt = new DateTime('now', new DateTimeZone('Africa/Addis_Ababa'));
    return (int)$dt->format('H');
}

function isEthiopianNightTime() {
    $hour = getEthiopianCurrentHour();
    // Night is from 18:00 (6:00 PM) to 06:00 (6:00 AM) Ethiopian time
    return ($hour >= 18 || $hour < 6);
}

function getUserDarkMode($conn, $userId, $isStudent = false) {
    $userId = intval($userId);
    if (!$userId) return 0;
    if ($isStudent) {
        $row = dbFetchOne($conn, "SELECT dark_mode FROM student_logins WHERE student_id = ?", "i", [$userId]);
    } else {
        $row = dbFetchOne($conn, "SELECT dark_mode FROM users WHERE id = ?", "i", [$userId]);
    }
    return intval($row['dark_mode'] ?? 0);
}

function resolveUserDarkMode($conn, $userId, $isStudent = false) {
    $raw = getUserDarkMode($conn, $userId, $isStudent);
    // 1 = Manual Dark
    if ($raw === 1) return 1;
    // 2 = Manual Light
    if ($raw === 2) return 0;
    // 0 = Auto by Ethiopian Time (Night = 1, Day = 0)
    return isEthiopianNightTime() ? 1 : 0;
}

function setUserDarkMode($conn, $userId, $mode, $isStudent = false) {
    $userId = intval($userId);
    if (!$userId) return false;
    $val = intval($mode); // 0 = Auto, 1 = Dark, 2 = Light
    if ($isStudent) {
        dbExecute($conn, "UPDATE student_logins SET dark_mode = ? WHERE student_id = ?", "ii", [$val, $userId]);
    } else {
        dbExecute($conn, "UPDATE users SET dark_mode = ? WHERE id = ?", "ii", [$val, $userId]);
    }
    $_SESSION['dark_mode_preference'] = $val;
    $_SESSION['dark_mode'] = $val;
    return true;
}

// ============================================
// AUTOMATED CHURCH FEAST & SUNDAY TEACHER ALERTS
// ============================================

function ensureNotificationPushColumn($conn) {
    static $checked = false;
    if ($checked || !$conn) return;
    $checked = true;
    $chk = @dbFetchOne($conn, "SHOW COLUMNS FROM notifications LIKE 'push_sent'");
    if (!$chk) {
        @dbExecute($conn, "ALTER TABLE notifications ADD COLUMN push_sent TINYINT(1) NOT NULL DEFAULT 0");
    }
}

function checkAutomatedSchoolAlerts($conn) {
    ensureNotificationPushColumn($conn);
    if (!$conn) return false;

    // 1. Church Feast Day Greetings (Days: 3, 16, 21, 23, 26, 27)
    $today_eth = getCurrentEthiopianDate();
    $ey = intval($today_eth['year']);
    $em = intval($today_eth['month']);
    $ed = intval($today_eth['day']);

    $special_feasts = [
        3  => 'ቅዱስ ሩፋኤል',
        16 => 'ኪዳነ ምሕረት',
        21 => 'እመቤታችን ቅድስት ድንግል ማርያም',
        23 => 'ቅዱስ ጊዮርጊስ',
        26 => 'አቡነ ሐብተ ማርያም',
        27 => 'መድኃኔዓለም'
    ];

    if (isset($special_feasts[$ed])) {
        $feastName = $special_feasts[$ed];
        $marker = "feast_greeting:{$ey}:{$em}:{$ed}";
        $chk = dbFetchOne($conn, "SELECT id FROM notifications WHERE related_page = ?", "s", [$marker]);
        if (!$chk) {
            $title = "⛪ የዕለቱ በዓል ማሳሰቢያ";
            $message = "እንኳን አደረሳችሁ ለ{$feastName} ዕለት! — አጸደ ትጉሃን ሰንበት ትምህርት ቤት";
            createNotification($conn, $title, $message, [], 'normal', null, $marker);
        }
    }

    // 2. Sunday 04:50 (10:50 AM) Children's Teacher Notification
    $dt = new DateTime('now', new DateTimeZone('Africa/Addis_Ababa'));
    $dow = intval($dt->format('w')); // 0 = Sunday
    $hour = intval($dt->format('H'));
    $min = intval($dt->format('i'));

    if ($dow === 0) {
        // Ethiopian 05:00 is 11:00 AM. 10 minutes before is 10:50 AM.
        $timeMinutes = $hour * 60 + $min;
        $alertStart = 10 * 60 + 50; // 10:50 AM
        $alertEnd = 12 * 60;        // 12:00 PM

        if ($timeMinutes >= $alertStart && $timeMinutes <= $alertEnd) {
            $todayGreg = $dt->format('Y-m-d');
            $marker = "children_teacher_sunday_alert:{$todayGreg}";
            $chk = dbFetchOne($conn, "SELECT id FROM notifications WHERE related_page = ?", "s", [$marker]);
            if (!$chk) {
                // Find all teachers teaching children classes (Division 1 / Grades 1-6)
                $tRows = dbFetchAll(
                    $conn,
                    "SELECT DISTINCT tc.teacher_id 
                     FROM teacher_class tc 
                     JOIN classes c ON tc.class_id = c.id 
                     LEFT JOIN grades g ON c.grade_id = g.id 
                     WHERE g.division_id = 1 OR c.name LIKE '%ህፃናት%' OR c.description LIKE '%ህፃናት%'"
                );
                $teacherIds = array_column($tRows, 'teacher_id');
                if (!empty($teacherIds)) {
                    $title = "⏰ የህፃናት ክፍል መምህራን ማስታወሻ";
                    $message = "ልጆችዎ እየጠበቁዎት ነው ቤተክርስቲያን ይገኙ! (ትምህርት 05:00 ይጀምራል)";
                    createNotification($conn, $title, $message, ['users' => $teacherIds], 'high', null, $marker);
                }
            }
        }
    }
    return true;
}

function ensureExamTablesExist($conn) {
    static $checked = false;
    if ($checked) return true;
    $checked = true;

    $sql1 = "CREATE TABLE IF NOT EXISTS `exams` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `teacher_id` INT NOT NULL,
        `class_id` INT NOT NULL,
        `subject_name` VARCHAR(150) NOT NULL,
        `semester_id` INT NOT NULL,
        `ethiopian_year` INT NOT NULL DEFAULT 2018,
        `exam_type` VARCHAR(50) NOT NULL DEFAULT 'mid',
        `title` VARCHAR(255) NOT NULL,
        `instructions` TEXT NULL,
        `total_marks` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
        `duration_minutes` INT NOT NULL DEFAULT 60,
        `status` ENUM('draft', 'submitted', 'approved', 'revision_requested') NOT NULL DEFAULT 'draft',
        `admin_feedback` TEXT NULL,
        `reviewed_by` INT NULL,
        `reviewed_at` DATETIME NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX (`teacher_id`),
        INDEX (`class_id`),
        INDEX (`semester_id`),
        INDEX (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    $sql2 = "CREATE TABLE IF NOT EXISTS `exam_questions` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `exam_id` INT NOT NULL,
        `section_title` VARCHAR(150) NULL,
        `question_type` ENUM('choice', 'true_false', 'matching', 'workout', 'blank') NOT NULL DEFAULT 'choice',
        `question_text` TEXT NOT NULL,
        `options_json` LONGTEXT NULL,
        `correct_answer` TEXT NULL,
        `marks` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
        `order_num` INT NOT NULL DEFAULT 1,
        `blank_lines` INT NOT NULL DEFAULT 3,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`exam_id`),
        INDEX (`order_num`),
        CONSTRAINT `fk_exam_questions_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    @mysqli_query($conn, $sql1);
    @mysqli_query($conn, $sql2);
    return true;
}

?>
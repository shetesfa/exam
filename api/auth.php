<?php
/**
 * POST api/auth.php
 * Staff (admin/teacher/attendance_submitter):
 *   { "username": "...", "password": "..." }
 * Student:
 *   { "student_name": "...", "pin": "...", "is_student": true }
 *   OR { "student_id": 12, "pin": "...", "is_student": true }
 *
 * Returns a 30-day bearer token for offline operation and IndexedDB caching.
 */
require_once __DIR__ . '/api_common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('POST required', 405);
}

$body = read_json_body();
$token = bin2hex(random_bytes(32));
$expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));

if (!empty($body['is_student'])) {
    // ---- Student login ----
    $name = trim($body['student_name'] ?? '');
    $studentId = intval($body['student_id'] ?? 0);
    $pin = trim($body['pin'] ?? '');

    if (($name === '' && $studentId === 0) || $pin === '') {
        json_error('Student name/ID and PIN required', 400);
    }

    $student = null;
    if ($studentId > 0) {
        $student = dbFetchOne(
            $conn,
            "SELECT s.*, sl.pin AS hashed_pin, sl.locked_until, sl.login_attempts FROM students s
             LEFT JOIN student_logins sl ON s.id = sl.student_id
             WHERE s.id = ? AND s.student_portal_enabled = 1 AND (s.is_deleted = 0 OR s.is_deleted IS NULL) LIMIT 1",
            "i",
            [$studentId]
        );
    } else {
        $student = dbFetchOne(
            $conn,
            "SELECT s.*, sl.pin AS hashed_pin, sl.locked_until, sl.login_attempts FROM students s
             LEFT JOIN student_logins sl ON s.id = sl.student_id
             WHERE s.name = ? AND s.student_portal_enabled = 1 AND (s.is_deleted = 0 OR s.is_deleted IS NULL) LIMIT 1",
            "s",
            [$name]
        );
    }

    if (!$student || empty($student['hashed_pin'])) {
        json_error('የተሳሳተ የተማሪ ስም ወይም ፒን ቁጥር!', 401);
    }

    // Lockout check BEFORE PIN verification (PINs are short; brute-force must be limited)
    if (!empty($student['locked_until']) && strtotime($student['locked_until']) > time()) {
        json_error('አካውንትዎ ለጊዜው ተቆልፏል! እባክዎ ጥቂት ቆይተው እንደገና ይሞክሩ።', 403);
    }

    if (!password_verify($pin, $student['hashed_pin'])) {
        $attempts = intval($student['login_attempts'] ?? 0) + 1;
        if ($attempts >= 5) {
            $lock_time = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            dbExecute($conn, "UPDATE student_logins SET login_attempts = ?, locked_until = ? WHERE student_id = ?", "isi", [$attempts, $lock_time, $student['id']]);
            json_error('በጣም ብዙ ሙከራ! አካውንትዎ ለ15 ደቂቃ ተቆልፏል።', 403);
        }
        dbExecute($conn, "UPDATE student_logins SET login_attempts = ? WHERE student_id = ?", "ii", [$attempts, $student['id']]);
        json_error('የተሳሳተ የተማሪ ስም ወይም ፒን ቁጥር!', 401);
    }

    dbExecute($conn, "UPDATE student_logins SET login_attempts = 0, locked_until = NULL WHERE student_id = ?", "i", [$student['id']]);

    // Save token
    dbExecute(
        $conn,
        "INSERT INTO auth_tokens (user_id, token, role, expires_at) VALUES (?, ?, 'student', ?)",
        "iss",
        [$student['id'], hash('sha256', $token), $expiresAt]
    );

    json_out([
        'success' => true,
        'token' => $token,
        'expires_at' => $expiresAt,
        'user' => [
            'id' => (int)$student['id'],
            'name' => $student['name'],
            'role' => 'student',
            'class_id' => (int)$student['class_id']
        ],
    ]);
}

// ---- Staff login: username + password ----
$username = trim($body['username'] ?? '');
$password = $body['password'] ?? '';

if ($username === '' || $password === '') {
    json_error('የተጠቃሚ ስም እና የይለፍ ቃል ያስፈልጋል!', 400);
}

$user = dbFetchOne(
    $conn,
    "SELECT * FROM users WHERE username = ? OR name = ? LIMIT 1",
    "ss",
    [$username, $username]
);

if (!$user) {
    json_error('የተሳሳተ የተጠቃሚ ስም ወይም የይለፍ ቃል!', 401);
}

if (($user['status'] ?? 'active') !== 'active') {
    json_error('አካውንትዎ አልነቃም! እባክዎ ትምህርት ክፍልን ያነጋግሩ።', 403);
}

// Check locked
if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
    json_error('አካውንትዎ ለጊዜው ተቆልፏል! እባክዎ ጥቂት ቆይተው እንደገና ይሞክሩ።', 403);
}

if (!password_verify($password, $user['password'])) {
    // Wrong password - increment attempts
    $attempts = ($user['login_attempts'] ?? 0) + 1;
    
    if ($attempts >= 5) {
        $lock_time = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        dbExecute(
            $conn,
            "UPDATE users SET login_attempts = ?, locked_until = ? WHERE id = ?",
            "isi",
            [$attempts, $lock_time, $user['id']]
        );
        json_error('በጣም ብዙ ሙከራ! አካውንትዎ ለ15 ደቂቃ ተቆልፏል።', 403);
    } else {
        dbExecute(
            $conn,
            "UPDATE users SET login_attempts = ? WHERE id = ?",
            "ii",
            [$attempts, $user['id']]
        );
        $remaining = 5 - $attempts;
        json_error("የተሳሳተ የይለፍ ቃል! $remaining ሙከራዎች ቀርተዋል።", 401);
    }
}

// Reset attempts on successful password verification
dbExecute(
    $conn,
    "UPDATE users SET login_attempts = 0, locked_until = NULL WHERE id = ?",
    "i",
    [$user['id']]
);

// First-login accounts must change their one-time password on the website
// before any API token is issued (the default must never be usable in-app).
if (intval($user['first_login'] ?? 0) === 1) {
    json_error('እባክዎ መጀመሪያ በድረ-ገጹ ገብተው የይለፍ ቃልዎን ይቀይሩ! ከዚያ በኋላ በመተግበሪያው መግባት ይችላሉ።', 403);
}

// Save token
dbExecute(
    $conn,
    "INSERT INTO auth_tokens (user_id, token, role, expires_at) VALUES (?, ?, ?, ?)",
    "isss",
    [$user['id'], hash('sha256', $token), $user['role'], $expiresAt]
);

// Build user response object
$userResponse = [
    'id'                  => (int)$user['id'],
    'name'                => trim($user['name'] ?? ''),
    'username'            => trim($user['username'] ?? ''),
    'role'                => $user['role'],
    'first_login'         => (int)$user['first_login'],
    'can_edit_marks'      => (int)$user['can_edit_marks'],
    'can_edit_attendance' => (int)$user['can_edit_attendance'],
];

// For attendance_submitter: include their assigned class_ids so offline filtering works
if ($user['role'] === 'attendance_submitter') {
    // Get current semester id
    $currSem = getCurrentSemester($conn);
    $semId = $currSem ? (int)$currSem['id'] : 0;
    $classRows = dbFetchAll(
        $conn,
        "SELECT class_id FROM attendance_assignments WHERE submitter_id = ?" . ($semId ? " AND semester_id = $semId" : ""),
        "i",
        [$user['id']]
    );
    $userResponse['class_ids'] = array_map(fn($r) => (int)$r['class_id'], $classRows);
}

json_out([
    'success'    => true,
    'token'      => $token,
    'expires_at' => $expiresAt,
    'user'       => $userResponse,
]);

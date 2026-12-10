
<?php
declare(strict_types=1);

/**
 * ITCS333 Campus Marketplace
 * Module: M1 Authentication
 *
 * Endpoints:
 * POST /api/auth/register
 * POST /api/auth/login
 * POST /api/auth/logout
 * GET  /api/auth/me
 */

$rest = trim($GLOBALS['__route']['rest'] ?? '', '/');
$method = http_method();
$pdo = db();

/**
 * Return the public user information.
 */
function auth_user_response(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin']
    ];
}

/**
 * REGISTER
 */
if ($rest === 'register' && $method === 'POST') {

    $data = json_body();

    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');
    $isAdmin = filter_var(
        $data['is_admin'] ?? 0,
        FILTER_VALIDATE_INT
    );

    $fields = [];

    if ($username === '') {
        $fields['username'] = 'required';
    } elseif (strlen($username) > 50) {
        $fields['username'] = 'max 50 characters';
    }

    if ($password === '') {
        $fields['password'] = 'required';
    }

    if ($isAdmin === false || !in_array($isAdmin, [0, 1], true)) {
        $fields['is_admin'] = 'must be 0 or 1';
    }

    if (!empty($fields)) {
        send_error(422, 'VALIDATION', [
            'fields' => $fields
        ]);
    }

    // Check whether username already exists.
    $stmt = $pdo->prepare(
        'SELECT id FROM users WHERE username = ?'
    );
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        send_error(409, 'USERNAME_TAKEN');
    }

    // Never store plain-text passwords.
    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, is_admin)
                 VALUES (?, ?, ?)
                 RETURNING id'
            );

            $stmt->execute([
                $username,
                $passwordHash,
                $isAdmin
            ]);

            $id = (int) $stmt->fetchColumn();

        } else {
            $id = db_insert_and_get_id($pdo, 'users', [
                'username' => $username,
                'password_hash' => $passwordHash,
                'is_admin' => $isAdmin
            ]);
        }

    } catch (PDOException $e) {
        // Handle a duplicate username, including concurrent registrations.
        $stmt = $pdo->prepare(
            'SELECT id FROM users WHERE username = ?'
        );
        $stmt->execute([$username]);

        if ($stmt->fetch()) {
            send_error(409, 'USERNAME_TAKEN');
        }

        throw $e;
    }

    send_json(201, [
        'id' => $id,
        'username' => $username,
        'is_admin' => (int) $isAdmin
    ]);
}


/**
 * LOGIN
 */
if ($rest === 'login' && $method === 'POST') {

    $data = json_body();

    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');

    if ($username === '' || $password === '') {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, password_hash, is_admin
         FROM users
         WHERE username = ?'
    );

    $stmt->execute([$username]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify(
        $password,
        $user['password_hash']
    )) {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    // Prevent session fixation.
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];

    // Generate a session-specific CSRF token.
    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin'],
        'token' => $token
    ]);
}


/**
 * LOGOUT
 */
if ($rest === 'logout' && $method === 'POST') {

    // Clear session data.
    $_SESSION = [];

    // Remove the session cookie.
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax'
            ]
        );
    }

    session_destroy();

    send_json(200, [
        'ok' => true
    ]);
}


/**
 * CURRENT USER
 */
if ($rest === 'me' && $method === 'GET') {

    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, is_admin
         FROM users
         WHERE id = ?'
    );

    $stmt->execute([
        (int) $_SESSION['user_id']
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $_SESSION = [];
        session_destroy();

        send_error(401, 'AUTH_REQUIRED');
    }

    send_json(200, auth_user_response($user));
}


/**
 * UNKNOWN ENDPOINT OR METHOD
 */
send_error(404, 'NOT_FOUND');

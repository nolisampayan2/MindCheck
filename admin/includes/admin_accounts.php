<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once __DIR__ . '/admin_authorization.php';
require_once dirname(__DIR__, 2) . '/auth/includes/password_policy.php';

const ADMIN_ACCOUNT_NAME_MAX_LENGTH = 100;
const ADMIN_ACCOUNT_EMAIL_MAX_LENGTH = 100;
const ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH = 12;
const ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH = MINDCHECK_PASSWORD_MAX_BYTES;
const ADMIN_BOOTSTRAP_TOKEN_MIN_LENGTH = 32;
const ADMIN_BOOTSTRAP_LOCK_TIMEOUT_SECONDS = 5;

function configuredAdminBootstrapToken(): ?string
{
    $token = mindcheckConfigValue('MINDCHECK_ADMIN_BOOTSTRAP_TOKEN');

    return is_string($token) && strlen($token) >= ADMIN_BOOTSTRAP_TOKEN_MIN_LENGTH
        ? $token
        : null;
}

function adminBootstrapTokenIsValid(mixed $submittedToken): bool
{
    $configuredToken = configuredAdminBootstrapToken();

    return $configuredToken !== null
        && is_string($submittedToken)
        && hash_equals($configuredToken, $submittedToken);
}

function adminAccountExists(mysqli $conn): bool
{
    $statement = $conn->prepare('SELECT admin_id FROM admin_accounts LIMIT 1');
    if (!$statement) {
        throw new RuntimeException('Administrator availability check could not be prepared.');
    }

    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Administrator availability check failed.');
    }

    $exists = $statement->get_result()->fetch_assoc() !== null;
    $statement->close();

    return $exists;
}

function adminBootstrapIsAvailable(mysqli $conn): bool
{
    if (configuredAdminBootstrapToken() === null) {
        return false;
    }

    try {
        return !adminAccountExists($conn);
    } catch (Throwable $exception) {
        error_log('MindCheck Admin bootstrap availability check failed.');
        return false;
    }
}

function adminBootstrapLockName(mysqli $conn): string
{
    $result = $conn->query('SELECT DATABASE() AS database_name');
    if (!$result) {
        throw new RuntimeException('Administrator bootstrap lock scope is unavailable.');
    }

    $row = $result->fetch_assoc();
    $result->free();
    $databaseName = is_string($row['database_name'] ?? null) ? $row['database_name'] : '';
    if ($databaseName === '') {
        throw new RuntimeException('Administrator bootstrap lock scope is unavailable.');
    }

    return 'mindcheck-admin-bootstrap-' . substr(hash('sha256', $databaseName), 0, 30);
}

/** @return array{success:bool,code:string,admin_id:?int} */
function createInitialAdminAccount(
    mysqli $conn,
    string $fullName,
    string $email,
    string $password,
    mixed $submittedToken,
    int $lockTimeoutSeconds = ADMIN_BOOTSTRAP_LOCK_TIMEOUT_SECONDS
): array {
    if (!adminBootstrapTokenIsValid($submittedToken)) {
        return ['success' => false, 'code' => 'UNAUTHORIZED', 'admin_id' => null];
    }

    $lockName = '';
    $lockAcquired = false;
    $transactionActive = false;

    try {
        $lockName = adminBootstrapLockName($conn);
        $lockStatement = $conn->prepare('SELECT GET_LOCK(?, ?) AS lock_acquired');
        if (!$lockStatement) {
            throw new RuntimeException('Administrator bootstrap lock could not be prepared.');
        }
        $lockStatement->bind_param('si', $lockName, $lockTimeoutSeconds);
        if (!$lockStatement->execute()) {
            $lockStatement->close();
            throw new RuntimeException('Administrator bootstrap lock failed.');
        }
        $lockRow = $lockStatement->get_result()->fetch_assoc();
        $lockStatement->close();
        $lockAcquired = (int)($lockRow['lock_acquired'] ?? 0) === 1;

        if (!$lockAcquired) {
            return ['success' => false, 'code' => 'LOCK_UNAVAILABLE', 'admin_id' => null];
        }

        if (!$conn->begin_transaction()) {
            throw new RuntimeException('Administrator bootstrap transaction could not start.');
        }
        $transactionActive = true;

        if (adminAccountExists($conn)) {
            $conn->rollback();
            $transactionActive = false;
            return ['success' => false, 'code' => 'ALREADY_INITIALIZED', 'admin_id' => null];
        }

        $creation = createAdminAccount(
            $conn,
            $fullName,
            $email,
            ADMIN_ROLE_SUPER_ADMIN,
            $password
        );
        if (!$creation['success']) {
            $conn->rollback();
            $transactionActive = false;
            return $creation;
        }

        if (!$conn->commit()) {
            throw new RuntimeException('Administrator bootstrap transaction could not commit.');
        }
        $transactionActive = false;

        return $creation;
    } catch (Throwable $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }
        error_log('MindCheck Admin bootstrap failed.');
        return ['success' => false, 'code' => 'DATABASE_FAILED', 'admin_id' => null];
    } finally {
        if ($lockAcquired && $lockName !== '') {
            try {
                $releaseStatement = $conn->prepare('SELECT RELEASE_LOCK(?)');
                if ($releaseStatement) {
                    $releaseStatement->bind_param('s', $lockName);
                    $releaseStatement->execute();
                    $releaseStatement->close();
                }
            } catch (Throwable $exception) {
                error_log('MindCheck Admin bootstrap lock release failed.');
            }
        }
    }
}

/** @return array{errors:array<string,string>} */
function validateAdminNewPasswordInput(
    mixed $newPasswordInput,
    mixed $confirmPasswordInput
): array {
    $errors = [];

    if (!is_string($newPasswordInput) || $newPasswordInput === '') {
        $errors['new_password'] = 'Enter a new password.';
    } elseif (strlen($newPasswordInput) < ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH) {
        $errors['new_password'] = 'The new password must be at least '
            . ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH . ' characters.';
    } elseif (strlen($newPasswordInput) > ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH) {
        $errors['new_password'] = 'The password must be 72 bytes or fewer. Some symbols and non-English characters use more than one byte.';
    }

    if (!is_string($confirmPasswordInput) || $confirmPasswordInput === '') {
        $errors['confirm_password'] = 'Confirm your new password.';
    } elseif (is_string($newPasswordInput) && $newPasswordInput !== $confirmPasswordInput) {
        $errors['confirm_password'] = 'The new password confirmation does not match.';
    }

    return ['errors' => $errors];
}

/** @return array{full_name:string,email:string,role:string,errors:array<string,string>} */
function validateAdminAccountCreationInput(
    mixed $fullNameInput,
    mixed $emailInput,
    mixed $roleInput,
    mixed $passwordInput,
    mixed $confirmPasswordInput
): array {
    $fullName = is_string($fullNameInput) ? trim($fullNameInput) : '';
    $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
    $role = is_string($roleInput) ? $roleInput : '';
    $errors = [];

    if (!is_string($fullNameInput) || $fullName === '') {
        $errors['full_name'] = 'Enter the administrator\'s full name.';
    } elseif (mb_strlen($fullName, 'UTF-8') > ADMIN_ACCOUNT_NAME_MAX_LENGTH) {
        $errors['full_name'] = 'The full name must be 100 characters or fewer.';
    } elseif (preg_match('/[\x00-\x1F\x7F]/u', $fullName) === 1
        || preg_match('/<\/?[A-Za-z][^>]*>/u', $fullName) === 1) {
        $errors['full_name'] = 'Enter a valid plain-text full name.';
    }

    if (!is_string($emailInput)
        || $email === ''
        || strlen($email) > ADMIN_ACCOUNT_EMAIL_MAX_LENGTH
        || preg_match('/[\x00\r\n]/', $email) === 1
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address of 100 characters or fewer.';
    }

    if (!is_string($roleInput)
        || !in_array($role, [ADMIN_ROLE_ADMIN, ADMIN_ROLE_SUPER_ADMIN], true)) {
        $errors['role'] = 'Select a valid administrator role.';
    }

    if (!is_string($passwordInput) || !is_string($confirmPasswordInput)) {
        $errors['password'] = 'Enter and confirm a valid password.';
    } elseif ($passwordInput !== $confirmPasswordInput) {
        $errors['confirm_password'] = 'The password confirmation does not match.';
    } elseif (strlen($passwordInput) < ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH) {
        $errors['password'] = 'The password must be at least ' . ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH . ' characters.';
    } elseif (strlen($passwordInput) > ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH) {
        $errors['password'] = 'The password must be 72 bytes or fewer. Some symbols and non-English characters use more than one byte.';
    }

    return [
        'full_name' => $fullName,
        'email' => $email,
        'role' => in_array($role, [ADMIN_ROLE_ADMIN, ADMIN_ROLE_SUPER_ADMIN], true)
            ? $role
            : ADMIN_ROLE_ADMIN,
        'errors' => $errors,
    ];
}

/** @return array{errors:array<string,string>} */
function validateAdminPasswordChangeInput(
    mixed $currentPasswordInput,
    mixed $newPasswordInput,
    mixed $confirmPasswordInput
): array {
    $errors = [];

    if (!is_string($currentPasswordInput) || $currentPasswordInput === '') {
        $errors['current_password'] = 'Enter your current password.';
    }

    $errors = array_merge(
        $errors,
        validateAdminNewPasswordInput($newPasswordInput, $confirmPasswordInput)['errors']
    );

    if ($errors === []
        && is_string($currentPasswordInput)
        && is_string($newPasswordInput)
        && hash_equals($currentPasswordInput, $newPasswordInput)) {
        $errors['new_password'] = 'Your new password must differ from your current password.';
    }

    return ['errors' => $errors];
}

/** @return array{full_name:string,errors:array<string,string>} */
function validateAdminProfileNameInput(mixed $fullNameInput): array
{
    $fullName = is_string($fullNameInput) ? trim($fullNameInput) : '';
    $errors = [];

    if (!is_string($fullNameInput) || $fullName === '') {
        $errors['full_name'] = 'Enter your full name.';
    } elseif (mb_strlen($fullName, 'UTF-8') > ADMIN_ACCOUNT_NAME_MAX_LENGTH) {
        $errors['full_name'] = 'Your full name must be 100 characters or fewer.';
    } elseif (preg_match('/[\x00-\x1F\x7F]/u', $fullName) === 1
        || preg_match('/<\/?[A-Za-z][^>]*>/u', $fullName) === 1) {
        $errors['full_name'] = 'Enter a valid plain-text full name.';
    }

    return ['full_name' => $fullName, 'errors' => $errors];
}

/** @return array{full_name:string,email:string,current_password:?string,errors:array<string,string>} */
function validateAdminProfileInput(
    mixed $fullNameInput,
    mixed $emailInput,
    mixed $currentPasswordInput
): array {
    $nameValidation = validateAdminProfileNameInput($fullNameInput);
    $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
    $currentPassword = is_string($currentPasswordInput) ? $currentPasswordInput : null;
    $errors = $nameValidation['errors'];

    if (!is_string($emailInput)
        || $email === ''
        || strlen($email) > ADMIN_ACCOUNT_EMAIL_MAX_LENGTH
        || preg_match('/[\x00\r\n]/', $email) === 1
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address of 100 characters or fewer.';
    }

    if ($currentPasswordInput !== null && !is_string($currentPasswordInput)) {
        $errors['current_password'] = 'Enter a valid current password.';
    }

    return [
        'full_name' => $nameValidation['full_name'],
        'email' => $email,
        'current_password' => $currentPassword,
        'errors' => $errors,
    ];
}

/** @return array{success:bool,code:string} */
function updateAuthenticatedAdminProfileName(mysqli $conn, int $adminId, string $fullName): array
{
    if ($adminId < 1) {
        return ['success' => false, 'code' => 'INVALID_ACCOUNT'];
    }

    try {
        $statement = $conn->prepare(
            "UPDATE admin_accounts
             SET full_name = ?, updated_at = NOW()
             WHERE admin_id = ? AND account_status = 'active'"
        );
        $statement->bind_param('si', $fullName, $adminId);
        $statement->execute();
        $updated = $statement->affected_rows === 1;
        $statement->close();

        return $updated
            ? ['success' => true, 'code' => 'UPDATED']
            : ['success' => false, 'code' => 'UPDATE_FAILED'];
    } catch (Throwable $exception) {
        error_log('MindCheck Admin profile name update failed.');
        return ['success' => false, 'code' => 'DATABASE_FAILED'];
    }
}

/** @return array{success:bool,code:string,auth_version:?int} */
function updateAuthenticatedAdminProfileEmail(
    mysqli $conn,
    int $adminId,
    string $fullName,
    string $email,
    ?string $currentPassword
): array {
    if ($adminId < 1) {
        return ['success' => false, 'code' => 'INVALID_ACCOUNT', 'auth_version' => null];
    }

    $transactionActive = false;

    try {
        $conn->begin_transaction();
        $transactionActive = true;

        $lock = $conn->prepare(
            'SELECT full_name, email, password, account_status, auth_version
             FROM admin_accounts
             WHERE admin_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $lock->bind_param('i', $adminId);
        $lock->execute();
        $account = $lock->get_result()->fetch_assoc();
        $lock->close();

        if (!is_array($account) || $account['account_status'] !== 'active') {
            $conn->rollback();
            return ['success' => false, 'code' => 'ACCOUNT_UNAVAILABLE', 'auth_version' => null];
        }

        $currentEmail = is_string($account['email'] ?? null)
            ? strtolower(trim($account['email']))
            : '';
        $emailChanged = $currentEmail !== $email;

        if (!$emailChanged) {
            $update = $conn->prepare(
                "UPDATE admin_accounts
                 SET full_name = ?, updated_at = NOW()
                 WHERE admin_id = ? AND account_status = 'active'"
            );
            $update->bind_param('si', $fullName, $adminId);
            $updated = $update->execute() && $update->affected_rows === 1;
            $update->close();

            if (!$updated) {
                $conn->rollback();
                return ['success' => false, 'code' => 'UPDATE_FAILED', 'auth_version' => null];
            }

            $conn->commit();
            $transactionActive = false;
            return ['success' => true, 'code' => 'NAME_UPDATED', 'auth_version' => null];
        }

        if ($currentPassword === null || $currentPassword === '') {
            $conn->rollback();
            return ['success' => false, 'code' => 'CURRENT_PASSWORD_REQUIRED', 'auth_version' => null];
        }

        if (!is_string($account['password'] ?? null)
            || !password_verify($currentPassword, $account['password'])) {
            $conn->rollback();
            return ['success' => false, 'code' => 'CURRENT_PASSWORD_INCORRECT', 'auth_version' => null];
        }

        $duplicate = $conn->prepare(
            'SELECT admin_id FROM admin_accounts WHERE email = ? AND admin_id <> ? LIMIT 1'
        );
        $duplicate->bind_param('si', $email, $adminId);
        $duplicate->execute();
        $emailInUse = $duplicate->get_result()->fetch_assoc() !== null;
        $duplicate->close();

        if ($emailInUse) {
            $conn->rollback();
            return ['success' => false, 'code' => 'DUPLICATE_EMAIL', 'auth_version' => null];
        }

        $update = $conn->prepare(
            "UPDATE admin_accounts
             SET full_name = ?, email = ?, auth_version = auth_version + 1, updated_at = NOW()
             WHERE admin_id = ? AND account_status = 'active'"
        );
        $update->bind_param('ssi', $fullName, $email, $adminId);
        $updated = $update->execute() && $update->affected_rows === 1;
        $update->close();

        if (!$updated) {
            $conn->rollback();
            return ['success' => false, 'code' => 'UPDATE_FAILED', 'auth_version' => null];
        }

        if (!function_exists('expirePendingAdminPasswordRecoveryAttempts')) {
            throw new RuntimeException('Admin password recovery helper is unavailable.');
        }
        expirePendingAdminPasswordRecoveryAttempts($conn, $adminId);

        $version = $conn->prepare('SELECT auth_version FROM admin_accounts WHERE admin_id = ? LIMIT 1');
        $version->bind_param('i', $adminId);
        $version->execute();
        $versionRow = $version->get_result()->fetch_assoc();
        $version->close();
        $authVersion = filter_var($versionRow['auth_version'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($authVersion === false) {
            throw new RuntimeException('Admin authentication version is unavailable.');
        }

        $conn->commit();
        $transactionActive = false;
        return ['success' => true, 'code' => 'EMAIL_UPDATED', 'auth_version' => (int)$authVersion];
    } catch (mysqli_sql_exception $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }

        if ((int)$exception->getCode() === 1062) {
            return ['success' => false, 'code' => 'DUPLICATE_EMAIL', 'auth_version' => null];
        }

        error_log('MindCheck Admin profile email update failed.');
        return ['success' => false, 'code' => 'DATABASE_FAILED', 'auth_version' => null];
    } catch (Throwable $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }

        error_log('MindCheck Admin profile email update failed.');
        return ['success' => false, 'code' => 'DATABASE_FAILED', 'auth_version' => null];
    }
}

/** @return array{success:bool,code:string,auth_version:?int} */
function changeAuthenticatedAdminPassword(
    mysqli $conn,
    int $adminId,
    string $currentPassword,
    string $newPassword
): array {
    if ($adminId < 1) {
        return ['success' => false, 'code' => 'INVALID_ACCOUNT', 'auth_version' => null];
    }

    if (passwordExceedsMaximumBytes($newPassword)) {
        return ['success' => false, 'code' => 'INVALID_PASSWORD', 'auth_version' => null];
    }

    $transactionActive = false;

    try {
        $conn->begin_transaction();
        $transactionActive = true;

        $lock = $conn->prepare(
            'SELECT password, account_status, auth_version
             FROM admin_accounts
             WHERE admin_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $lock->bind_param('i', $adminId);
        $lock->execute();
        $account = $lock->get_result()->fetch_assoc();
        $lock->close();

        if (!is_array($account) || $account['account_status'] !== 'active') {
            $conn->rollback();
            return ['success' => false, 'code' => 'ACCOUNT_UNAVAILABLE', 'auth_version' => null];
        }

        if (!is_string($account['password'] ?? null)
            || !password_verify($currentPassword, $account['password'])) {
            $conn->rollback();
            return ['success' => false, 'code' => 'CURRENT_PASSWORD_INCORRECT', 'auth_version' => null];
        }

        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            $conn->rollback();
            return ['success' => false, 'code' => 'HASH_FAILED', 'auth_version' => null];
        }

        $update = $conn->prepare(
            'UPDATE admin_accounts
             SET password = ?, auth_version = auth_version + 1, updated_at = NOW()
             WHERE admin_id = ? AND account_status = \'active\''
        );
        $update->bind_param('si', $passwordHash, $adminId);
        $updated = $update->execute() && $update->affected_rows === 1;
        $update->close();

        if (!$updated) {
            $conn->rollback();
            return ['success' => false, 'code' => 'UPDATE_FAILED', 'auth_version' => null];
        }

        $version = $conn->prepare(
            'SELECT auth_version FROM admin_accounts WHERE admin_id = ? LIMIT 1'
        );
        $version->bind_param('i', $adminId);
        $version->execute();
        $row = $version->get_result()->fetch_assoc();
        $version->close();
        $authVersion = filter_var($row['auth_version'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($authVersion === false) {
            $conn->rollback();
            return ['success' => false, 'code' => 'VERSION_FAILED', 'auth_version' => null];
        }

        $conn->commit();
        $transactionActive = false;

        return ['success' => true, 'code' => 'CHANGED', 'auth_version' => (int)$authVersion];
    } catch (Throwable $exception) {
        if ($transactionActive) {
            $conn->rollback();
        }

        error_log('MindCheck Admin password change failed.');
        return ['success' => false, 'code' => 'DATABASE_FAILED', 'auth_version' => null];
    }
}

function adminAccountEmailExists(mysqli $conn, string $email): bool
{
    $stmt = $conn->prepare('SELECT admin_id FROM admin_accounts WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_assoc() !== null;
    $stmt->close();

    return $exists;
}

/** @return array{success:bool,code:string,admin_id:?int} */
function createAdminAccount(
    mysqli $conn,
    string $fullName,
    string $email,
    string $role,
    string $password
): array {
    if (!in_array($role, [ADMIN_ROLE_ADMIN, ADMIN_ROLE_SUPER_ADMIN], true)) {
        return ['success' => false, 'code' => 'INVALID_ROLE', 'admin_id' => null];
    }

    if (passwordExceedsMaximumBytes($password)) {
        return ['success' => false, 'code' => 'INVALID_PASSWORD', 'admin_id' => null];
    }

    if (adminAccountEmailExists($conn, $email)) {
        return ['success' => false, 'code' => 'DUPLICATE_EMAIL', 'admin_id' => null];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        return ['success' => false, 'code' => 'HASH_FAILED', 'admin_id' => null];
    }

    try {
        $stmt = $conn->prepare(
            'INSERT INTO admin_accounts (full_name, email, password, role)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->bind_param('ssss', $fullName, $email, $passwordHash, $role);
        $stmt->execute();
        $adminId = (int)$conn->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $exception) {
        if ((int)$exception->getCode() === 1062) {
            return ['success' => false, 'code' => 'DUPLICATE_EMAIL', 'admin_id' => null];
        }

        throw $exception;
    }

    return ['success' => true, 'code' => 'CREATED', 'admin_id' => $adminId];
}

function parseAdminAccountId(mixed $value): ?int
{
    if ((!is_string($value) && !is_int($value))
        || preg_match('/^[1-9]\d*$/D', (string)$value) !== 1) {
        return null;
    }

    $id = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX],
    ]);

    return $id === false ? null : $id;
}

function isAdminAccountAction(mixed $action): bool
{
    return is_string($action)
        && in_array($action, ['promote', 'demote', 'deactivate', 'reactivate'], true);
}

/** @return array{success:bool,code:string} */
function transitionAdminAccount(
    mysqli $conn,
    int $actorAdminId,
    int $targetAdminId,
    string $action
): array {
    if ($actorAdminId < 1 || $targetAdminId < 1 || !isAdminAccountAction($action)) {
        return ['success' => false, 'code' => 'INVALID_REQUEST'];
    }

    $conn->begin_transaction();

    try {
        $lockStmt = $conn->prepare(
            'SELECT admin_id, role, account_status
             FROM admin_accounts
             ORDER BY admin_id
             FOR UPDATE'
        );
        $lockStmt->execute();
        $result = $lockStmt->get_result();
        $accounts = [];

        while ($row = $result->fetch_assoc()) {
            $accounts[(int)$row['admin_id']] = [
                'admin_id' => (int)$row['admin_id'],
                'role' => (string)$row['role'],
                'account_status' => (string)$row['account_status'],
            ];
        }
        $lockStmt->close();

        $actor = $accounts[$actorAdminId] ?? null;
        if ($actor === null
            || $actor['role'] !== ADMIN_ROLE_SUPER_ADMIN
            || $actor['account_status'] !== 'active') {
            $conn->rollback();
            return ['success' => false, 'code' => 'ACTOR_FORBIDDEN'];
        }

        $target = $accounts[$targetAdminId] ?? null;
        if ($target === null) {
            $conn->rollback();
            return ['success' => false, 'code' => 'NOT_FOUND'];
        }

        if ($targetAdminId === $actorAdminId) {
            $conn->rollback();
            return ['success' => false, 'code' => 'SELF_MODIFICATION'];
        }

        $transitions = [
            'promote' => ['field' => 'role', 'from' => ADMIN_ROLE_ADMIN, 'to' => ADMIN_ROLE_SUPER_ADMIN],
            'demote' => ['field' => 'role', 'from' => ADMIN_ROLE_SUPER_ADMIN, 'to' => ADMIN_ROLE_ADMIN],
            'deactivate' => ['field' => 'account_status', 'from' => 'active', 'to' => 'disabled'],
            'reactivate' => ['field' => 'account_status', 'from' => 'disabled', 'to' => 'active'],
        ];
        $transition = $transitions[$action];

        if ($target[$transition['field']] !== $transition['from']) {
            $conn->rollback();
            return ['success' => false, 'code' => 'INVALID_TRANSITION'];
        }

        $activeSuperAdminCount = 0;
        foreach ($accounts as $account) {
            if ($account['role'] === ADMIN_ROLE_SUPER_ADMIN
                && $account['account_status'] === 'active') {
                $activeSuperAdminCount++;
            }
        }

        $removesActiveSuperAdmin = $target['role'] === ADMIN_ROLE_SUPER_ADMIN
            && $target['account_status'] === 'active'
            && in_array($action, ['demote', 'deactivate'], true);

        if ($removesActiveSuperAdmin && $activeSuperAdminCount <= 1) {
            $conn->rollback();
            return ['success' => false, 'code' => 'FINAL_ACTIVE_SUPER_ADMIN'];
        }

        if ($transition['field'] === 'role') {
            $updateStmt = $conn->prepare(
                'UPDATE admin_accounts
                 SET role = ?, updated_at = NOW()
                 WHERE admin_id = ? AND BINARY role = ? AND BINARY account_status = ?'
            );
            $updateStmt->bind_param(
                'siss',
                $transition['to'],
                $targetAdminId,
                $target['role'],
                $target['account_status']
            );
        } else {
            $updateStmt = $conn->prepare(
                'UPDATE admin_accounts
                 SET account_status = ?, updated_at = NOW()
                 WHERE admin_id = ? AND BINARY role = ? AND BINARY account_status = ?'
            );
            $updateStmt->bind_param(
                'siss',
                $transition['to'],
                $targetAdminId,
                $target['role'],
                $target['account_status']
            );
        }

        $updateStmt->execute();
        $changed = $updateStmt->affected_rows === 1;
        $updateStmt->close();

        if (!$changed) {
            $conn->rollback();
            return ['success' => false, 'code' => 'STALE_STATE'];
        }

        $conn->commit();
        return ['success' => true, 'code' => strtoupper($action) . 'D'];
    } catch (mysqli_sql_exception $exception) {
        $conn->rollback();

        if (in_array((int)$exception->getCode(), [1205, 1213], true)) {
            return ['success' => false, 'code' => 'LOCK_CONFLICT'];
        }

        throw $exception;
    } catch (Throwable $exception) {
        $conn->rollback();
        throw $exception;
    }
}

/**
 * Returns administrator directory metadata only. Passwords and student data are
 * intentionally outside this query.
 *
 * @return list<array{admin_id:int,full_name:string,email:string,role:string,account_status:string,created_at:string,last_login_at:?string}>
 */
function fetchAdminAccountDirectory(mysqli $conn): array
{
    $stmt = $conn->prepare(
        "SELECT admin_id, full_name, email, role, account_status, created_at, last_login_at
         FROM admin_accounts
         ORDER BY
            CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END,
            full_name ASC,
            admin_id ASC"
    );
    $stmt->execute();
    $result = $stmt->get_result();
    $accounts = [];

    while ($row = $result->fetch_assoc()) {
        $accounts[] = [
            'admin_id' => (int)$row['admin_id'],
            'full_name' => (string)$row['full_name'],
            'email' => (string)$row['email'],
            'role' => normalizeAdminRole($row['role'] ?? null),
            'account_status' => $row['account_status'] === 'active' ? 'active' : 'disabled',
            'created_at' => (string)$row['created_at'],
            'last_login_at' => $row['last_login_at'] === null ? null : (string)$row['last_login_at'],
        ];
    }

    $stmt->close();
    return $accounts;
}

function adminRoleLabel(string $role): string
{
    return $role === ADMIN_ROLE_SUPER_ADMIN ? 'Super Admin' : 'Admin';
}

function adminAccountStatusLabel(string $status): string
{
    return $status === 'active' ? 'Active' : 'Disabled';
}

function formatAdminDirectoryDate(?string $value, string $emptyLabel = 'Never'): string
{
    if ($value === null || $value === '') {
        return $emptyLabel;
    }

    return (new DateTimeImmutable($value))->format('M j, Y g:i A');
}

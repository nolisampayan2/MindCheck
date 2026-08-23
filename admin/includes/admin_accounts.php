<?php
declare(strict_types=1);

const ADMIN_ACCOUNT_NAME_MAX_LENGTH = 100;
const ADMIN_ACCOUNT_EMAIL_MAX_LENGTH = 100;
const ADMIN_ACCOUNT_PASSWORD_MIN_LENGTH = 8;
const ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH = 4096;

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
        $errors['password'] = 'The password must be at least 8 characters.';
    } elseif (strlen($passwordInput) > ADMIN_ACCOUNT_PASSWORD_MAX_LENGTH) {
        $errors['password'] = 'The password is too long.';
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

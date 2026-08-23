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

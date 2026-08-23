<?php
declare(strict_types=1);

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


<?php
declare(strict_types=1);

putenv('MINDCHECK_APP_ENV=development');

require_once dirname(__DIR__) . '/database/connection.php';
require_once dirname(__DIR__) . '/admin/includes/admin_users.php';

function detailQaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$before = $conn->query(
    'SELECT COUNT(*) AS user_count,
            COALESCE(SUM(auth_version), 0) AS auth_sum,
            COALESCE(SUM(account_control_version), 0) AS control_sum
     FROM users'
)->fetch_assoc();
$beforeRememberCount = (int)$conn->query('SELECT COUNT(*) AS total FROM remember_tokens')
    ->fetch_assoc()['total'];
$beforeRecoveryCount = (int)$conn->query(
    'SELECT COUNT(*) AS total FROM password_recovery_requests'
)->fetch_assoc()['total'];

try {
    detailQaAssert(parseAdminStudentUserId('1') === 1, 'Positive ID parsing failed.');
    detailQaAssert(parseAdminStudentUserId('0001') === null, 'Noncanonical ID was accepted.');
    detailQaAssert(parseAdminStudentUserId('0') === null, 'Zero ID was accepted.');
    detailQaAssert(parseAdminStudentUserId('-1') === null, 'Negative ID was accepted.');
    detailQaAssert(parseAdminStudentUserId('1.0') === null, 'Nondecimal ID was accepted.');
    detailQaAssert(parseAdminStudentUserId('student') === null, 'Nonnumeric ID was accepted.');
    detailQaAssert(parseAdminStudentUserId(null) === null, 'Missing ID was accepted.');

    $firstRow = $conn->query('SELECT user_id FROM users ORDER BY user_id LIMIT 1')->fetch_assoc();
    detailQaAssert(is_array($firstRow), 'No Student record is available for read-only QA.');
    $userId = (int)$firstRow['user_id'];
    $student = fetchAdminStudentAccountDetail($conn, $userId);
    detailQaAssert(is_array($student), 'Valid Student detail could not be loaded.');
    detailQaAssert(
        array_keys($student) === [
            'user_id',
            'full_name',
            'student_id',
            'email',
            'created_at',
            'account_status',
            'security_recovery_status',
        ],
        'Student detail returned fields outside the minimal allowlist.'
    );
    detailQaAssert(
        fetchAdminStudentAccountDetail($conn, 2147483647) === null,
        'Nonexistent Student did not return generic absence.'
    );

    $active = adminStudentAccountStatusPresentation('active');
    $disabled = adminStudentAccountStatusPresentation('disabled');
    $configured = adminStudentRecoveryStatusPresentation('configured');
    $resetRequired = adminStudentRecoveryStatusPresentation('reset_required');
    $unknownAccount = adminStudentAccountStatusPresentation('MALFORMED_SECRET');
    $unknownRecovery = adminStudentRecoveryStatusPresentation('MALFORMED_RECOVERY');
    detailQaAssert($active['label'] === 'Active', 'Active status label is incorrect.');
    detailQaAssert($disabled['label'] === 'Disabled', 'Disabled status label is incorrect.');
    detailQaAssert($configured['label'] === 'Configured', 'Configured label is incorrect.');
    detailQaAssert(
        $resetRequired['label'] === 'Reset required',
        'Reset-required label is incorrect.'
    );
    detailQaAssert(
        $unknownAccount['available'] === false
            && !str_contains($unknownAccount['label'], 'MALFORMED_SECRET'),
        'Malformed account state was exposed.'
    );
    detailQaAssert(
        $unknownRecovery['available'] === false
            && !str_contains($unknownRecovery['label'], 'MALFORMED_RECOVERY'),
        'Malformed recovery state was exposed.'
    );

    $normalized = normalizeAdminUserListParameters([
        'search' => '  safe search  ',
        'gender' => 'Female',
        'page' => '2',
        'return' => 'https://example.invalid/unsafe',
    ]);
    detailQaAssert(
        $normalized === ['search' => 'safe search', 'gender' => 'Female', 'page' => 2],
        'Directory return-state normalization failed.'
    );

    $helperSource = file_get_contents(
        dirname(__DIR__) . '/admin/includes/admin_users.php'
    );
    $pageSource = file_get_contents(dirname(__DIR__) . '/admin/user.php');
    $directorySource = file_get_contents(dirname(__DIR__) . '/admin/users.php');
    detailQaAssert(is_string($helperSource) && is_string($pageSource), 'Source QA failed.');

    $detailQueryStart = strpos($helperSource, "'SELECT user_id, full_name, student_id");
    $detailQueryEnd = $detailQueryStart === false
        ? false
        : strpos($helperSource, "LIMIT 1'", $detailQueryStart);
    $detailQuery = $detailQueryStart === false || $detailQueryEnd === false
        ? ''
        : substr($helperSource, $detailQueryStart, $detailQueryEnd - $detailQueryStart);
    foreach ([
        'password',
        'security_answer',
        'security_question',
        'auth_version',
        'account_control_version',
        'remember_tokens',
        'password_recovery_requests',
        'journal',
        'safety',
        'feedback',
        'gender',
        'birth_year',
    ] as $forbidden) {
        detailQaAssert(
            stripos($detailQuery, $forbidden) === false,
            'Detail query contains forbidden field or source.'
        );
    }

    detailQaAssert(
        is_string($directorySource)
            && str_contains($directorySource, 'View account')
            && str_contains($directorySource, "\$student['user_id']"),
        'Directory navigation integration is missing the server-loaded Student ID.'
    );
    detailQaAssert(
        !str_contains($pageSource, '<form method="POST"')
            || substr_count($pageSource, '<form method="POST"') === 1,
        'Unexpected mutation form exists on the detail page.'
    );
    detailQaAssert(
        substr_count($pageSource, '<form method="POST"') === 1
            && str_contains($pageSource, "adminUrl('logout.php')"),
        'The only POST form must be the shared Admin logout control.'
    );
    detailQaAssert(
        str_contains($pageSource, "admin_auth_bootstrap.php")
            && !str_contains($pageSource, 'requireSuperAdmin('),
        'Admin/Super Admin read authorization is incorrect.'
    );

    $after = $conn->query(
        'SELECT COUNT(*) AS user_count,
                COALESCE(SUM(auth_version), 0) AS auth_sum,
                COALESCE(SUM(account_control_version), 0) AS control_sum
         FROM users'
    )->fetch_assoc();
    $afterRememberCount = (int)$conn->query('SELECT COUNT(*) AS total FROM remember_tokens')
        ->fetch_assoc()['total'];
    $afterRecoveryCount = (int)$conn->query(
        'SELECT COUNT(*) AS total FROM password_recovery_requests'
    )->fetch_assoc()['total'];

    detailQaAssert($before === $after, 'Read-only QA changed Student state or versions.');
    detailQaAssert(
        $beforeRememberCount === $afterRememberCount,
        'Read-only QA changed Remember Me rows.'
    );
    detailQaAssert(
        $beforeRecoveryCount === $afterRecoveryCount,
        'Read-only QA changed recovery rows.'
    );

    echo "Admin Student account-detail QA passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Admin Student account-detail QA failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

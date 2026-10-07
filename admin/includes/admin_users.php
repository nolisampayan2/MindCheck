<?php
declare(strict_types=1);

const ADMIN_USERS_PER_PAGE = 20;
const ADMIN_USERS_MAX_SEARCH_LENGTH = 100;

/** @return list<string> */
function adminUserGenderFilters(): array
{
    return ['All', 'Male', 'Female', 'Non-binary', 'Prefer not to say', 'Not provided'];
}

/** @return array{search:string,gender:string,page:int} */
function normalizeAdminUserListParameters(array $input): array
{
    $searchInput = $input['search'] ?? '';
    $search = is_string($searchInput) ? trim($searchInput) : '';

    if (mb_strlen($search, 'UTF-8') > ADMIN_USERS_MAX_SEARCH_LENGTH) {
        $search = mb_substr($search, 0, ADMIN_USERS_MAX_SEARCH_LENGTH, 'UTF-8');
    }

    $genderInput = $input['gender'] ?? 'All';
    $gender = is_string($genderInput) && in_array($genderInput, adminUserGenderFilters(), true)
        ? $genderInput
        : 'All';

    $pageInput = $input['page'] ?? 1;
    $page = is_scalar($pageInput) && preg_match('/^\d+$/D', (string)$pageInput) === 1
        ? max(1, (int)$pageInput)
        : 1;

    return ['search' => $search, 'gender' => $gender, 'page' => $page];
}

function adminEscapeLikeLiteral(string $value): string
{
    return str_replace(
        ['=', '%', '_'],
        ['==', '=%', '=_'],
        $value
    );
}

/**
 * Returns approved account metadata only. This function deliberately does not
 * select credentials, recovery secrets, sessions, journals, emotions, or AI data.
 *
 * @return array{
 *   users:list<array{user_id:int,full_name:string,student_id:string,email:string,gender:?string,birth_year:?int,created_at:string}>,
 *   total:int,
 *   page:int,
 *   per_page:int,
 *   total_pages:int,
 *   first_result:int,
 *   last_result:int
 * }
 */
function fetchAdminUsers(
    mysqli $conn,
    string $search,
    string $genderFilter,
    int $requestedPage,
    int $perPage = ADMIN_USERS_PER_PAGE
): array {
    if (mb_strlen($search, 'UTF-8') > ADMIN_USERS_MAX_SEARCH_LENGTH) {
        throw new InvalidArgumentException('Search input is too long.');
    }

    if (!in_array($genderFilter, adminUserGenderFilters(), true)) {
        throw new InvalidArgumentException('Invalid gender filter.');
    }

    if ($perPage < 1 || $perPage > 100) {
        throw new InvalidArgumentException('Invalid page size.');
    }

    $conditions = [];
    $types = '';
    $parameters = [];

    if ($search !== '') {
        $conditions[] = "(
            full_name LIKE ? ESCAPE '='
            OR student_id LIKE ? ESCAPE '='
            OR email LIKE ? ESCAPE '='
        )";
        $literalSearch = '%' . adminEscapeLikeLiteral($search) . '%';
        $types .= 'sss';
        array_push($parameters, $literalSearch, $literalSearch, $literalSearch);
    }

    if ($genderFilter === 'Not provided') {
        $conditions[] = 'gender IS NULL';
    } elseif ($genderFilter !== 'All') {
        $conditions[] = 'BINARY gender = ?';
        $types .= 's';
        $parameters[] = $genderFilter;
    }

    $whereSql = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

    $countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM users' . $whereSql);
    if ($types !== '') {
        $countStmt->bind_param($types, ...$parameters);
    }
    $countStmt->execute();
    $total = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $perPage;

    $listSql = "SELECT
            user_id,
            full_name,
            student_id,
            email,
            gender,
            birth_year,
            created_at
        FROM users" . $whereSql . "
        ORDER BY created_at DESC, student_id ASC
        LIMIT ? OFFSET ?";

    $listTypes = $types . 'ii';
    $listParameters = [...$parameters, $perPage, $offset];
    $listStmt = $conn->prepare($listSql);
    $listStmt->bind_param($listTypes, ...$listParameters);
    $listStmt->execute();
    $result = $listStmt->get_result();
    $users = [];

    while ($row = $result->fetch_assoc()) {
        $users[] = [
            'user_id' => (int)$row['user_id'],
            'full_name' => (string)$row['full_name'],
            'student_id' => (string)$row['student_id'],
            'email' => (string)$row['email'],
            'gender' => $row['gender'] === null ? null : (string)$row['gender'],
            'birth_year' => $row['birth_year'] === null ? null : (int)$row['birth_year'],
            'created_at' => (string)$row['created_at'],
        ];
    }
    $listStmt->close();

    $firstResult = $total === 0 ? 0 : $offset + 1;
    $lastResult = $total === 0 ? 0 : min($offset + count($users), $total);

    return [
        'users' => $users,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'first_result' => $firstResult,
        'last_result' => $lastResult,
    ];
}

function parseAdminStudentUserId(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/\A[1-9][0-9]*\z/D', $value) !== 1) {
        return null;
    }

    $validated = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    return $validated === false ? null : (int)$validated;
}

/**
 * Returns only fields required by the read-only Admin account-detail page.
 * Credential material, versions, recovery secrets, demographics, and Student
 * content are deliberately excluded. account_control_version is returned only
 * for the hidden stale-action token used by authorized controls.
 *
 * @return array{user_id:int,full_name:string,student_id:string,email:string,created_at:string,account_status:string,security_recovery_status:string,account_control_version:int}|null
 */
function fetchAdminStudentAccountDetail(mysqli $conn, int $userId): ?array
{
    if ($userId < 1) {
        return null;
    }

    $statement = $conn->prepare(
        'SELECT user_id, full_name, student_id, email, created_at,
                account_status, security_recovery_status, account_control_version
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    if (!is_array($row)) {
        return null;
    }

    return [
        'user_id' => (int)$row['user_id'],
        'full_name' => (string)$row['full_name'],
        'student_id' => (string)$row['student_id'],
        'email' => (string)$row['email'],
        'created_at' => (string)$row['created_at'],
        'account_status' => (string)$row['account_status'],
        'security_recovery_status' => (string)$row['security_recovery_status'],
        'account_control_version' => (int)$row['account_control_version'],
    ];
}

/** @return array{label:string,tone:string,available:bool} */
function adminStudentAccountStatusPresentation(mixed $status): array
{
    return match ($status) {
        'active' => ['label' => 'Active', 'tone' => 'positive', 'available' => true],
        'disabled' => ['label' => 'Disabled', 'tone' => 'warning', 'available' => true],
        default => [
            'label' => 'Account state unavailable',
            'tone' => 'neutral',
            'available' => false,
        ],
    };
}

/** @return array{label:string,tone:string,available:bool} */
function adminStudentRecoveryStatusPresentation(mixed $status): array
{
    return match ($status) {
        'configured' => ['label' => 'Configured', 'tone' => 'positive', 'available' => true],
        'reset_required' => [
            'label' => 'Reset required',
            'tone' => 'warning',
            'available' => true,
        ],
        default => [
            'label' => 'Recovery state unavailable',
            'tone' => 'neutral',
            'available' => false,
        ],
    };
}

function adminUserGenderDisplay(?string $gender): string
{
    if ($gender === null) {
        return 'Not provided';
    }

    return $gender === 'Prefer not to say' ? 'Not disclosed' : $gender;
}

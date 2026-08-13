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
 * select IDs, credentials, recovery data, sessions, journals, emotions, or AI data.
 *
 * @return array{
 *   users:list<array{full_name:string,student_id:string,email:string,gender:?string,birth_year:?int,created_at:string}>,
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

function adminUserGenderDisplay(?string $gender): string
{
    if ($gender === null) {
        return 'Not provided';
    }

    return $gender === 'Prefer not to say' ? 'Not disclosed' : $gender;
}

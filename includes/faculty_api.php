<?php

function facultyApiArrayIsList(array $array): bool
{
    if (function_exists('array_is_list')) {
        return array_is_list($array);
    }

    $expectedKey = 0;
    foreach ($array as $key => $value) {
        if ($key !== $expectedKey) {
            return false;
        }
        $expectedKey++;
    }

    return true;
}

function facultyApiUrl(): string
{
    return defined('FACULTY_API_URL') ? (string) FACULTY_API_URL : '';
}

function facultyApiWriteUrl(): string
{
    if (defined('FACULTY_API_WRITE_URL') && trim((string) FACULTY_API_WRITE_URL) !== '') {
        return (string) FACULTY_API_WRITE_URL;
    }

    return facultyApiUrl();
}

function facultyApiCachePath(): string
{
    return __DIR__ . '/../storage/cache/faculty_api_rows.json';
}

function facultyApiReadCache(int $ttlSeconds = 30): ?array
{
    $path = facultyApiCachePath();
    if (!is_file($path)) {
        return null;
    }

    if ($ttlSeconds > 0 && (time() - (int) @filemtime($path)) > $ttlSeconds) {
        return null;
    }

    $decoded = json_decode((string) @file_get_contents($path), true);
    if (!is_array($decoded) || !facultyApiArrayIsList($decoded)) {
        return null;
    }

    return array_values(array_filter($decoded, 'is_array'));
}

function facultyApiReadAnyCache(): ?array
{
    return facultyApiReadCache(0);
}

function facultyApiWriteCache(array $rows): void
{
    $path = facultyApiCachePath();
    $directory = dirname($path);

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }

    @file_put_contents($path, json_encode(array_values(array_filter($rows, 'is_array')), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function facultyApiClearCache(): void
{
    foreach ([
        __DIR__ . '/../storage/cache/faculty_api_rows.json',
    ] as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function facultyApiFetchRows(): array
{
    static $rows = null;
    if (is_array($rows)) {
        return $rows;
    }

    $url = facultyApiUrl();
    if (trim($url) === '') {
        return [];
    }

    if (function_exists('apiCacheRead')) {
        $cached = apiCacheRead('faculty_api_rows', 30);
        if ($cached !== null && facultyApiArrayIsList($cached)) {
            $rows = array_values(array_filter($cached, 'is_array'));
            return $rows;
        }
    }

    $fallbackCached = facultyApiReadCache(30);
    if ($fallbackCached !== null) {
        $rows = $fallbackCached;
        return $rows;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'ignore_errors' => true,
            'header' => "User-Agent: EventManagementSystem/1.0\r\nAccept: application/json,text/plain,*/*\r\n",
        ],
    ]);

    $response = @file_get_contents($url, false, $context);
    if ($response === false || trim($response) === '') {
        $staleCache = facultyApiReadAnyCache();
        if ($staleCache !== null) {
            $rows = $staleCache;
            return $rows;
        }
        return [];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        $staleCache = facultyApiReadAnyCache();
        if ($staleCache !== null) {
            $rows = $staleCache;
            return $rows;
        }
        return [];
    }

    if (facultyApiArrayIsList($decoded)) {
        $rows = array_values(array_filter($decoded, 'is_array'));
        if (function_exists('apiCacheWrite')) {
            apiCacheWrite('faculty_api_rows', $rows);
        }
        facultyApiWriteCache($rows);
        return $rows;
    }

    foreach (['faculty', 'data', 'items', 'results', 'members'] as $key) {
        if (isset($decoded[$key]) && is_array($decoded[$key])) {
            $rows = array_values(array_filter($decoded[$key], 'is_array'));
            if (function_exists('apiCacheWrite')) {
                apiCacheWrite('faculty_api_rows', $rows);
            }
            facultyApiWriteCache($rows);
            return $rows;
        }
    }

    return [];
}

function facultyApiWriteRequest(string $action, array $faculty): array
{
    $url = facultyApiWriteUrl();
    if (trim($url) === '') {
        return [
            'success' => false,
            'message' => 'Faculty sheet write API is not configured.',
        ];
    }

    $payload = [
        'action' => $action,
        'faculty' => $faculty,
    ];

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'timeout' => 20,
            'ignore_errors' => true,
            'header' => implode("\r\n", [
                'Content-Type: application/json',
                'Accept: application/json,text/plain,*/*',
                'User-Agent: EventManagementSystem/1.0',
            ]),
            'content' => json_encode($payload, JSON_UNESCAPED_SLASHES),
        ],
    ]);

    $response = @file_get_contents($url, false, $context);
    if ($response === false) {
        return [
            'success' => false,
            'message' => error_get_last()['message'] ?? 'Faculty sheet API request failed.',
        ];
    }

    $statusCode = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $headerLine) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $headerLine, $matches)) {
                $statusCode = (int) $matches[1];
                break;
            }
        }
    }

    $decoded = json_decode($response, true);
    if (is_array($decoded)) {
        $statusText = strtolower((string) ($decoded['status'] ?? ''));
        $success = (bool) ($decoded['success'] ?? $decoded['ok'] ?? in_array($statusText, ['success', 'ok', 'updated', 'deleted'], true));
        if ($success) {
            facultyApiClearCache();
        }

        return [
            'success' => $success,
            'message' => (string) ($decoded['message'] ?? ($success ? 'Faculty sheet updated.' : 'Faculty sheet API returned an error.')),
            'status_code' => $statusCode,
            'response' => $decoded,
        ];
    }

    $preview = substr(trim($response), 0, 180);
    $plainPreview = trim(preg_replace('/\s+/', ' ', strip_tags($preview)) ?? $preview);

    return [
        'success' => false,
        'message' => 'Faculty sheet API did not return JSON success for the write request.'
            . ($plainPreview !== '' ? ' Response: ' . $plainPreview : ''),
        'status_code' => $statusCode,
        'preview' => $preview,
    ];
}

function facultyApiColumns(array $rows): array
{
    $columns = [];

    foreach ($rows as $row) {
        foreach ($row as $key => $value) {
            if (!in_array($key, $columns, true)) {
                $columns[] = $key;
            }
        }
    }

    return $columns;
}

function facultyApiNormalizedValue(mixed $value): string
{
    return strtolower(trim((string) $value));
}

function facultyApiNormalizedPhone(mixed $value): string
{
    return preg_replace('/\D+/', '', (string) $value);
}

function facultyApiNormalizedName(mixed $value): string
{
    $name = strtolower(trim((string) $value));
    $name = preg_replace('/[^a-z0-9]+/', ' ', $name) ?? $name;
    return trim(preg_replace('/\s+/', ' ', $name) ?? $name);
}

function facultyApiExtractEmail(array $row): string
{
    foreach (['email', 'email_id', 'mail'] as $key) {
        if (!empty($row[$key])) {
            return trim((string) $row[$key]);
        }
    }

    return '';
}

function facultyApiRowDisplayName(array $row): string
{
    return trim((string) ($row['name'] ?? ($row['full_name'] ?? '')));
}

function facultyApiRowDepartment(array $row): string
{
    return trim((string) ($row['department'] ?? ''));
}

function facultyApiRowPhone(array $row): string
{
    foreach (['mobile', 'phone', 'contact', 'mobile_no'] as $key) {
        if (!empty($row[$key])) {
            return trim((string) $row[$key]);
        }
    }

    return '';
}

function facultyApiDeletedIdentityKey(string $name, string $email, string $phone): string
{
    return facultyApiNormalizedName($name) . '|'
        . facultyApiNormalizedValue($email) . '|'
        . facultyApiNormalizedPhone($phone);
}

function facultyApiDeletedIdentityKeyForRow(array $row): string
{
    return facultyApiDeletedIdentityKey(
        facultyApiRowDisplayName($row),
        facultyApiExtractEmail($row),
        facultyApiRowPhone($row)
    );
}

function facultyApiDeletedIdentityKeyForUser(array $user): string
{
    return facultyApiDeletedIdentityKey(
        (string) ($user['full_name'] ?? ($user['name'] ?? '')),
        (string) ($user['email'] ?? ''),
        (string) ($user['phone'] ?? ($user['mobile'] ?? ''))
    );
}

function facultyApiIgnoreDeletedFaculty(array $faculty): void
{
    $state = facultyApiReadState();
    if (!isset($state['deleted']) || !is_array($state['deleted'])) {
        $state['deleted'] = [];
    }

    $key = facultyApiDeletedIdentityKeyForUser($faculty);
    if ($key !== '||') {
        $state['deleted'][$key] = [
            'name' => (string) ($faculty['full_name'] ?? ($faculty['name'] ?? '')),
            'email' => (string) ($faculty['email'] ?? ''),
            'phone' => (string) ($faculty['phone'] ?? ($faculty['mobile'] ?? '')),
            'deleted_at' => gmdate('c'),
        ];
        facultyApiWriteState($state);
    }
}

function facultyApiUnignoreDeletedFaculty(array $faculty): void
{
    $state = facultyApiReadState();
    if (!isset($state['deleted']) || !is_array($state['deleted'])) {
        return;
    }

    unset($state['deleted'][facultyApiDeletedIdentityKeyForUser($faculty)]);
    facultyApiWriteState($state);
}

function facultyApiRowIsDeleted(array $row): bool
{
    $state = facultyApiReadState();
    $deletedFaculty = isset($state['deleted']) && is_array($state['deleted']) ? $state['deleted'] : [];
    $deletedKey = facultyApiDeletedIdentityKeyForRow($row);

    return $deletedKey !== '||' && isset($deletedFaculty[$deletedKey]);
}

function facultyApiSlugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? $value;
    $value = trim($value, '_');

    return $value !== '' ? $value : 'faculty';
}

function facultyApiUniqueUsername(mysqli $conn, string $base): string
{
    $base = facultyApiSlugify($base);
    $candidate = $base;
    $suffix = 1;

    while (true) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        if (!$stmt) {
            return $candidate;
        }

        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $result = $stmt->get_result();
        $exists = $result instanceof mysqli_result && $result->num_rows > 0;
        $stmt->close();

        if (!$exists) {
            return $candidate;
        }

        $suffix++;
        $candidate = $base . '_' . $suffix;
    }
}

function facultyApiUniqueEmail(mysqli $conn, string $preferredEmail, string $username): string
{
    $preferredEmail = trim($preferredEmail);
    if ($preferredEmail !== '') {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $preferredEmail);
            $stmt->execute();
            $result = $stmt->get_result();
            $exists = $result instanceof mysqli_result && $result->num_rows > 0;
            $stmt->close();

            if (!$exists) {
                return $preferredEmail;
            }
        }
    }

    $base = facultyApiSlugify($username);
    $candidate = $base . '@faculty.local';
    $suffix = 1;

    while (true) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        if (!$stmt) {
            return $candidate;
        }

        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $result = $stmt->get_result();
        $exists = $result instanceof mysqli_result && $result->num_rows > 0;
        $stmt->close();

        if (!$exists) {
            return $candidate;
        }

        $suffix++;
        $candidate = $base . '_' . $suffix . '@faculty.local';
    }
}

function facultyApiFindExistingUserId(mysqli $conn, array $row): int
{
    $email = facultyApiExtractEmail($row);
    if ($email !== '') {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $match = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
            $stmt->close();

            if ($match) {
                return (int) ($match['id'] ?? 0);
            }
        }
    }

    $fullName = facultyApiNormalizedName(facultyApiRowDisplayName($row));
    $department = facultyApiNormalizedValue(facultyApiRowDepartment($row));
    $phone = facultyApiNormalizedPhone(facultyApiRowPhone($row));
    $result = $conn->query("SELECT id, full_name, department, phone FROM users WHERE role = 'faculty'");

    if (!$result instanceof mysqli_result) {
        return 0;
    }

    while ($user = $result->fetch_assoc()) {
        $userName = facultyApiNormalizedName($user['full_name'] ?? '');
        $userDepartment = facultyApiNormalizedValue($user['department'] ?? '');
        $userPhone = facultyApiNormalizedPhone($user['phone'] ?? '');

        if ($fullName !== '' && $userName === $fullName) {
            if ($department === '' || $userDepartment === '' || $department === $userDepartment) {
                return (int) ($user['id'] ?? 0);
            }
        }

        if ($phone !== '' && $userPhone !== '' && $phone === $userPhone) {
            return (int) ($user['id'] ?? 0);
        }
    }

    return 0;
}

function facultyApiEnsureLocalUsers(mysqli $conn): int
{
    if (!tableExists($conn, 'users')) {
        return 0;
    }

    $state = facultyApiReadState();
    $deletedFaculty = isset($state['deleted']) && is_array($state['deleted']) ? $state['deleted'] : [];
    $rows = facultyApiFetchRows();
    $synced = 0;

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $deletedKey = facultyApiDeletedIdentityKeyForRow($row);
        if ($deletedKey !== '||' && isset($deletedFaculty[$deletedKey])) {
            continue;
        }

        $name = facultyApiRowDisplayName($row);
        if ($name === '') {
            continue;
        }

        $department = facultyApiRowDepartment($row);
        $phone = facultyApiRowPhone($row);
        $userId = facultyApiFindExistingUserId($conn, $row);

        if ($userId > 0) {
            if (function_exists('columnExists') && columnExists($conn, 'users', 'faculty_manual_override')) {
                $overrideStmt = $conn->prepare("SELECT faculty_manual_override FROM users WHERE id = ? AND role = 'faculty' LIMIT 1");
                if ($overrideStmt) {
                    $overrideStmt->bind_param("i", $userId);
                    $overrideStmt->execute();
                    $overrideResult = $overrideStmt->get_result();
                    $overrideRow = $overrideResult instanceof mysqli_result ? $overrideResult->fetch_assoc() : null;
                    $overrideStmt->close();

                    if (!empty($overrideRow['faculty_manual_override'])) {
                        continue;
                    }
                }
            }

            $email = facultyApiExtractEmail($row);
            $updateFields = "full_name = ?, department = ?, phone = ?, role = 'faculty', is_active = 1";
            $params = [$name, $department, $phone];
            $types = "sss";

            if ($email !== '') {
                $updateFields .= ", email = ?";
                $params[] = $email;
                $types .= "s";
            }

            $params[] = $userId;
            $types .= "i";
            $stmt = $conn->prepare("UPDATE users SET {$updateFields} WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $stmt->close();
                $synced++;
            }
            continue;
        }

        $username = facultyApiUniqueUsername($conn, $name);
        $email = facultyApiUniqueEmail($conn, facultyApiExtractEmail($row), $username);
        $passwordHash = defined('DEMO_PASSWORD_HASH') ? (string) DEMO_PASSWORD_HASH : (defined('ADMIN_PASSWORD_HASH') ? (string) ADMIN_PASSWORD_HASH : password_hash('1234', PASSWORD_DEFAULT));

        $stmt = $conn->prepare(
            "INSERT INTO users (username, email, password, full_name, department, phone, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 'faculty', 1)"
        );
        if ($stmt) {
            $stmt->bind_param("ssssss", $username, $email, $passwordHash, $name, $department, $phone);
            $stmt->execute();
            $stmt->close();
            $synced++;
        }
    }

    return $synced;
}

function facultyApiFindRowForUser(array $user): ?array
{
    $rows = facultyApiFetchRows();
    if ($rows === []) {
        return null;
    }

    $userEmail = facultyApiNormalizedValue($user['email'] ?? '');
    $userUsername = facultyApiNormalizedValue($user['username'] ?? '');
    $userPhone = facultyApiNormalizedPhone($user['phone'] ?? '');
    $userDepartment = facultyApiNormalizedValue($user['department'] ?? '');
    $userFullName = facultyApiNormalizedName($user['full_name'] ?? '');

    foreach ($rows as $row) {
        $rowEmail = facultyApiNormalizedValue(facultyApiExtractEmail($row));
        if ($userEmail !== '' && $rowEmail !== '' && $userEmail === $rowEmail) {
            return $row;
        }
    }

    foreach ($rows as $row) {
        $rowName = facultyApiNormalizedName($row['name'] ?? ($row['full_name'] ?? ''));
        $rowDepartment = facultyApiNormalizedValue($row['department'] ?? '');
        if ($userFullName !== '' && $rowName === $userFullName) {
            if ($userDepartment === '' || $rowDepartment === '' || $rowDepartment === $userDepartment) {
                return $row;
            }
        }
    }

    foreach ($rows as $row) {
        $rowUsername = facultyApiNormalizedValue($row['username'] ?? ($row['user_name'] ?? ($row['login_id'] ?? '')));
        if ($userUsername !== '' && $rowUsername !== '' && $rowUsername === $userUsername) {
            return $row;
        }
    }

    foreach ($rows as $row) {
        $rowPhone = facultyApiNormalizedPhone($row['mobile'] ?? ($row['phone'] ?? ($row['contact'] ?? '')));
        if ($userPhone !== '' && $rowPhone !== '' && $rowPhone === $userPhone) {
            return $row;
        }
    }

    return null;
}

function facultyApiEmailForUser(array $user): string
{
    $row = facultyApiFindRowForUser($user);
    if (!$row) {
        return '';
    }

    return facultyApiExtractEmail($row);
}

function facultyApiProfileForUser(array $user): array
{
    $row = facultyApiFindRowForUser($user);
    return is_array($row) ? $row : [];
}

function facultyApiDisplayNameForUser(array $user): string
{
    $profile = facultyApiProfileForUser($user);
    $name = trim((string) ($profile['name'] ?? ($profile['full_name'] ?? '')));
    if ($name !== '') {
        return ucwords(strtolower($name));
    }

    return trim((string) ($user['full_name'] ?? ($user['username'] ?? '')));
}

function facultyApiDepartmentForUser(array $user): string
{
    $profile = facultyApiProfileForUser($user);
    $department = trim((string) ($profile['department'] ?? ''));
    if ($department !== '') {
        return $department;
    }

    return trim((string) ($user['department'] ?? ''));
}

function facultyApiPhoneForUser(array $user): string
{
    $profile = facultyApiProfileForUser($user);
    foreach (['mobile', 'phone', 'contact', 'mobile_no'] as $key) {
        if (!empty($profile[$key])) {
            return trim((string) $profile[$key]);
        }
    }

    return '';
}

function facultyApiDecorateUser(array $user): array
{
    $user['full_name'] = facultyApiDisplayNameForUser($user);
    $user['department'] = facultyApiDepartmentForUser($user);
    $user['email'] = facultyApiEmailForUser($user);
    $user['phone'] = facultyApiPhoneForUser($user);

    return $user;
}

function facultyApiLinkedUsers(mysqli $conn, bool $activeOnly = true): array
{
    $sql = "SELECT id, username, full_name, department, email, phone, is_active
            FROM users
            WHERE role = 'faculty'";

    if ($activeOnly) {
        $sql .= " AND is_active = 1";
    }

    $sql .= " ORDER BY username ASC";

    $result = $conn->query($sql);
    if (!$result instanceof mysqli_result) {
        return [];
    }

    $users = [];
    while ($row = $result->fetch_assoc()) {
        $profile = facultyApiProfileForUser($row);
        if ($profile === []) {
            continue;
        }

        $users[] = facultyApiDecorateUser($row);
    }

    usort($users, static function (array $a, array $b): int {
        return strcasecmp((string) ($a['full_name'] ?? ''), (string) ($b['full_name'] ?? ''));
    });

    return $users;
}

function facultyApiStatePath(): string
{
    return __DIR__ . '/../storage/cache/faculty_api_state.json';
}

function facultyApiEnsureStateDirectory(): void
{
    $directory = dirname(facultyApiStatePath());

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }
}

function facultyApiReadState(): array
{
    facultyApiEnsureStateDirectory();
    $path = facultyApiStatePath();

    if (!is_file($path)) {
        return ['ignored' => []];
    }

    $decoded = json_decode((string) @file_get_contents($path), true);

    if (!is_array($decoded)) {
        return ['ignored' => []];
    }

    if (!isset($decoded['ignored']) || !is_array($decoded['ignored'])) {
        $decoded['ignored'] = [];
    }
    if (!isset($decoded['deleted']) || !is_array($decoded['deleted'])) {
        $decoded['deleted'] = [];
    }

    return $decoded;
}

function facultyApiWriteState(array $state): void
{
    facultyApiEnsureStateDirectory();
    @file_put_contents(
        facultyApiStatePath(),
        json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
    );
}

function facultyApiIdentityKey(?string $username, ?string $email): string
{
    return strtolower(trim((string) $username)) . '|' . strtolower(trim((string) $email));
}

function facultyApiIgnoreIdentity(?string $username, ?string $email): void
{
    $state = facultyApiReadState();
    $state['ignored'][facultyApiIdentityKey($username, $email)] = true;
    facultyApiWriteState($state);
}

function facultyApiUnignoreIdentity(?string $username, ?string $email): void
{
    $state = facultyApiReadState();
    unset($state['ignored'][facultyApiIdentityKey($username, $email)]);
    facultyApiWriteState($state);
}

function syncFacultyUsersFromApi(mysqli $conn, bool $force = false): array
{
    $state = facultyApiReadState();
    $apiUrl = facultyApiUrl();
    $synced = $apiUrl !== '' ? facultyApiEnsureLocalUsers($conn) : 0;

    return [
        'success' => $apiUrl !== '',
        'status' => $apiUrl !== '' ? 'configured' : 'disabled',
        'synced' => $synced,
        'ignored' => count($state['ignored']),
        'api_url' => $apiUrl,
        'message' => $apiUrl !== ''
            ? ($synced > 0 ? 'Faculty API records synced into local users.' : 'Faculty API URL is configured. No new faculty records needed syncing right now.')
            : 'Faculty API sync is currently disabled in this project.',
        'forced' => $force,
    ];
}
?>

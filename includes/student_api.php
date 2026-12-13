<?php

function apiCacheBasePath(string $name): string
{
    return __DIR__ . '/../storage/cache/' . $name . '.json';
}

function apiCacheEnsureDirectory(): void
{
    $directory = dirname(apiCacheBasePath('placeholder'));

    if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }
}

function apiCacheRead(string $name, int $ttlSeconds): ?array
{
    apiCacheEnsureDirectory();
    $path = apiCacheBasePath($name);

    if (!is_file($path)) {
        return null;
    }

    if ((time() - (int) @filemtime($path)) > $ttlSeconds) {
        return null;
    }

    $decoded = json_decode((string) @file_get_contents($path), true);

    return is_array($decoded) ? $decoded : null;
}

function apiCacheWrite(string $name, array $payload): void
{
    apiCacheEnsureDirectory();
    @file_put_contents(
        apiCacheBasePath($name),
        json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
    );
}

function fetchApiJson(string $url, ?string $cacheKey = null, int $ttlSeconds = 30): array
{
    if (trim($url) === '') {
        return [];
    }

    if ($cacheKey !== null) {
        $cached = apiCacheRead($cacheKey, $ttlSeconds);
        if ($cached !== null) {
            return $cached;
        }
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
        return [];
    }

    $decoded = json_decode($response, true);

    if (!is_array($decoded)) {
        return [];
    }

    if ($cacheKey !== null) {
        apiCacheWrite($cacheKey, $decoded);
    }

    return $decoded;
}

function normalizeStudentApiRecord(array $row): array
{
    return [
        'student_id_unique' => trim((string) ($row['roll_no'] ?? $row['student_id'] ?? '')),
        'full_name' => trim((string) ($row['name'] ?? '')),
        'email' => trim((string) ($row['email'] ?? '')),
        'phone' => trim((string) ($row['mobile'] ?? $row['phone'] ?? '')),
        'department' => trim((string) ($row['college'] ?? $row['department'] ?? '')),
        'semester' => '',
        'roll_number' => trim((string) ($row['roll_no'] ?? '')),
        'is_active' => 1,
        'event_name' => trim((string) ($row['event'] ?? '')),
        'source' => 'student_api',
    ];
}

function getStudentApiStudents(): array
{
    static $students = null;
    if (is_array($students)) {
        return $students;
    }

    $rows = fetchApiJson(defined('STUDENT_API_URL') ? STUDENT_API_URL : '', 'student_api_rows');
    $students = [];

    foreach ($rows as $row) {
        if (is_array($row)) {
            $students[] = normalizeStudentApiRecord($row);
        }
    }

    return $students;
}
?>

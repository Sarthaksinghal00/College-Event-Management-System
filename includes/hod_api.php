<?php

function hodApiArrayIsList(array $array): bool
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

function hodApiUrl(): string
{
    return defined('HOD_API_URL') ? (string) HOD_API_URL : '';
}

function hodApiFetchRows(): array
{
    $url = hodApiUrl();
    if (trim($url) === '') {
        return [];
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

    if (hodApiArrayIsList($decoded)) {
        return array_values(array_filter($decoded, 'is_array'));
    }

    foreach (['hod', 'hods', 'data', 'items', 'results', 'members'] as $key) {
        if (isset($decoded[$key]) && is_array($decoded[$key])) {
            return array_values(array_filter($decoded[$key], 'is_array'));
        }
    }

    return [];
}

function hodApiColumns(array $rows): array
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

<?php

declare(strict_types=1);

$envPath = dirname(__DIR__).DIRECTORY_SEPARATOR.'.env';
if (! is_file($envPath)) {
    return;
}

foreach (file($envPath, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
        continue;
    }
    [$name, $value] = explode('=', $line, 2);
    $name = trim($name);
    if ($name === '' || ! preg_match('/^[A-Z][A-Z0-9_]*$/', $name)) {
        continue;
    }
    $value = trim($value);
    if ($value !== '' && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
        $value = substr($value, 1, -1);
    }
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

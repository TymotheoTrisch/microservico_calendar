<?php

declare(strict_types=1);

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php filter-public-openapi.php <input> <output>\n");
    exit(1);
}

[$script, $inputPath, $outputPath] = $argv;

$lines = file($inputPath, FILE_IGNORE_NEW_LINES);

if ($lines === false) {
    fwrite(STDERR, "Unable to read OpenAPI source: {$inputPath}\n");
    exit(1);
}

$output = [];
$skipPath = false;
$skipAdminTag = false;
$skipAdminSecurityScheme = false;
$inTags = false;
$inSecuritySchemes = false;

foreach ($lines as $index => $line) {
    $nextLine = $lines[$index + 1] ?? null;

    if (str_starts_with($line, 'tags:')) {
        $inTags = true;
    } elseif ($inTags && preg_match('/^[a-zA-Z][^:]*:/', $line) === 1) {
        $inTags = false;
    }

    if (str_starts_with($line, '  securitySchemes:')) {
        $inSecuritySchemes = true;
    } elseif ($inSecuritySchemes && preg_match('/^  [A-Za-z0-9_]+:/', $line) === 1 && ! str_starts_with($line, '  securitySchemes:')) {
        $inSecuritySchemes = false;
    }

    if (preg_match('/^  \/api\/admin(?:\/|:)/', $line) === 1) {
        $skipPath = true;
        continue;
    }

    if ($skipPath) {
        if (preg_match('/^  \//', $line) === 1 || str_starts_with($line, 'components:')) {
            $skipPath = false;
        } else {
            continue;
        }
    }

    if ($inTags && preg_match('/^  - name: Admin$/', $line) === 1) {
        $skipAdminTag = true;
        continue;
    }

    if ($skipAdminTag) {
        if (preg_match('/^  - name: /', $line) === 1 || preg_match('/^[a-zA-Z][^:]*:/', $line) === 1) {
            $skipAdminTag = false;
        } else {
            continue;
        }
    }

    if ($inSecuritySchemes && preg_match('/^    adminSessionAuth:/', $line) === 1) {
        $skipAdminSecurityScheme = true;
        continue;
    }

    if ($skipAdminSecurityScheme) {
        if (preg_match('/^    [A-Za-z0-9_]+:/', $line) === 1 || preg_match('/^  [A-Za-z0-9_]+:/', $line) === 1) {
            $skipAdminSecurityScheme = false;
        } else {
            continue;
        }
    }

    $output[] = $line;
}

if (file_put_contents($outputPath, implode("\n", $output)."\n") === false) {
    fwrite(STDERR, "Unable to write public OpenAPI: {$outputPath}\n");
    exit(1);
}

<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class PWE_Multilang_GF_Importer_CSV
{
    public const MAX_ROWS = 200;
    public const MAX_BYTES = 2097152;

    public static function parse(string $path, string $delimiter, bool $header): array
    {
        if (!in_array($delimiter, [',', ';', "\t"], true)) {
            throw new RuntimeException('Nieprawidłowy separator.');
        }
        $contents = file_get_contents($path);
        if ($contents === false || strlen($contents) > self::MAX_BYTES) {
            throw new RuntimeException('Nie można odczytać pliku lub przekracza on 2 MB.');
        }
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        if (strpos($contents, "\0") !== false || !preg_match('//u', $contents)) {
            throw new RuntimeException('Zapisz CSV w kodowaniu UTF-8.');
        }
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $contents);
        rewind($stream);
        $rows = [];
        $headers = null;
        $record = 0;
        try {
            while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                $record++;
                if (count($row) === 1 && trim((string) $row[0]) === '') {
                    continue;
                }
                if ($headers === null) {
                    if (count($row) > 200) {
                        throw new RuntimeException('Plik może mieć maksymalnie 200 kolumn.');
                    }
                    $headers = $header ? $row : array_map(static fn($i) => 'Kolumna ' . $i, range(1, count($row)));
                    if ($header) {
                        continue;
                    }
                }
                if (count($row) !== count($headers)) {
                    throw new RuntimeException('Rekord ' . $record . ': liczba kolumn różni się od nagłówka. Sprawdź separator i cudzysłowy.');
                }
                $rows[] = ['number' => $record, 'values' => $row];
                if (count($rows) > self::MAX_ROWS) {
                    throw new RuntimeException('Maksymalnie ' . self::MAX_ROWS . ' wierszy na import. Podziel plik na mniejsze części.');
                }
            }
        } finally {
            fclose($stream);
        }
        if (!$rows) {
            throw new RuntimeException('Plik nie zawiera danych do importu.');
        }
        return ['headers' => $headers, 'rows' => $rows];
    }

    public static function fields(array $form): array
    {
        $result = [];
        $supported = ['text', 'textarea', 'email', 'phone', 'website', 'number', 'date', 'time', 'hidden', 'select', 'radio', 'name', 'address', 'checkbox'];
        foreach ($form['fields'] ?? [] as $field) {
            if (!in_array($field->type, $supported, true) || !empty($field->displayOnly)) {
                continue;
            }
            $label = (string) ($field->label ?: $field->adminLabel ?: $field->id);
            if (in_array($field->type, ['name', 'address', 'checkbox'], true)) {
                foreach ($field->inputs ?? [] as $input) {
                    if (empty($input['isHidden'])) {
                        $result[(string) $input['id']] = $label . ' — ' . $input['label'];
                    }
                }
            } else {
                $result[(string) $field->id] = $label;
            }
        }
        return $result;
    }

    public static function mapping(array $incoming, array $fields, int $columns): array
    {
        $mapping = [];
        foreach ($incoming as $column => $field) {
            if ($field === '') {
                continue;
            }
            if (!ctype_digit((string) $column) || (int) $column >= $columns || !is_string($field) || !isset($fields[$field])) {
                throw new RuntimeException('Nieprawidłowe przypisanie kolumn do pól.');
            }
            if (in_array($field, $mapping, true)) {
                throw new RuntimeException('Jedno pole formularza można przypisać tylko do jednej kolumny.');
            }
            $mapping[(int) $column] = $field;
        }
        if (!$mapping) {
            throw new RuntimeException('Przypisz przynajmniej jedną kolumnę do pola formularza.');
        }
        return $mapping;
    }
}

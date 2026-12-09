<?php
// Run with: php modules/gf-importer/tests/csv-test.php

define('ABSPATH', __DIR__);
require_once dirname(__DIR__) . '/core/csv.php';

function check(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function rejects(callable $callback): void {
    try { $callback(); } catch (RuntimeException $e) { return; }
    throw new RuntimeException('Expected rejection');
}
$path = tempnam(sys_get_temp_dir(), 'gfi-test-');
try {
    file_put_contents($path, "\xEF\xBB\xBFImię;Opis\r\nŁukasz;\"Treść; z separatorem\nDruga linia\"\r\n\r\n");
    $data = PWE_Multilang_GF_Importer_CSV::parse($path, ';', true);
    check($data['headers'] === ['Imię', 'Opis'], 'BOM/header');
    check(count($data['rows']) === 1, 'Blank lines');
    check($data['rows'][0]['values'][1] === "Treść; z separatorem\nDruga linia", 'Quoted multiline');
    file_put_contents($path, "Anna,a@example.com\nJan,j@example.com\n");
    $data = PWE_Multilang_GF_Importer_CSV::parse($path, ',', false);
    check(count($data['rows']) === 2 && $data['rows'][0]['values'][0] === 'Anna', 'No header');
    file_put_contents($path, "A\tB\n1\t2\n");
    check(count(PWE_Multilang_GF_Importer_CSV::parse($path, "\t", true)['headers']) === 2, 'Tab');
    file_put_contents($path, "A;B\n1;2;3\n");
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::parse($path, ';', true));
    file_put_contents($path, "A\n" . str_repeat("x\n", 201));
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::parse($path, ';', true));
    file_put_contents($path, "A\n\xFF\n");
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::parse($path, ';', true));
    $form = ['fields' => [
        (object) ['id' => 1, 'type' => 'text', 'label' => 'Firma'],
        (object) ['id' => 2, 'type' => 'name', 'label' => 'Osoba', 'inputs' => [['id' => '2.3', 'label' => 'Imię'], ['id' => '2.6', 'label' => 'Nazwisko']]],
        (object) ['id' => 3, 'type' => 'fileupload', 'label' => 'Plik'],
    ]];
    $fields = PWE_Multilang_GF_Importer_CSV::fields($form);
    check(isset($fields['2.3']) && !isset($fields[3]), 'Compound/unsupported fields');
    check(PWE_Multilang_GF_Importer_CSV::mapping(['2.3', '1', ''], $fields, 3) === ['2.3', '1'], 'Mapping');
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::mapping(['1', '1'], $fields, 2));
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::mapping(['form_id'], $fields, 1));
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::mapping([9 => '1'], $fields, 1));
    rejects(fn() => PWE_Multilang_GF_Importer_CSV::mapping([''], $fields, 1));
    echo "CSV and mapping checks passed.\n";
} finally {
    unlink($path);
}

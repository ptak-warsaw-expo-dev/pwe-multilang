<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/core/csv.php';
require_once __DIR__ . '/core/admin-page.php';

final class PWE_Multilang_GF_Importer
{
    public const PAGE_SLUG = 'pwe-multilang-gf-importer';

    public static function init(): void
    {
        add_action('admin_post_pwe_gf_importer_upload', [self::class, 'upload']);
        add_action('admin_post_pwe_gf_importer_import', [self::class, 'import']);
    }

    private static function guard(string $action): void
    {
        if (!PWE_Multilang_Admin_Access::is_allowed() || !PWE_Multilang_Module_Registry::is_enabled('gf_importer')) {
            wp_die('Brak dostępu.', '', ['response' => 403]);
        }
        check_admin_referer($action);
        if (!class_exists('GFAPI')) {
            wp_die('Gravity Forms API jest niedostępne.');
        }
    }

    public static function key(string $token): string
    {
        return 'pwe_gfi_' . get_current_user_id() . '_' . $token;
    }

    public static function token(): string
    {
        $token = $_REQUEST['import_token'] ?? '';
        return is_string($token) && preg_match('/^[a-f0-9]{32}$/D', $token) ? $token : '';
    }

    private static function redirect(string $token): void
    {
        wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG, 'import_token' => $token], admin_url('admin.php')));
        exit;
    }

    public static function upload(): void
    {
        self::guard('pwe_gf_importer_upload');
        $token = bin2hex(random_bytes(16));
        try {
            $form = GFAPI::get_form(absint($_POST['form_id'] ?? 0));
            if (!$form || !empty($form['is_trash']) || !PWE_Multilang_GF_Importer_CSV::fields($form)) {
                throw new RuntimeException('Wybierz formularz z obsługiwanymi polami.');
            }
            $file = $_FILES['csv_file'] ?? [];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
                throw new RuntimeException('Nie udało się przesłać pliku CSV. Sprawdź limit przesyłania plików.');
            }
            if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv' || filesize($file['tmp_name']) > PWE_Multilang_GF_Importer_CSV::MAX_BYTES) {
                throw new RuntimeException('Wybierz plik .csv o wielkości do 2 MB.');
            }
            $separator = $_POST['separator'] ?? ';';
            $data = PWE_Multilang_GF_Importer_CSV::parse($file['tmp_name'], $separator === 'tab' ? "\t" : (string) $separator, !empty($_POST['has_header']));
            $data['form_id'] = (int) $form['id'];
            $data['schema'] = PWE_Multilang_GF_Importer_CSV::fields($form);
            set_transient(self::key($token), $data, HOUR_IN_SECONDS);
        } catch (RuntimeException $e) {
            set_transient(self::key($token), ['error' => $e->getMessage()], HOUR_IN_SECONDS);
        }
        self::redirect($token);
    }

    public static function import(): void
    {
        self::guard('pwe_gf_importer_import');
        $token = self::token();
        $key = self::key($token);
        // Atomic claim: concurrent submits cannot create the same entries twice.
        if ($token === '' || !add_option($key . '_lock', time(), '', false)) {
            wp_die('Ten import jest już przetwarzany. Wróć do GF Importer, aby zobaczyć wynik.');
        }
        $owns_lock = true;
        register_shutdown_function(static function () use ($key, &$owns_lock): void {
            if ($owns_lock) {
                delete_option($key . '_lock');
            }
        });
        try {
            $data = get_transient($key);
            if (!$data || empty($data['rows'])) {
                throw new RuntimeException('Import został już zakończony lub sesja wygasła.');
            }
            $form = GFAPI::get_form($data['form_id']);
            if (!$form || !empty($form['is_trash']) || PWE_Multilang_GF_Importer_CSV::fields($form) !== $data['schema']) {
                throw new RuntimeException('Formularz zmienił się lub został usunięty. Wczytaj CSV ponownie.');
            }
            $incoming = $_POST['mapping'] ?? [];
            $mapping = PWE_Multilang_GF_Importer_CSV::mapping(is_array($incoming) ? wp_unslash($incoming) : [], $data['schema'], count($data['headers']));
            $report = ['created' => 0, 'skipped' => 0, 'errors' => [], 'form_id' => $data['form_id'], 'running' => true];
            // Consume the source before writing; interrupted requests must not replay it.
            if (!set_transient($key, ['report' => $report], HOUR_IN_SECONDS)) {
                throw new RuntimeException('Nie udało się zapisać stanu importu. Spróbuj ponownie.');
            }
            foreach ($data['rows'] as $row) {
                $entry = ['form_id' => $data['form_id'], 'status' => 'active', 'created_by' => get_current_user_id()];
                $has_value = false;
                foreach ($mapping as $column => $field) {
                    $value = sanitize_textarea_field((string) $row['values'][$column]);
                    $entry[$field] = $value;
                    $has_value = $has_value || trim($value) !== '';
                }
                if (!$has_value) {
                    $report['skipped']++;
                } else {
                    $result = GFAPI::add_entry($entry);
                    if (is_wp_error($result)) {
                        $report['errors'][] = 'Rekord ' . $row['number'] . ': ' . $result->get_error_message();
                    } else {
                        $report['created']++;
                    }
                }
                set_transient($key, ['report' => $report], HOUR_IN_SECONDS);
            }
            $report['running'] = false;
            set_transient($key, ['report' => $report], HOUR_IN_SECONDS);
        } catch (RuntimeException $e) {
            if (isset($data['rows'])) {
                $data['error'] = $e->getMessage();
                set_transient($key, $data, HOUR_IN_SECONDS);
            }
        } finally {
            $owns_lock = false;
            delete_option($key . '_lock');
        }
        self::redirect($token);
    }

    public static function render_admin_page(): void
    {
        PWE_Multilang_GF_Importer_Admin::render();
    }
}

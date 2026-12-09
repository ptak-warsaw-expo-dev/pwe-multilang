<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class PWE_Multilang_GF_Importer_Admin
{
    public static function render(): void
    {
        if (!PWE_Multilang_Admin_Access::is_allowed()) {
            return;
        }
        PWE_Multilang_Admin_UI::heroOpen('pwe-multilang-hero', 'gf_importer');
        PWE_Multilang_Admin_UI::cardTitle('Import wpisów z CSV');
        PWE_Multilang_Admin_UI::cardDesc('Wczytaj dane, przypisz kolumny do pól i utwórz nowe wpisy w Gravity Forms.');
        PWE_Multilang_Admin_UI::status('div', 'info', 'dashicons-groups', ' Aktywna grupa: <strong>' . esc_html(PWE_Multilang_Site_Group::label()) . '</strong>');
        PWE_Multilang_Admin_UI::heroClose();
        echo '<div class="pwe-gfi">';
        PWE_Multilang_Admin_UI::cardOpen('pwe-multilang-card');
        if (!class_exists('GFAPI')) {
            PWE_Multilang_Admin_UI::notice('pwe-notice-warning', 'dashicons-warning', 'Gravity Forms API jest niedostępne.');
            PWE_Multilang_Admin_UI::cardClose();
            echo '</div>';
            return;
        }
        $token = PWE_Multilang_GF_Importer::token();
        $data = $token !== '' ? get_transient(PWE_Multilang_GF_Importer::key($token)) : false;
        if ($token !== '' && !$data) {
            PWE_Multilang_Admin_UI::notice('pwe-notice-warning', 'dashicons-clock', 'Sesja importu wygasła. Wczytaj plik ponownie.');
        }
        if (!empty($data['error'])) {
            PWE_Multilang_Admin_UI::notice('pwe-notice-error', 'dashicons-warning', '<span role="alert">' . esc_html($data['error']) . '</span>');
        }
        if (isset($data['report'])) {
            $report = $data['report'];
            PWE_Multilang_Admin_UI::cardTitle(PWE_Multilang_Admin_UI::moduleIcon('entries') . ' Wynik importu');
            echo '<div role="status" class="pwe-gfi-report"><div class="pwe-gfi-stats">';
            foreach (['Utworzono' => (int) $report['created'], 'Pominięto pustych' => (int) $report['skipped'], 'Błędy' => count($report['errors'])] as $label => $count) {
                echo '<div class="pwe-gfi-stat"><strong>' . $count . '</strong><span>' . esc_html($label) . '</span></div>';
            }
            echo '</div>';
            if (!empty($report['running'])) {
                PWE_Multilang_Admin_UI::notice('pwe-notice-warning', 'dashicons-clock', 'Import trwa lub został przerwany. Odśwież stronę, aby sprawdzić wynik. Przed ponownym importem sprawdź wpisy w formularzu.');
            }
            foreach ($report['errors'] as $error) {
                PWE_Multilang_Admin_UI::notice('pwe-notice-error', 'dashicons-warning', esc_html($error));
            }
            echo '<p><a class="pwe-btn pwe-gfi-secondary" href="' . esc_url(admin_url('admin.php?page=gf_entries&id=' . (int) $report['form_id'])) . '">Zobacz wpisy formularza</a></p></div>';
        }
        if (!empty($data['rows'])) {
            self::mapping($token, $data);
        } else {
            self::upload();
        }
        PWE_Multilang_Admin_UI::cardClose();
        echo '</div>';
    }

    private static function upload(): void
    {
        $forms = GFAPI::get_forms();
        if (!$forms) {
            echo '<p>Brak dostępnych formularzy.</p>';
            return;
        }
        PWE_Multilang_Admin_UI::cardTitle(PWE_Multilang_Admin_UI::moduleIcon('gf_importer') . ' Wczytaj plik CSV');
        PWE_Multilang_Admin_UI::cardDesc('Wybierz formularz docelowy i ustaw format pliku. W kolejnym kroku przypiszesz kolumny do pól.');
        echo '<hr class="pwe-divider">';
        ?>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('pwe_gf_importer_upload'); ?>
            <input type="hidden" name="action" value="pwe_gf_importer_upload">
            <div class="pwe-gfi-grid"><div class="pwe-field"><label for="gfi-form">Formularz docelowy</label>
                <select id="gfi-form" name="form_id" required>
                    <option value="">— Wybierz formularz —</option>
                    <?php foreach ($forms as $form) : ?>
                        <option value="<?php echo (int) $form['id']; ?>"><?php echo esc_html('#' . $form['id'] . ' — ' . $form['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="pwe-field pwe-gfi-file"><label for="gfi-file">Plik CSV</label><input id="gfi-file" type="file" name="csv_file" accept=".csv,text/csv" aria-describedby="gfi-file-hint" required><p class="pwe-hint" id="gfi-file-hint">UTF-8 · maks. 2 MB · do 200 wierszy danych</p>
                <p><a class="pwe-btn pwe-gfi-secondary" href="<?php echo esc_url(PWE_MULTILANG_URL . 'modules/gf-importer/assets/examples/przykladowy-import.csv'); ?>" download="przykladowy-import.csv"><span class="dashicons dashicons-download" aria-hidden="true"></span> Pobierz przykładowy CSV</a></p>
                <p class="pwe-hint">Przykład: 2 wpisy, nagłówki i separator średnik (;). Zastąp dane własnymi, a następnie przypisz kolumny do pól formularza.</p>
            </div>
            <div class="pwe-field"><label for="gfi-separator">Separator kolumn</label><select id="gfi-separator" name="separator"><option value=";">Średnik (;)</option><option value=",">Przecinek (,)</option><option value="tab">Tabulator</option></select></div>
            <div class="pwe-gfi-header-option"><label class="pwe-gfi-check" for="gfi-header">
                <?php PWE_Multilang_Admin_UI::checkbox(['type' => 'checkbox', 'id' => 'gfi-header', 'name' => 'has_header', 'value' => '1', 'checked' => 'checked'], 'pwe-checkbox-container', 'span'); ?>
                <span>Pierwszy wiersz zawiera nazwy kolumn</span>
            </label><p class="pwe-hint">Odznacz, jeśli dane zaczynają się już w pierwszym wierszu.</p></div></div>
            <div class="pwe-gfi-actions"><button class="pwe-btn" type="submit"><span class="dashicons dashicons-upload" aria-hidden="true"></span> Wczytaj i przypisz pola</button><span class="pwe-gfi-note">Każdy wiersz utworzy nowy wpis. Bez wysyłania powiadomień.</span></div>
        </form>
        <?php
    }

    private static function mapping(string $token, array $data): void
    {
        $form = GFAPI::get_form($data['form_id']);
        PWE_Multilang_Admin_UI::cardTitle(PWE_Multilang_Admin_UI::moduleIcon('forms') . ' Przypisz kolumny do pól');
        PWE_Multilang_Admin_UI::cardDesc(esc_html($form ? '#' . $form['id'] . ' — ' . $form['title'] : 'Formularz niedostępny'));
        echo '<p class="pwe-gfi-summary">Wiersze do importu: <strong>' . count($data['rows']) . '</strong>. Podgląd pokazuje pierwsze 3 wiersze.</p>';
        echo '<details class="pwe-gfi-help"><summary>Format danych i zasady importu</summary><p>Nieprzypisane kolumny zostaną pominięte. Import zapisuje wartości bez walidacji wymagalności i logiki warunkowej formularza. Daty podawaj jako YYYY-MM-DD, a pola wyboru jako zapisane wartości opcji (checkbox: wartość opcji lub pusta komórka). Pola plików, płatności, listy i wielokrotny wybór nie są obsługiwane.</p></details>';
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('pwe_gf_importer_import'); ?>
            <input type="hidden" name="action" value="pwe_gf_importer_import">
            <input type="hidden" name="import_token" value="<?php echo esc_attr($token); ?>">
            <div class="pwe-gfi-table-wrap" tabindex="0" role="region" aria-label="Mapowanie kolumn CSV"><table class="widefat striped pwe-gfi-table">
                <thead><tr><th>Kolumna CSV</th><th>Przykładowe wartości</th><th>Pole formularza</th></tr></thead>
                <tbody>
                <?php foreach ($data['headers'] as $index => $header) : ?>
                    <tr>
                        <th scope="row"><label for="gfi-map-<?php echo (int) $index; ?>"><?php echo esc_html(($index + 1) . '. ' . $header); ?></label></th>
                        <td><?php foreach (array_slice($data['rows'], 0, 3) as $row) : ?><div class="pwe-gfi-sample"><?php echo esc_html($row['values'][$index]); ?></div><?php endforeach; ?></td>
                        <td class="pwe-field"><select id="gfi-map-<?php echo (int) $index; ?>" name="mapping[<?php echo (int) $index; ?>]">
                            <option value="">— Pomiń kolumnę —</option>
                            <?php foreach ($data['schema'] as $id => $label) : ?>
                                <option value="<?php echo esc_attr((string) $id); ?>"><?php echo esc_html($label . ' (#' . $id . ')'); ?></option>
                            <?php endforeach; ?>
                        </select></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="pwe-gfi-actions"><button class="pwe-btn" type="submit"><span class="dashicons dashicons-database-import" aria-hidden="true"></span> Importuj nowe wpisy</button> <a class="pwe-btn pwe-gfi-secondary" href="<?php echo esc_url(admin_url('admin.php?page=' . PWE_Multilang_GF_Importer::PAGE_SLUG)); ?>">Wczytaj inny plik</a></div>
            <p class="pwe-gfi-note">Podgląd jest dostępny przez godzinę. Ponowne wczytanie tego samego CSV jako nowego importu utworzy kolejne wpisy.</p>
        </form>
        <?php
    }
}

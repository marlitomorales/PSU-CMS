<?php
declare(strict_types=1);

// Plain PHP version of PublicContentController: read-only, no sign-in, for client-ui.

/** A trimmed query string value, or null if missing or empty (as in Laravel). */
function queryText(string $name): mixed
{
    $value = $_GET[$name] ?? null;
    if (is_string($value)) {
        $value = trim($value);
    }
    return $value === '' ? null : $value;
}

/**
 * Validated filters. $rules maps a name to 'text', ['table', 'column'] for an id
 * that must exist, or a list wrapped as ['in' => [...]].
 */
function filters(array $rules): array
{
    $filters = [];
    $errors = [];
    foreach ($rules as $name => $rule) {
        $value = queryText($name);
        if ($value === null) {
            continue;
        }
        if ($rule === 'text') {
            if (!is_string($value) || mb_strlen($value) > 200) {
                $errors[$name] = "The $name field must be text of up to 200 characters.";
            }
        } elseif (isset($rule['in'])) {
            if (!in_array($value, $rule['in'], true)) {
                $errors[$name] = "The selected $name is invalid.";
            }
        } elseif (filter_var($value, FILTER_VALIDATE_INT) === false
            || !value("SELECT 1 FROM {$rule[0]} WHERE {$rule[1]} = ?", [(int) $value])) {
            $errors[$name] = "The selected $name is invalid.";
        }
        $filters[$name] = $value;
    }
    if ($errors) {
        invalid($errors);
    }
    return $filters;
}

function publicUrl(?string $url): string
{
    return str_replace(['/api/media/', '/api/documents/'], ['/api/public/media/', '/api/public/documents/'], (string) $url);
}

function publicAttachment(array $item): array
{
    if (!empty($item['attachment'])) {
        $item['attachment']['url'] = publicUrl($item['attachment']['url']);
    }
    return $item;
}

function newsData(): array
{
    return array_map('publicAttachment', publishedNews());
}

function announcementData(): array
{
    $today = date('Y-m-d');
    $current = array_filter(publishedAnnouncements(), fn (array $a) =>
        ($a['publishedAt'] === '' || $a['publishedAt'] <= $today)
        && ($a['expiresAt'] === '' || $a['expiresAt'] >= $today));

    return array_map('publicAttachment', array_values($current));
}

function eventData(): array
{
    return array_values(array_filter(allEvents(), fn (array $e) => $e['state'] === 'published'));
}

function publicOptions(): never
{
    $categories = fn (string $table) => query("SELECT category_id AS id, name FROM $table ORDER BY name")->fetchAll();
    respond([
        'campuses' => query("SELECT campus_id AS id, name FROM campuses WHERE status = 'active' ORDER BY name")->fetchAll(),
        'newsCategories'         => $categories('news_categories'),
        'announcementCategories' => $categories('announcement_categories'),
        'eventCategories'        => $categories('event_categories'),
    ]);
}

function publicNews(): never
{
    respond(newsData());
}

function publicAnnouncements(): never
{
    respond(announcementData());
}

function publicEvents(): never
{
    respond(eventData());
}

function tableExists(string $table): bool
{
    return (bool) value('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
}

function publicAppearance(): never
{
    $settings = tableExists('site_settings')
        ? query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_KEY_PAIR)
        : [];

    $theme = $settings['theme'] ?? null;
    $primary = $settings['theme_primary'] ?? null;
    $secondary = $settings['theme_secondary'] ?? null;
    $font = $settings['theme_font'] ?? null;

    if (($theme === null || $theme === '') && tableExists('themes')) {
        $active = query('SELECT * FROM themes WHERE is_active = 1 LIMIT 1')->fetch();
        if ($active) {
            $theme = array_search($active['name'], THEME_NAMES, true) ?: 'classic';
            $primary = $primary ?: ($active['primary_color'] ?? null);
            $secondary = $secondary ?: ($active['secondary_color'] ?? null);
            $font = $font ?: (array_search($active['font_family'] ?? '', FONT_LABELS, true) ?: 'inter');
        }
    }

    $oneOf = fn (mixed $value, array $allowed, string $default) => in_array($value, $allowed, true) ? $value : $default;
    $colour = fn (mixed $value, string $default) => is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value)
        ? strtoupper($value) : $default;

    $order = json_decode((string) ($settings['homepage_section_order'] ?? ''), true);
    if (!is_array($order) || count($order) !== count(LAYOUT_SECTIONS)
        || array_diff(LAYOUT_SECTIONS, $order) !== [] || array_diff($order, LAYOUT_SECTIONS) !== []) {
        $order = LAYOUT_SECTIONS;
    }

    respond([
        'site' => [
            'name'     => $settings['university_name'] ?? ($settings['website_name'] ?? 'Pangasinan State University'),
            'address'  => $settings['official_address'] ?? '',
            'phone'    => $settings['contact_number'] ?? '',
            'email'    => $settings['official_email'] ?? '',
            'facebook' => $settings['facebook_url'] ?? '',
            'twitter'  => $settings['twitter_url'] ?? '',
            'logo'     => !empty($settings['logo_media_id'])
                ? '/api/public/media/' . (int) $settings['logo_media_id'] : '',
        ],
        'theme'           => $oneOf($theme, array_keys(THEME_NAMES), 'classic'),
        'theme_primary'   => $colour($primary, '#1E4FA3'),
        'theme_secondary' => $colour($secondary, '#F5B700'),
        'theme_font'      => $oneOf($font, array_keys(FONT_LABELS), 'inter'),
        'header_layout'   => $oneOf($settings['header_layout'] ?? '', ['logo-left', 'logo-center'], 'logo-center'),
        'footer_layout'   => $oneOf($settings['footer_layout'] ?? '', ['three-columns', 'two-columns', 'simple'], 'three-columns'),
        'menu_layout'     => $oneOf($settings['menu_layout'] ?? '', ['primary', 'compact'], 'primary'),
        'homepage_section_order' => array_values($order),
    ]);
}

function publicColleges(): never
{
    $rows = array_values(array_filter(collegeList(['status' => 'active']), fn (array $c) => ($c['status'] ?? '') === 'active'));
    respond(array_map(function (array $c) {
        $c['image'] = publicUrl($c['image'] ?? '');
        return $c;
    }, $rows));
}

function publicStats(): never
{
    $count = fn (string $table) => tableExists($table)
        ? (int) value("SELECT COUNT(*) FROM $table WHERE status = 'active'") : 0;
    respond([
        'colleges'    => $count('colleges'),
        'departments' => $count('departments'),
        'programs'    => $count('programs'),
        'faculty'     => $count('faculty_staff'),
        'campuses'    => $count('campuses'),
    ]);
}

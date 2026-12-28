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

function facultyData(): array
{
    return facultyList(filters([
        'q'          => 'text',
        'college'    => ['colleges', 'college_id'],
        'department' => ['departments', 'department_id'],
        'status'     => ['in' => ['active', 'inactive']],
    ]));
}

function documentData(): array
{
    $rows = documentList(filters(['q' => 'text', 'category' => ['document_categories', 'category_id']]));

    return array_map(function (array $doc) {
        $route = ($doc['accessLevel'] ?? 'public') === 'public' ? 'public' : 'staff';
        $doc['url'] = baseUrl() . "/api/$route/documents/{$doc['id']}";
        return $doc;
    }, $rows);
}

function publicOptions(): never
{
    $settings = query(
        "SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN
         ('theme_preset','theme_primary','theme_secondary','theme_font',
          'header_layout','footer_layout','menu_layout','homepage_section_order')"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $order = json_decode((string) ($settings['homepage_section_order'] ?? ''), true);
    if (!is_array($order) || !$order) {
        $order = LAYOUT_SECTIONS;
    }

    $rows = fn (string $sql) => query($sql)->fetchAll();
    $categories = fn (string $table) => $rows("SELECT category_id AS id, name FROM $table ORDER BY name");
    $active = fn (string $table) => (int) value("SELECT COUNT(*) FROM $table WHERE status = 'active'");

    respond([
        'theme' => [
            'theme'     => $settings['theme_preset'] ?? 'classic',
            'primary'   => $settings['theme_primary'] ?? '',
            'secondary' => $settings['theme_secondary'] ?? '',
            'font'      => $settings['theme_font'] ?? 'inter',
        ],
        'layout' => [
            'header' => $settings['header_layout'] ?? 'logo-center',
            'footer' => $settings['footer_layout'] ?? 'three-columns',
            'menu'   => $settings['menu_layout'] ?? 'primary',
            'order'  => array_values($order),
        ],
        'campuses'    => $rows("SELECT campus_id AS id, name FROM campuses WHERE status = 'active' ORDER BY name"),
        'departments' => $rows("SELECT department_id AS id, name, college_id AS collegeId FROM departments
                                WHERE status = 'active' ORDER BY name"),
        'newsCategories'         => $categories('news_categories'),
        'announcementCategories' => $categories('announcement_categories'),
        'eventCategories'        => $categories('event_categories'),
        'documentCategories'     => $categories('document_categories'),
        'stats' => [
            'colleges'    => $active('colleges'),
            'departments' => $active('departments'),
            'programs'    => $active('programs'),
            'faculty'     => $active('faculty_staff'),
        ],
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

function publicFaculty(): never
{
    respond(facultyData());
}

function publicFacultyShow(int $id): never
{
    $row = query(FACULTY_SELECT . ' WHERE f.faculty_id = ?', [$id])->fetch() ?: fail(404, 'Not found.');
    respond(facultyJson($row));
}

function publicDocuments(): never
{
    respond(documentData());
}

function publicMediaList(): never
{
    $rows = mediaList(filters(['q' => 'text']));
    respond(array_values(array_filter($rows, fn (array $m) => in_array((string) $m['mimeType'], INLINE_IMAGE_TYPES, true))));
}

function publicSearch(): never
{
    $q = queryText('q');
    $q = is_string($q) ? $q : '';
    $terms = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);

    // First 25 rows whose chosen fields contain every search word.
    $find = function (array $rows, array $fields) use ($terms): array {
        $found = array_filter($rows, function (array $row) use ($fields, $terms) {
            $text = mb_strtolower(implode(' ', array_filter(array_map(
                fn ($f) => strip_tags((string) ($row[$f] ?? '')), $fields))));
            foreach ($terms as $term) {
                if (!str_contains($text, $term)) {
                    return false;
                }
            }
            return true;
        });
        return array_slice(array_values($found), 0, 25);
    };

    respond([
        'query'         => $q,
        'news'          => $find(newsData(), ['title', 'shortDescription', 'content', 'category', 'campus', 'author']),
        'announcements' => $find(announcementData(), ['title', 'content', 'category', 'campus', 'author']),
        'events'        => $find(eventData(), ['title', 'description', 'venue', 'organizer', 'categoryName', 'campus']),
        'faculty'       => $find(facultyData(), ['name', 'position', 'department', 'college', 'campus', 'email', 'biography']),
        'documents'     => $find(documentData(), ['title', 'fileName', 'description', 'categoryName']),
    ]);
}

<?php
declare(strict_types=1);

// Record lists shared by the public pages and (later) the CMS screens.
// Taken from the read functions in CmsContentController.
// URLs here are the CMS ones; public.php swaps in the public ones.

function baseUrl(): string
{
    $scheme = empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off' ? 'http' : 'https';
    return "$scheme://{$_SERVER['HTTP_HOST']}";
}

/** Image address for a media id, or '' if there is no file. */
function imageUrl(mixed $id): string
{
    if (!$id) {
        return '';
    }
    $path = value('SELECT file_path FROM media WHERE media_id = ?', [(int) $id]);
    return $path !== false && storedFile((string) $path) ? baseUrl() . '/api/public/media/' . (int) $id : '';
}

function documentUrl(int $id, ?string $path): string
{
    return storedFile((string) $path) ? baseUrl() . "/api/documents/$id" : '';
}

function datePart(?string $value): string
{
    return $value ? substr($value, 0, 10) : '';
}

/** Add "column LIKE term" over several columns. */
function likeAny(array $columns, string $text, array &$where, array &$params): void
{
    $term = '%' . addcslashes($text, '\\%_') . '%';
    $where[] = '(' . implode(' OR ', array_map(fn ($c) => "$c LIKE ?", $columns)) . ')';
    array_push($params, ...array_fill(0, count($columns), $term));
}

function whereSql(array $where): string
{
    return $where ? ' WHERE ' . implode(' AND ', $where) : '';
}

function publishedNews(): array
{
    return array_map('newsJson', newsRows(["n.status = 'published'"]));
}

/** $where and $params are built by the caller. */
function newsRows(array $where, array $params = []): array
{
    $category = 'FROM news_category_map ncm JOIN news_categories nc ON nc.category_id = ncm.category_id
                 WHERE ncm.news_id = n.news_id ORDER BY nc.category_id LIMIT 1';
    return query(
        "SELECT n.news_id AS id, n.title, n.author_name, u.full_name AS creator_name, n.excerpt AS summary,
                n.content, n.status, n.published_at, n.campus_id, c.name AS campus_name, n.cover_media_id,
                (SELECT nc.category_id $category) AS category_id,
                (SELECT nc.name $category) AS category_name,
                (SELECT ca.document_id FROM content_attachments ca WHERE ca.news_id = n.news_id
                  ORDER BY ca.attachment_id LIMIT 1) AS attachment_document_id
         FROM news n
         LEFT JOIN campuses c ON c.campus_id = n.campus_id
         LEFT JOIN users u ON u.user_id = n.created_by"
        . whereSql($where) . ' ORDER BY n.published_at DESC, n.news_id DESC LIMIT 100',
        $params
    )->fetchAll();
}

function newsJson(array $row): array
{
    $attachment = null;
    if ($row['attachment_document_id']) {
        $doc = query(
            'SELECT document_id, file_name, file_size, mime_type, file_path, download_count
             FROM documents WHERE document_id = ?',
            [(int) $row['attachment_document_id']]
        )->fetch();
        if ($doc) {
            $attachment = [
                'id'            => (int) $doc['document_id'],
                'name'          => $doc['file_name'],
                'size'          => (int) ($doc['file_size'] ?? 0),
                'type'          => $doc['mime_type'] ?? '',
                'downloadCount' => (int) ($doc['download_count'] ?? 0),
                'url'           => documentUrl((int) $doc['document_id'], $doc['file_path']),
            ];
        }
    }

    return [
        'id'               => (int) $row['id'],
        'title'            => $row['title'],
        'categoryId'       => (string) ($row['category_id'] ?? ''),
        'category'         => $row['category_name'] ?? '',
        'author'           => $row['author_name'] ?: ($row['creator_name'] ?? ''),
        'campusId'         => (string) ($row['campus_id'] ?? ''),
        'campus'           => $row['campus_name'] ?: 'All Campuses',
        'publishedAt'      => datePart($row['published_at']),
        'status'           => $row['status'],
        'shortDescription' => $row['summary'] ?? '',
        'content'          => $row['content'] ?? '',
        'image'            => imageUrl($row['cover_media_id']),
        'attachment'       => $attachment,
    ];
}

function publishedAnnouncements(): array
{
    return array_map('announcementJson', announcementRows(["a.status = 'published'"]));
}

/** $where and $params are built by the caller. */
function announcementRows(array $where, array $params = []): array
{
    return query(
        "SELECT a.announcement_id AS id, a.title, a.content, a.priority, a.expires_at, a.status, a.published_at,
                a.campus_id, c.name AS campus_name, u.full_name AS author_name, d.document_id, d.file_name,
                d.file_path, d.mime_type, d.file_size, d.access_level, a.category_id, ac.name AS category_name
         FROM announcements a
         LEFT JOIN campuses c ON c.campus_id = a.campus_id
         LEFT JOIN users u ON u.user_id = a.created_by
         LEFT JOIN documents d ON d.document_id = a.attachment_document_id
         LEFT JOIN announcement_categories ac ON ac.category_id = a.category_id"
        . whereSql($where) . ' ORDER BY a.published_at DESC, a.announcement_id DESC LIMIT 100',
        $params
    )->fetchAll();
}

function announcementJson(array $row): array
{
    $attachment = null;
    $banner = '';
    if ($row['document_id']) {
        $id = (int) $row['document_id'];
        $attachment = [
            'name' => $row['file_name'],
            'id'   => $id,
            'size' => (int) ($row['file_size'] ?? 0),
            'type' => $row['mime_type'] ?? '',
            'url'  => documentUrl($id, $row['file_path']),
        ];
        if ($row['access_level'] === 'public' && in_array((string) $row['mime_type'], INLINE_IMAGE_TYPES, true)
            && $attachment['url'] !== '') {
            $banner = baseUrl() . "/api/public/documents/$id?download=0";
        }
    }

    return [
        'id'          => (int) $row['id'],
        'title'       => $row['title'],
        'categoryId'  => (string) ($row['category_id'] ?? ''),
        'category'    => $row['category_name'] ?? '',
        'author'      => $row['author_name'] ?? '',
        'campusId'    => (string) ($row['campus_id'] ?? ''),
        'campus'      => $row['campus_name'] ?: 'All Campuses',
        'priority'    => $row['priority'],
        'publishedAt' => datePart($row['published_at']),
        'expiresAt'   => datePart($row['expires_at']),
        'status'      => $row['status'],
        'content'     => $row['content'],
        'attachment'  => $attachment,
        'banner'      => $banner,
    ];
}

function allEvents(): array
{
    return array_map('eventJson', eventRows([]));
}

/** $where and $params are built by the caller. */
function eventRows(array $where, array $params = []): array
{
    return query(
        'SELECT e.event_id AS id, e.title, e.description, e.category_id AS categoryId, ec.name AS categoryName,
                cp.name AS campus, e.venue, e.start_at, e.end_at, e.organizer, e.status, e.cover_media_id
         FROM events e
         JOIN event_categories ec ON ec.category_id = e.category_id
         LEFT JOIN campuses cp ON cp.campus_id = e.campus_id'
        . whereSql($where) . ' ORDER BY e.start_at, e.event_id LIMIT 100',
        $params
    )->fetchAll();
}

function eventJson(array $row): array
{
    $start = (string) $row['start_at'];
    $end = $row['end_at'];

    return [
        'id'           => (int) $row['id'],
        'title'        => $row['title'],
        'categoryId'   => (string) $row['categoryId'],
        'categoryName' => $row['categoryName'],
        'description'  => $row['description'] ?? '',
        'campus'       => $row['campus'] ?? '',
        'venue'        => $row['venue'] ?? '',
        'startDate'    => datePart($start),
        'endDate'      => datePart($end ?: $start),
        'startTime'    => substr($start, 11, 5),
        'endTime'      => $end ? substr($end, 11, 5) : '',
        'organizer'    => $row['organizer'] ?? '',
        'state'        => in_array($row['status'], ['completed', 'cancelled', 'archived', 'published'], true)
            ? $row['status'] : 'draft',
        'banner'       => imageUrl($row['cover_media_id']),
    ];
}

const FACULTY_SELECT = 'SELECT f.faculty_id AS id, f.first_name AS firstName, f.middle_name AS middleName,
        f.last_name AS lastName, f.position, f.campus_id AS campusId, f.department_id AS departmentId,
        d.name AS department, d.college_id AS collegeId, c.name AS college, cp.name AS campus, f.email,
        f.contact_number AS contactNumber, f.educational_background AS education, f.biography,
        f.biography AS summary, f.status, f.photo_media_id AS photoMediaId
    FROM faculty_staff f
    LEFT JOIN departments d ON d.department_id = f.department_id
    LEFT JOIN colleges c ON c.college_id = d.college_id
    LEFT JOIN campuses cp ON cp.campus_id = f.campus_id';

function facultyJson(array $row): array
{
    $parts = array_map(fn ($p) => trim((string) $p), [$row['firstName'], $row['middleName'], $row['lastName']]);
    $row['name'] = implode(' ', array_filter($parts, fn ($p) => $p !== ''));
    $row['photoUrl'] = imageUrl($row['photoMediaId']);
    return $row;
}

/** $filters: q, college, department, status (already validated). */
function facultyList(array $filters): array
{
    $where = [];
    $params = [];
    if (!empty($filters['q'])) {
        foreach (preg_split('/\s+/', $filters['q'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
            likeAny(['f.first_name', 'f.middle_name', 'f.last_name', 'f.position', 'f.email',
                     'f.biography', 'd.name', 'c.name'], $word, $where, $params);
        }
    }
    foreach (['college' => 'd.college_id', 'department' => 'f.department_id', 'status' => 'f.status'] as $key => $column) {
        if (!empty($filters[$key])) {
            $where[] = "$column = ?";
            $params[] = $filters[$key];
        }
    }
    $rows = query(FACULTY_SELECT . whereSql($where) . ' ORDER BY f.last_name, f.faculty_id LIMIT 100', $params);

    return array_map('facultyJson', $rows->fetchAll());
}

/** $filters: q, category (already validated). */
function documentList(array $filters): array
{
    $where = [];
    $params = [];
    if (!empty($filters['q'])) {
        likeAny(['d.title', 'd.file_name', 'd.description'], $filters['q'], $where, $params);
    }
    if (!empty($filters['category'])) {
        $where[] = 'd.category_id = ?';
        $params[] = $filters['category'];
    }
    if (!empty($filters['id'])) {
        $where[] = 'd.document_id = ?';
        $params[] = $filters['id'];
    }
    $rows = query(
        'SELECT d.document_id, d.title, d.file_name, d.mime_type, d.file_size, d.file_path, d.created_at,
                d.category_id, c.name AS category_name, d.description, d.access_level, d.download_count,
                u.full_name AS uploaded_by
         FROM documents d
         LEFT JOIN document_categories c ON c.category_id = d.category_id
         LEFT JOIN users u ON u.user_id = d.created_by'
        . whereSql($where) . ' ORDER BY d.document_id DESC LIMIT 100',
        $params
    )->fetchAll();

    return array_map(fn (array $row) => [
        'id'            => (int) $row['document_id'],
        'title'         => $row['title'] ?? '',
        'fileName'      => $row['file_name'],
        'mimeType'      => $row['mime_type'],
        'fileSize'      => $row['file_size'] === null ? null : (int) $row['file_size'],
        'categoryId'    => $row['category_id'] === null ? null : (int) $row['category_id'],
        'categoryName'  => $row['category_name'] ?? 'Uncategorized',
        'description'   => $row['description'] ?? '',
        'accessLevel'   => $row['access_level'],
        'downloadCount' => (int) ($row['download_count'] ?? 0),
        'uploadedBy'    => $row['uploaded_by'] ?? '',
        'createdAt'     => $row['created_at'],
        'available'     => storedFile((string) $row['file_path']) !== null,
        'url'           => baseUrl() . '/api/documents/' . (int) $row['document_id'],
    ], $rows);
}

/** $filters: q (already validated). */
function mediaList(array $filters): array
{
    $where = [];
    $params = [];
    if (!empty($filters['q'])) {
        likeAny(['file_name', 'title', 'alt_text', 'caption'], $filters['q'], $where, $params);
    }
    if (!empty($filters['id'])) {
        $where[] = 'media_id = ?';
        $params[] = $filters['id'];
    }
    $rows = query(
        'SELECT media_id, file_name, mime_type, file_size, title, alt_text, caption, description, file_path,
                created_at FROM media' . whereSql($where) . ' ORDER BY media_id DESC LIMIT 100',
        $params
    )->fetchAll();

    return array_map(fn (array $row) => [
        'id'          => (int) $row['media_id'],
        'fileName'    => $row['file_name'],
        'title'       => $row['title'] ?? '',
        'mimeType'    => $row['mime_type'],
        'fileSize'    => $row['file_size'] === null ? null : (int) $row['file_size'],
        'altText'     => $row['alt_text'] ?? '',
        'caption'     => $row['caption'] ?? '',
        'description' => $row['description'] ?? '',
        'createdAt'   => $row['created_at'],
        'available'   => storedFile((string) $row['file_path']) !== null,
        'url'         => imageUrl($row['media_id']),
    ], $rows);
}

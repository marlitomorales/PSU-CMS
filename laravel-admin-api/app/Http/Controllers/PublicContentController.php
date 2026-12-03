<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only, unauthenticated endpoints for the public client-ui.
 * Reuses the admin JSON shapes, but only returns publishable records and
 * swaps admin-only file URLs for the public media/document routes.
 */
class PublicContentController extends Controller
{
    private function cms(): CmsContentController
    {
        return app(CmsContentController::class);
    }

    private function rows(string $method, array $params): array
    {
        return $this->cms()->{$method}(Request::create('/', 'GET', $params))->getData(true);
    }

    private function publicUrl(?string $url): string
    {
        return str_replace(['/api/media/', '/api/documents/'], ['/api/public/media/', '/api/public/documents/'], (string) $url);
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'campuses'               => DB::table('campuses')->where('status', 'active')->orderBy('name')->get(['campus_id as id', 'name']),
            'newsCategories'         => DB::table('news_categories')->orderBy('name')->get(['category_id as id', 'name']),
            'announcementCategories' => DB::table('announcement_categories')->orderBy('name')->get(['category_id as id', 'name']),
            'eventCategories'        => DB::table('event_categories')->orderBy('name')->get(['category_id as id', 'name']),
        ]);
    }

    public function news(): JsonResponse
    {
        $rows = array_map(function (array $n): array {
            $n['image'] = $this->publicUrl($n['image'] ?? '');

            return $n;
        }, $this->rows('newsIndex', ['status' => 'published']));

        return response()->json($rows);
    }

    public function announcements(): JsonResponse
    {
        $today = today()->toDateString();
        $rows  = array_filter(
            $this->rows('announcementsIndex', ['status' => 'published']),
            fn(array $a): bool => ($a['publishedAt'] === '' || $a['publishedAt'] <= $today)
                && ($a['expiresAt'] === '' || $a['expiresAt'] >= $today)
        );
        $rows = array_map(function (array $a): array {
            if (! empty($a['attachment'])) {
                $a['attachment']['url'] = $this->publicUrl($a['attachment']['url'] ?? '');
            }

            return $a;
        }, array_values($rows));

        return response()->json($rows);
    }

    public function events(): JsonResponse
    {
        $rows = array_filter($this->rows('eventsIndex', []), fn(array $e): bool => $e['state'] === 'published');
        $rows = array_map(function (array $e): array {
            $e['banner'] = $this->publicUrl($e['banner'] ?? '');

            return $e;
        }, array_values($rows));

        return response()->json($rows);
    }

    public function appearance(): JsonResponse
    {
        $settings = Schema::hasTable('site_settings')
            ? DB::table('site_settings')->pluck('setting_value', 'setting_key')->all()
            : [];

        $theme = $settings['theme'] ?? null;
        $primary = $settings['theme_primary'] ?? null;
        $secondary = $settings['theme_secondary'] ?? null;
        $font = $settings['theme_font'] ?? null;

        if (($theme === null || $theme === '') && Schema::hasTable('themes')) {
            $activeTheme = DB::table('themes')->where('is_active', 1)->first();
            if ($activeTheme) {
                $nameMap = [
                    'PSU Classic' => 'classic',
                    'Modern Light' => 'light',
                    'Campus Dark' => 'dark',
                ];
                $fontMap = [
                    'Inter' => 'inter',
                    'System UI' => 'system',
                    'Georgia (serif)' => 'serif',
                ];
                $theme = $nameMap[$activeTheme->name] ?? 'classic';
                $primary = $primary ?: ($activeTheme->primary_color ?? null);
                $secondary = $secondary ?: ($activeTheme->secondary_color ?? null);
                $font = $font ?: ($fontMap[$activeTheme->font_family ?? ''] ?? 'inter');
            }
        }

        $theme = in_array($theme, ['classic', 'light', 'dark'], true) ? $theme : 'classic';
        $primary = is_string($primary) && preg_match('/^#[0-9A-Fa-f]{6}$/', $primary) ? strtoupper($primary) : '#1E4FA3';
        $secondary = is_string($secondary) && preg_match('/^#[0-9A-Fa-f]{6}$/', $secondary) ? strtoupper($secondary) : '#F5B700';
        $font = in_array($font, ['inter', 'system', 'serif'], true) ? $font : 'inter';

        $headerLayout = in_array($settings['header_layout'] ?? '', ['logo-left', 'logo-center'], true)
            ? $settings['header_layout']
            : 'logo-center';
        $footerLayout = in_array($settings['footer_layout'] ?? '', ['three-columns', 'two-columns', 'simple'], true)
            ? $settings['footer_layout']
            : 'three-columns';
        $menuLayout = in_array($settings['menu_layout'] ?? '', ['primary', 'compact'], true)
            ? $settings['menu_layout']
            : 'primary';

        $allowedSections = ['banner', 'featured_news', 'announcements', 'events', 'about'];
        $order = isset($settings['homepage_section_order'])
            ? json_decode((string) $settings['homepage_section_order'], true)
            : null;
        if (! is_array($order) || count($order) !== count($allowedSections)
            || array_diff($allowedSections, $order) !== [] || array_diff($order, $allowedSections) !== []) {
            $order = $allowedSections;
        }

        $site = [
            'name' => $settings['university_name'] ?? ($settings['website_name'] ?? 'Pangasinan State University'),
            'address' => $settings['official_address'] ?? '',
            'phone' => $settings['contact_number'] ?? '',
            'email' => $settings['official_email'] ?? '',
            'facebook' => $settings['facebook_url'] ?? '',
            'twitter' => $settings['twitter_url'] ?? '',
            'logo' => ! empty($settings['logo_media_id'])
                ? '/api/public/media/'.(int) $settings['logo_media_id'] : '',
        ];

        return response()->json([
            'site' => $site,
            'theme' => $theme,
            'theme_primary' => $primary,
            'theme_secondary' => $secondary,
            'theme_font' => $font,
            'header_layout' => $headerLayout,
            'footer_layout' => $footerLayout,
            'menu_layout' => $menuLayout,
            'homepage_section_order' => array_values($order),
        ]);
    }

    /** Active colleges for the public homepage and academics pages. */
    public function colleges(): JsonResponse
    {
        $rows = array_map(function (array $c): array {
            $c['image'] = $this->publicUrl($c['image'] ?? '');

            return $c;
        }, array_values(array_filter(
            $this->rows('collegesIndex', ['status' => 'active']),
            fn (array $c): bool => ($c['status'] ?? '') === 'active'
        )));

        return response()->json($rows);
    }

    /** Headline numbers for the "One university, many campuses" strip. */
    public function stats(): JsonResponse
    {
        $count = static fn (string $table, array $where = []): int => Schema::hasTable($table)
            ? (int) DB::table($table)->where($where)->count()
            : 0;

        return response()->json([
            'colleges' => $count('colleges', ['status' => 'active']),
            'departments' => $count('departments', ['status' => 'active']),
            'programs' => $count('programs', ['status' => 'active']),
            'faculty' => $count('faculty_staff', ['status' => 'active']),
            'campuses' => $count('campuses', ['status' => 'active']),
        ]);
    }
}

<?php
declare(strict_types=1);

/**
 * Shared building blocks for the admin dashboard (index.php).
 */

function dashboardStatCard(
    string $href,
    string $label,
    string $value,
    string $icon,
    string $color,
    string $columnClass,
    string $valueClass = 'fs-2',
    string $detail = ''
): string {
    ob_start();
    ?>
              <div class="<?= h($columnClass) ?>">
                <a href="<?= h($href) ?>" class="text-decoration-none">
                  <div class="card stat-card h-100">
                    <div class="card-body">
                      <div class="d-flex justify-content-between align-items-start">
                        <div>
                          <div class="text-secondary small"><?= h($label) ?></div>
                          <div class="<?= h($valueClass) ?> fw-semibold"><?= h($value) ?></div>
                          <?php if ($detail !== ''): ?>
                          <div class="small text-secondary"><?= h($detail) ?></div>
                          <?php endif; ?>
                        </div>
                        <div class="icon-wrap bg-<?= h($color) ?> bg-opacity-10 text-<?= h($color) ?>">
                          <i class="bi <?= h($icon) ?>"></i>
                        </div>
                      </div>
                    </div>
                  </div>
                </a>
              </div>
    <?php

    return (string) ob_get_clean();
}

/**
 * @return array<int, array{href:string,label:string,icon:string,color:string}>
 */
function dashboardQuickActions(): array
{
    $candidates = [
        ['module' => 'attendance', 'href' => 'pages/attendance.php', 'label' => 'হাজিরা নিন', 'icon' => 'bi-calendar-check', 'color' => 'info'],
        ['module' => 'notices', 'href' => 'pages/notices.php', 'label' => 'নোটিশ দিন', 'icon' => 'bi-megaphone', 'color' => 'warning'],
        ['module' => 'result-publication', 'href' => 'pages/result-publication.php', 'label' => 'ফল প্রকাশ', 'icon' => 'bi-clipboard-check', 'color' => 'success'],
        ['module' => 'results', 'href' => 'pages/results.php', 'label' => 'নম্বর এন্ট্রি', 'icon' => 'bi-pencil-square', 'color' => 'primary'],
    ];

    $actions = [];
    foreach ($candidates as $candidate) {
        if (canAccessModule($candidate['module'])) {
            unset($candidate['module']);
            $actions[] = $candidate;
        }
    }

    return $actions;
}

/**
 * @return array<int, string> class id => label
 */
function dashboardClassLabels(PDO $db): array
{
    if (!tableExists($db, 'cls')) {
        return [];
    }
    $labels = [];
    foreach (fetchRows($db, 'SELECT id, class_name_ban, class_name FROM cls') as $row) {
        $labels[(int) $row['id']] = (string) (($row['class_name_ban'] ?? '') !== '' ? $row['class_name_ban'] : $row['class_name']);
    }

    return $labels;
}

/**
 * @return array<int, string> section id => label
 */
function dashboardSectionLabels(PDO $db): array
{
    if (!tableExists($db, 'sections')) {
        return [];
    }
    $labels = [];
    foreach (fetchRows($db, 'SELECT id, section_name_ban, section_name FROM sections') as $row) {
        $labels[(int) $row['id']] = (string) (($row['section_name_ban'] ?? '') !== '' ? $row['section_name_ban'] : $row['section_name']);
    }

    return $labels;
}

/**
 * Attendance totals for the last seven days (oldest first).
 *
 * @param array<int, string> $rosterFilters SQL clauses on alias "s"; empty means the whole school
 * @return array{labels:array<int,string>,present:array<int,int>,absent:array<int,int>}
 */
function dashboardAttendanceTrend(PDO $db, array $rosterFilters, array $rosterParams): array
{
    $days = [];
    for ($offset = 6; $offset >= 0; $offset--) {
        $days[date('Y-m-d', strtotime("-{$offset} day"))] = ['present' => 0, 'absent' => 0];
    }
    $trend = ['labels' => [], 'present' => [], 'absent' => []];

    if (tableExists($db, 'student_attendance')) {
        $join = '';
        $where = '';
        if ($rosterFilters !== []) {
            $join = ' INNER JOIN students_info s ON s.id = a.student_id';
            $where = ' AND s.status = 1 AND (' . implode(' OR ', $rosterFilters) . ')';
        }
        $rows = fetchRows(
            $db,
            'SELECT a.attendance_date AS day, a.status, COUNT(*) AS total
             FROM student_attendance a' . $join . '
             WHERE a.attendance_date BETWEEN :from AND :to' . $where . '
             GROUP BY a.attendance_date, a.status',
            $rosterParams + ['from' => (string) array_key_first($days), 'to' => (string) array_key_last($days)]
        );
        foreach ($rows as $row) {
            $day = (string) $row['day'];
            $status = (string) $row['status'];
            if (isset($days[$day][$status])) {
                $days[$day][$status] = (int) $row['total'];
            }
        }
    }

    foreach ($days as $day => $counts) {
        $trend['labels'][] = bnDigits(date('d/m', strtotime($day)));
        $trend['present'][] = $counts['present'];
        $trend['absent'][] = $counts['absent'];
    }

    return $trend;
}

/**
 * Today's attendance grouped by class.
 *
 * @param array<int, string> $rosterFilters
 * @param array<int, string> $classLabels
 * @return array{labels:array<int,string>,present:array<int,int>,absent:array<int,int>}
 */
function dashboardClassAttendanceToday(PDO $db, array $rosterFilters, array $rosterParams, array $classLabels): array
{
    $result = ['labels' => [], 'present' => [], 'absent' => []];
    if (!tableExists($db, 'student_attendance') || !tableExists($db, 'students_info')) {
        return $result;
    }

    $where = $rosterFilters !== [] ? ' AND (' . implode(' OR ', $rosterFilters) . ')' : '';
    $rows = fetchRows(
        $db,
        'SELECT s.cls AS class_id, a.status, COUNT(*) AS total
         FROM student_attendance a
         INNER JOIN students_info s ON s.id = a.student_id
         WHERE a.attendance_date = CURDATE() AND s.status = 1' . $where . '
         GROUP BY s.cls, a.status
         ORDER BY s.cls',
        $rosterParams
    );

    $byClass = [];
    foreach ($rows as $row) {
        $classId = (int) $row['class_id'];
        $byClass[$classId] ??= ['present' => 0, 'absent' => 0];
        if (isset($byClass[$classId][(string) $row['status']])) {
            $byClass[$classId][(string) $row['status']] = (int) $row['total'];
        }
    }
    ksort($byClass);

    foreach ($byClass as $classId => $counts) {
        $result['labels'][] = $classLabels[$classId] ?? (string) $classId;
        $result['present'][] = $counts['present'];
        $result['absent'][] = $counts['absent'];
    }

    return $result;
}

/**
 * Every admin page that gets a link card on the dashboard, grouped by section.
 * "can" is the module key (or a special token handled by dashboardLinkCardAllowed()),
 * "count" describes how the live number is read (null = no number for this card).
 *
 * @return array<int, array{title:string,icon:string,color:string,cards:array<int, array<string, mixed>>}>
 */
function dashboardLinkSections(): array
{
    $c = static fn (string $page, string $icon, string $title, string $desc, string $can, ?array $count = null): array => [
        'href' => 'pages/' . $page . '.php', 'icon' => $icon, 'title' => $title, 'desc' => $desc, 'can' => $can, 'count' => $count,
    ];

    return [
        ['title' => 'শিক্ষার্থী ব্যবস্থাপনা', 'icon' => 'bi-mortarboard', 'color' => '#0d6efd', 'cards' => [
            $c('student-form', 'bi-person-plus', 'অফিস ভর্তি', 'নতুন শিক্ষার্থী ভর্তি করুন', 'student-form'),
            $c('students', 'bi-pencil-square', 'শিক্ষার্থীর তথ্য আপডেট', 'শিক্ষার্থীর তথ্য সম্পাদনা ও ব্যবস্থাপনা', 'student-list', ['kind' => 'students', 'unit' => 'জন সক্রিয়']),
            $c('student-details-list', 'bi-card-list', 'শিক্ষার্থীর তথ্য তালিকা', 'বিস্তারিত তথ্যসহ শিক্ষার্থীর তালিকা', 'student-details-list', ['kind' => 'students', 'unit' => 'জন শিক্ষার্থী']),
            $c('student-profiles', 'bi-person-lines-fill', 'শিক্ষার্থীর প্রোফাইল', 'প্রোফাইল দেখুন, প্রিন্ট ও PDF নিন', 'student-profiles', ['kind' => 'students', 'unit' => 'টি প্রোফাইল']),
            $c('student-attendance-report', 'bi-calendar-check', 'শিক্ষার্থীর হাজিরা রিপোর্ট', 'দৈনিক ও মাসিক উপস্থিতির রিপোর্ট', 'student-attendance-report', ['kind' => 'attendance', 'unit' => 'জন আজ উপস্থিত']),
            $c('promotions', 'bi-graph-up-arrow', 'শ্রেণি উন্নয়ন', 'শিক্ষার্থীদের পরবর্তী শ্রেণিতে উন্নীত করুন', 'promotions'),
            $c('bulk-promotion', 'bi-people', 'একসাথে উন্নয়ন (৬–১০)', 'বিষয়সহ ব্যাচ উন্নয়ন, পূর্বরূপ ও ফিরিয়ে নেওয়া', 'promotions'),
            $c('subject-assignment', 'bi-diagram-2', 'শিক্ষার্থীর বিষয় ও বিভাগ', 'শিক্ষাবর্ষ অনুযায়ী বিষয় ও বিভাগ বদল', 'subjects'),
            $c('subject-class-settings', 'bi-sliders', 'শ্রেণি সেটিংস (বিষয়)', 'বিভাগ, উন্নয়নের নিয়ম ও পরবর্তী শ্রেণি', 'subjects'),
            $c('subject-offerings', 'bi-list-check', 'বিষয় নির্ধারণ', 'শিক্ষাবর্ষ, শ্রেণি ও বিভাগ অনুযায়ী বিষয়ের নিয়ম', 'subjects'),
            $c('meritorious-students', 'bi-award', 'কৃতি শিক্ষার্থী', 'কৃতি শিক্ষার্থীদের তালিকা', 'meritorious-students', ['table' => 'meritorious_students', 'unit' => 'জন']),
        ]],
        ['title' => 'শিক্ষক ও পরিচালনা', 'icon' => 'bi-people', 'color' => '#198754', 'cards' => [
            $c('view_all_teacherlist', 'bi-person-workspace', 'শিক্ষক প্যানেল', 'শিক্ষক ও কর্মচারীর তালিকা', 'teachers', ['table' => 'teacher_info', 'unit' => 'জন']),
            $c('class-teachers', 'bi-person-badge', 'শ্রেণি শিক্ষক', 'শ্রেণি ও শাখাভিত্তিক শিক্ষক নির্ধারণ', 'class-teachers', ['table' => 'class_teachers', 'where' => 'session_year = ?', 'params' => ['year'], 'unit' => 'টি নিযুক্তি']),
            $c('retirement-teachers', 'bi-person-hearts', 'অবসরপ্রাপ্ত শিক্ষক প্যানেল', 'প্রাক্তন শিক্ষকদের তালিকা', 'retirement-teachers', ['table' => 'retirement_teacher', 'unit' => 'জন']),
            $c('committee', 'bi-diagram-3', 'ব্যবস্থাপনা কমিটি', 'কমিটির সদস্য ও পদবি', 'committee', ['kind' => 'committee', 'unit' => 'জন সদস্য']),
        ]],
        ['title' => 'একাডেমিক ও পরীক্ষা', 'icon' => 'bi-journal-check', 'color' => '#6f42c1', 'cards' => [
            $c('routine', 'bi-table', 'শ্রেণি রুটিন', 'ক্লাসের সাপ্তাহিক রুটিন', 'routine'),
            $c('exam-routine', 'bi-calendar2-week', 'পরীক্ষার রুটিন', 'পরীক্ষার সময়সূচি তৈরি ও প্রিন্ট', 'exam-routine'),
            $c('academic-calendar', 'bi-calendar3', 'একাডেমিক ক্যালেন্ডার', 'ছুটি, পরীক্ষা ও অনুষ্ঠানের ক্যালেন্ডার', 'academic-calendar'),
            $c('admit-card', 'bi-ticket-perforated', 'এডমিট কার্ড', 'পরীক্ষার প্রবেশপত্র তৈরি', 'admit-card'),
            $c('seat-level', 'bi-grid-3x3-gap', 'পরীক্ষার সিট লেবেল', 'পরীক্ষার সিট লেবেল প্রিন্ট', 'seat-level-any'),
            $c('tabulation-sheet', 'bi-file-earmark-spreadsheet', 'পরীক্ষার টেবুলেশন শীট', 'ফলাফলের টেবুলেশন শীট', 'tabulation-sheet'),
        ]],
        ['title' => 'কার্ড ও সনদ', 'icon' => 'bi-award', 'color' => '#d63384', 'cards' => [
            $c('id-cards', 'bi-person-vcard', 'আইডি কার্ড', 'শিক্ষার্থীর পরিচয়পত্র তৈরি', 'id-cards-any'),
            $c('testimonials', 'bi-patch-check', 'প্রশংসাপত্র', 'প্রশংসাপত্র তৈরি ও প্রিন্ট', 'testimonials-any'),
            $c('certificates', 'bi-file-earmark-text', 'প্রত্যয়নপত্র/ছাড়পত্র', 'প্রত্যয়নপত্র ও ছাড়পত্র প্রদান', 'certificates'),
        ]],
        ['title' => 'ওয়েবসাইট কনটেন্ট', 'icon' => 'bi-globe2', 'color' => '#fd7e14', 'cards' => [
            $c('events', 'bi-calendar-event', 'ইভেন্টস', 'স্কুলের অনুষ্ঠান ও ইভেন্ট', 'events', ['table' => 'events', 'unit' => 'টি']),
            $c('messages', 'bi-chat-quote', 'সভাপতি/প্রধান শিক্ষকের বাণী', 'সভাপতি ও প্রধান শিক্ষকের বাণী', 'messages'),
            $c('history', 'bi-book', 'স্কুলের ইতিহাস', 'বিদ্যালয়ের ইতিহাস ও সময়রেখা', 'history'),
            $c('downloads', 'bi-download', 'ডাউনলোড', 'ডাউনলোড ফাইল ও ফোল্ডার', 'downloads', ['table' => 'files', 'unit' => 'টি ফাইল']),
            $c('cms-gallery', 'bi-camera', 'ছবির গ্যালারি', 'গ্যালারির ছবি ও অ্যালবাম', 'cms-gallery', ['table' => 'image_gallery', 'unit' => 'টি ছবি']),
            $c('carousel', 'bi-images', 'হোমপেইজ স্লাইডার ইমেজ', 'হোমপেইজের স্লাইডার ছবি', 'carousel', ['table' => 'carousel', 'unit' => 'টি ছবি']),
        ]],
        ['title' => 'যোগাযোগ, হিসাব ও সেটিংস', 'icon' => 'bi-gear', 'color' => '#0dcaf0', 'cards' => [
            $c('contact-inbox', 'bi-inbox', 'যোগাযোগের ইনবক্স', 'ওয়েবসাইট থেকে আসা বার্তা', 'contact-inbox', ['table' => 'contact_messages', 'where' => 'is_read = 0', 'unit' => 'টি অপঠিত']),
            $c('bulk-sms', 'bi-chat-dots', 'SMS', 'অভিভাবক ও শিক্ষকদের SMS পাঠান', 'bulk-sms'),
            $c('accounts/petty-cash', 'bi-cash-coin', 'পেটি ক্যাশ বুক', 'দৈনিক আয়-ব্যয়ের হিসাব', 'petty-cash'),
            $c('theme-settings', 'bi-palette', 'ওয়েবসাইট থিম', 'রং ও থিম নির্ধারণ', 'school-settings'),
            $c('school-settings', 'bi-gear', 'স্কুল সেটিংস', 'স্কুলের তথ্য, লোগো, সিল ও স্বাক্ষর', 'school-settings'),
        ]],
    ];
}

/** Same visibility rules as the sidebar, so a card never appears for a page the user cannot open. */
function dashboardLinkCardAllowed(string $can): bool
{
    switch ($can) {
        case 'seat-level-any':
            return canAccessModule('seat-level') || canAccessModule('id-cards') || canAccessModule('certificates');
        case 'id-cards-any':
            return canAccessModule('id-cards') || canAccessModule('certificates');
        case 'testimonials-any':
            return canAccessModule('testimonials') || canAccessModule('certificates') || canAccessModule('promotions');
        case 'contact-inbox':
            return function_exists('contactInboxAllowed') && contactInboxAllowed();
        case 'bulk-sms':
            return function_exists('bulkSmsAllowed') && bulkSmsAllowed();
        case 'petty-cash':
            try {
                $access = accAccess();

                return $access->can(\School\Accounting\Access\Capability::REPORTS_VIEW_ALL)
                    || $access->can(\School\Accounting\Access\Capability::VOUCHER_CREATE);
            } catch (Throwable $exception) {
                return false;
            }
        default:
            return canAccessModule($can);
    }
}

/**
 * Reads the live number for a card; null (shown as "—") when the query cannot run.
 *
 * @param array<string, mixed> $count
 * @param array<string, int|null> $known counts already computed by the dashboard
 */
function dashboardLinkCardCount(PDO $db, array $count, array $known): ?int
{
    try {
        $kind = (string) ($count['kind'] ?? '');
        if ($kind !== '') {
            return $known[$kind] ?? null;
        }
        $table = (string) ($count['table'] ?? '');
        if ($table === '' || !tableExists($db, $table)) {
            return null;
        }
        $params = [];
        foreach ((array) ($count['params'] ?? []) as $param) {
            $params[] = $param === 'year' ? (string) date('Y') : $param;
        }

        return tableCount($db, $table, (string) ($count['where'] ?? '1=1'), $params);
    } catch (Throwable $exception) {
        error_log('Dashboard card count: ' . $exception->getMessage());

        return null;
    }
}

/** @param array<string, int|null> $known */
function renderDashboardLinkSections(PDO $db, string $basePath, array $known): string
{
    ob_start();
    foreach (dashboardLinkSections() as $section) {
        $cards = array_values(array_filter($section['cards'], static fn (array $card): bool => dashboardLinkCardAllowed((string) $card['can'])));
        if ($cards === []) {
            continue;
        }
        ?>
            <section class="dash-links mb-4" style="--dl-color: <?= h($section['color']) ?>">
              <h4 class="dash-links-head"><i class="bi <?= h($section['icon']) ?>" aria-hidden="true"></i><span><?= h($section['title']) ?></span></h4>
              <div class="dash-links-grid">
                <?php foreach ($cards as $card): ?>
                  <?php
                    $countSpec = $card['count'];
                    $value = null;
                    if (is_array($countSpec)) {
                        $number = dashboardLinkCardCount($db, $countSpec, $known);
                        $value = $number === null ? '—' : bnDigits((string) $number);
                    }
                  ?>
                  <a class="dash-link" href="<?= h($basePath . $card['href']) ?>">
                    <span class="dash-link-icon"><i class="bi <?= h($card['icon']) ?>" aria-hidden="true"></i></span>
                    <span class="dash-link-body">
                      <span class="dash-link-title"><?= h($card['title']) ?></span>
                      <span class="dash-link-desc"><?= h($card['desc']) ?></span>
                      <?php if ($value !== null): ?>
                        <span class="dash-link-count"><strong><?= h($value) ?></strong> <?= h((string) $countSpec['unit']) ?></span>
                      <?php endif; ?>
                    </span>
                  </a>
                <?php endforeach; ?>
              </div>
            </section>
        <?php
    }

    return (string) ob_get_clean();
}

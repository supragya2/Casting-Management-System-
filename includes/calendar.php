<?php
/**
 * Renders a monthly calendar grid with events grouped by YYYY-MM-DD.
 *
 * @param int    $year        4-digit year
 * @param int    $month       1-12 month
 * @param array  $eventsByDay Associative array: 'YYYY-MM-DD' => [ ['label' => ..., 'sub' => ..., 'class' => ..., 'title' => ...], ... ]
 * @param string $baseUrl     URL for prev/next month links (e.g. 'availability.php' or 'bookings.php')
 * @param array  $extraQuery  Extra query params to preserve in prev/next links
 */
function renderMonthCalendar($year, $month, $eventsByDay, $baseUrl, $extraQuery = []) {
    $year = max(2000, min(2100, (int)$year));
    $month = max(1, min(12, (int)$month));

    $firstTs = mktime(0, 0, 0, $month, 1, $year);
    $daysInMonth = (int)date('t', $firstTs);
    $startWeekday = (int)date('w', $firstTs); // 0 = Sun ... 6 = Sat
    $monthTitle = date('F Y', $firstTs);
    $today = date('Y-m-d');

    $prevTs = mktime(0, 0, 0, $month - 1, 1, $year);
    $nextTs = mktime(0, 0, 0, $month + 1, 1, $year);

    $buildUrl = function($y, $m) use ($baseUrl, $extraQuery) {
        $params = array_merge($extraQuery, ['year' => $y, 'month' => $m]);
        return htmlspecialchars($baseUrl . '?' . http_build_query($params));
    };

    $prevUrl = $buildUrl((int)date('Y', $prevTs), (int)date('n', $prevTs));
    $nextUrl = $buildUrl((int)date('Y', $nextTs), (int)date('n', $nextTs));
    $todayUrl = $buildUrl((int)date('Y'), (int)date('n'));

    echo '<div class="cal-card">';
    echo '  <div class="cal-header">';
    echo '    <div class="cal-title">' . htmlspecialchars($monthTitle) . '</div>';
    echo '    <div class="cal-nav">';
    echo '      <a href="' . $prevUrl . '" class="btn btn-sm btn-ghost">&larr; Prev</a>';
    echo '      <a href="' . $todayUrl . '" class="btn btn-sm btn-ghost">Today</a>';
    echo '      <a href="' . $nextUrl . '" class="btn btn-sm btn-ghost">Next &rarr;</a>';
    echo '    </div>';
    echo '  </div>';

    echo '  <div class="cal-grid">';
    foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd) {
        echo '<div class="cal-dow">' . $wd . '</div>';
    }

    // Leading empty cells
    for ($i = 0; $i < $startWeekday; $i++) {
        echo '<div class="cal-cell cal-empty"></div>';
    }

    for ($day = 1; $day <= $daysInMonth; $day++) {
        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $isToday = ($dateStr === $today);
        $dayEvents = $eventsByDay[$dateStr] ?? [];
        $cellClass = 'cal-cell' . ($isToday ? ' cal-today' : '') . (!empty($dayEvents) ? ' cal-has-events' : '');

        echo '<div class="' . $cellClass . '" data-date="' . $dateStr . '">';
        echo '  <div class="cal-day-num">' . $day . '</div>';
        echo '  <div class="cal-events">';
        foreach ($dayEvents as $ev) {
            $cls = htmlspecialchars($ev['class'] ?? 'cal-ev-default');
            $title = htmlspecialchars($ev['title'] ?? '');
            $label = htmlspecialchars($ev['label'] ?? '');
            $sub = htmlspecialchars($ev['sub'] ?? '');
            echo '<div class="cal-ev ' . $cls . '" title="' . $title . '">';
            echo '  <div class="cal-ev-label">' . $label . '</div>';
            if ($sub !== '') {
                echo '  <div class="cal-ev-sub">' . $sub . '</div>';
            }
            echo '</div>';
        }
        echo '  </div>';
        echo '</div>';
    }

    // Trailing empty cells
    $totalCells = $startWeekday + $daysInMonth;
    $rem = $totalCells % 7;
    if ($rem !== 0) {
        for ($i = $rem; $i < 7; $i++) {
            echo '<div class="cal-cell cal-empty"></div>';
        }
    }

    echo '  </div>';
    echo '</div>';
}
?>

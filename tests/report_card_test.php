<?php
/**
 * Offline regression checks for report card formatting and CSV safety helpers.
 *
 * Run with: php tests/report_card_test.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This test must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/includes/report_card_helpers.php';

$checks = [];
$checks['percentage computes normally'] = abs(reportCardPercentage(80, 100) - 80.0) < 0.001;
$checks['percentage handles a zero maximum safely'] = abs(reportCardPercentage(25, 0) - 25.0) < 0.001;
$checks['percent formatting rounds and appends percent'] = reportCardFormatPercent(78.84) === '78.8%';
$checks['percent formatting handles missing values'] = reportCardFormatPercent(null) === '—';
$checks['signed formatting adds a plus for gains'] = reportCardFormatSigned(7.2) === '+7.2';
$checks['signed formatting keeps negative values negative'] = reportCardFormatSigned(-2.1) === '-2.1';
$checks['mark formatting trims trailing zero decimals'] = reportCardFormatMark(72) === '72'
    && reportCardFormatMark(72.5) === '72.5'
    && reportCardFormatMark(null) === '—';
$checks['dates format for display'] = reportCardFormatDate('2026-10-15') === '15 Oct 2026'
    && reportCardFormatDate('') === '—';
$checks['term labels describe all terms'] = reportCardTermLabel('') === 'All terms'
    && reportCardTermLabel('Term 1') === 'Term 1';
$checks['grade badge classes map correctly'] = reportCardGradeBadgeClass('A') === 'green'
    && reportCardGradeBadgeClass('C') === 'amber'
    && reportCardGradeBadgeClass('F') === 'red';
$checks['csv cells neutralise formula prefixes'] = reportCardCsvCell('=SUM(A1:A2)') === "'=SUM(A1:A2)"
    && reportCardCsvCell('+cmd') === "'+cmd"
    && reportCardCsvCell('ordinary text') === 'ordinary text';
$checks['csv numeric cells stay numeric'] = reportCardCsvCell(-2.5) === '-2.5' && reportCardCsvCell(10) === '10';
$filename = reportCardCsvFilename([
    'student' => ['username' => 'Hanna Tesfaye'],
    'filters' => ['year' => '2026/2027', 'term' => 'Term 1'],
]);
$checks['csv filename is sanitized'] = $filename === 'report_card_hanna_tesfaye_2026_2027_term_1.csv';
$filenameAll = reportCardCsvFilename([
    'student' => ['username' => 'hanna'],
    'filters' => ['year' => '2026/2027', 'term' => ''],
]);
$checks['csv filename marks all terms'] = $filenameAll === 'report_card_hanna_2026_2027_all_terms.csv';

$failed = 0;
foreach ($checks as $label => $passed) {
    if ($passed) {
        fwrite(STDOUT, 'ok - ' . $label . "\n");
        continue;
    }
    fwrite(STDOUT, 'FAIL - ' . $label . "\n");
    $failed++;
}
if ($failed > 0) {
    fwrite(STDERR, $failed . " report card check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "All report card checks passed.\n");

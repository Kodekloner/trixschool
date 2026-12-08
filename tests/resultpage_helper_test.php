<?php

require_once __DIR__ . '/../helper/resultpage_helper.php';

function assert_same($expected, $actual, $message)
{
    if ($expected !== $actual) {
        fwrite(
            STDERR,
            $message . PHP_EOL
            . 'Expected: ' . var_export($expected, true) . PHP_EOL
            . 'Actual:   ' . var_export($actual, true) . PHP_EOL
        );
        exit(1);
    }
}

assert_same('midterm', normalize_result_page_reltype('mid-term'), 'Mid-term alias should normalize.');
assert_same('midterm', normalize_result_page_reltype('MIDTERM'), 'Midterm should be case insensitive.');
assert_same('termly', normalize_result_page_reltype('termly'), 'Termly should remain termly.');
assert_same('cummulative', normalize_result_page_reltype('cummulative'), 'Legacy cumulative spelling should remain compatible.');
assert_same('cummulative', normalize_result_page_reltype('cumulative'), 'Correct cumulative spelling should be accepted.');
assert_same('', normalize_result_page_reltype('garbage'), 'Unknown result types should be rejected.');
assert_same('3rd', get_result_page_effective_term('Select Term', 'cumulative'), 'Cumulative metadata should use third term.');
assert_same('2nd', get_result_page_effective_term('2nd', 'termly'), 'Termly metadata should retain its selected term.');

assert_same(0.0, safe_result_average(100, 0), 'A zero denominator should return a finite zero.');
assert_same(77.0, safe_result_average(2695, 35), 'Student 179 cumulative average should be 77.');

$cPlusBand = ['RangeStart' => '60', 'RangeEnd' => '69.99'];
assert_same('69.96', format_broadsheet_average(909.5 / 13, $cPlusBand), 'A broadsheet average below 70 should display at two decimals.');
assert_same('70.00', format_broadsheet_average(70, ['RangeStart' => '70', 'RangeEnd' => '74.99']), 'An exact grade boundary should keep two decimals.');
$customBand = ['RangeStart' => '40.442', 'RangeEnd' => '50.678'];
assert_same('40.443', format_broadsheet_average('40.443', $customBand), 'Preserve precision when rounding would display below the assigned band.');
assert_same('50.676', format_broadsheet_average('50.676', $customBand), 'Preserve precision when rounding would display above the assigned band.');
assert_same('69.996', format_broadsheet_average('69.996', null), 'An average in a grade gap should not be displayed inside a band.');
assert_same('0.00', format_broadsheet_average(0, null), 'A zero average should keep two decimals.');

$rows = [
    ['id' => 99, 'term' => 'Select Term', 'domain1' => 5, 'domain2' => 5],
    ['id' => 1, 'term' => '1st', 'domain1' => 4, 'domain2' => 5],
    ['id' => 2, 'term' => '2nd', 'domain1' => 0, 'domain2' => 0],
    ['id' => 3, 'term' => '3rd', 'domain1' => 0, 'domain2' => 0],
];
$latest = find_latest_scored_result_domain_row($rows, 'domain');
assert_same(1, $latest['id'] ?? null, 'Later all-zero placeholders must not replace an earlier scored domain row.');

$rows[] = ['id' => 4, 'term' => '2nd', 'domain1' => 3, 'domain2' => 0];
$latest = find_latest_scored_result_domain_row($rows, 'domain');
assert_same(4, $latest['id'] ?? null, 'The latest term containing a score should be selected.');

$empty = find_latest_scored_result_domain_row(
    [['id' => 5, 'term' => '2nd', 'psycomotor1' => 0]],
    'psycomotor'
);
assert_same(null, $empty, 'All-zero psychomotor placeholders should count as no result.');

echo "resultpage_helper tests passed" . PHP_EOL;

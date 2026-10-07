<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace gradereport_forecast;

use advanced_testcase;
use grade_item;
use grade_report_forecast;
use ReflectionMethod;
use stdClass;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the normalizeGradeValues() method in grade_report_forecast.
 *
 * Covers the MD-998 fix: division-by-zero guard when grademax == 0 (or
 * grademax == grademin for non-scale items).
 *
 * The method is private; we expose it via ReflectionMethod. grade_item objects
 * are partially mocked so that get_parent_category() can return a controlled
 * object without hitting the database.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \grade_report_forecast::normalizeGradeValues
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class normalize_grade_values_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->dirroot . '/grade/report/forecast/lib.php');
        $this->resetAfterTest(true);
    }

    /**
     * Return a grade_report_forecast instance with the constructor bypassed.
     *
     * This lets us exercise the private method in pure-logic isolation.
     *
     * @return grade_report_forecast
     */
    private function make_report_stub(): grade_report_forecast {
        return $this->getMockBuilder(grade_report_forecast::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
    }

    /**
     * Return a partial grade_item mock where get_parent_category() returns
     * an object with the given aggregation constant.
     *
     * @param float $grademax
     * @param float $grademin
     * @param int $gradetype GRADE_TYPE_VALUE | GRADE_TYPE_SCALE
     * @param int $aggregation Parent category aggregation (e.g. GRADE_AGGREGATE_SUM)
     * @return grade_item
     */
    private function make_grade_item_mock(
        float $grademax,
        float $grademin,
        int $gradetype = GRADE_TYPE_VALUE,
        int $aggregation = GRADE_AGGREGATE_WEIGHTED_MEAN2
    ): grade_item {
        $parentcat = new stdClass();
        $parentcat->aggregation = $aggregation;

        $mock = $this->getMockBuilder(grade_item::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_parent_category'])
            ->getMock();

        $mock->grademax = $grademax;
        $mock->grademin = $grademin;
        $mock->gradetype = $gradetype;

        $mock->method('get_parent_category')->willReturn($parentcat);

        return $mock;
    }

    /**
     * Invoke the private normalizeGradeValues() method via reflection.
     *
     * @param grade_report_forecast $report
     * @param array $gradeitems (passed by reference inside the method)
     * @param array $gradevalues
     * @return array The returned normalised values.
     */
    private function call_normalize(
        grade_report_forecast $report,
        array &$gradeitems,
        array $gradevalues
    ): array {
        $method = new ReflectionMethod(grade_report_forecast::class, 'normalizeGradeValues');
        $method->setAccessible(true);
        return $method->invoke($report, $gradeitems, $gradevalues);
    }

    /**
     * Normal case: non-scale item, grademax=100, grademin=0, value=50.
     * Expected normalised value = 50 / (100 - 0) = 0.5.
     */
    public function test_normal_value_item_normalizes_correctly(): void {
        $report = $this->make_report_stub();

        $item = $this->make_grade_item_mock(100, 0, GRADE_TYPE_VALUE);
        $gradeitems = [1 => $item];
        $gradevalues = [1 => 50];

        $result = $this->call_normalize($report, $gradeitems, $gradevalues);

        $this->assertArrayHasKey(1, $result, 'Valid item must be present in normalised output.');
        $this->assertSame(0.5, $result[1], 'Normalised value must be 50/100 = 0.5.');
        $this->assertArrayHasKey(1, $gradeitems, 'Valid item must not be removed from gradeitems.');
    }

    /**
     * Zero-denominator case: non-scale item, grademax=0, grademin=0.
     * Must be silently skipped, with no DivisionByZeroError and no output entry.
     */
    public function test_zero_denominator_item_is_skipped_without_exception(): void {
        $report = $this->make_report_stub();

        $item = $this->make_grade_item_mock(0, 0, GRADE_TYPE_VALUE);
        $gradeitems = [2 => $item];
        $gradevalues = [2 => 0];

        $result = $this->call_normalize($report, $gradeitems, $gradevalues);

        $this->assertArrayNotHasKey(2, $result, 'Zero-denominator item must not appear in normalised output.');
    }

    /**
     * Scale item with SUM aggregation and grademax=0.
     * Must be skipped without any exception.
     */
    public function test_scale_item_sum_aggregation_zero_grademax_is_skipped(): void {
        $report = $this->make_report_stub();

        $item = $this->make_grade_item_mock(0, 0, GRADE_TYPE_SCALE, GRADE_AGGREGATE_SUM);
        $gradeitems = [3 => $item];
        $gradevalues = [3 => 1];

        $result = $this->call_normalize($report, $gradeitems, $gradevalues);

        $this->assertArrayNotHasKey(3, $result, 'Scale/SUM item with grademax=0 must not appear in output.');
    }

    /**
     * Scale item with non-SUM aggregation, value > 1, and grademax=0.
     * Must be skipped without any exception.
     */
    public function test_scale_item_non_sum_value_gt1_zero_grademax_is_skipped(): void {
        $report = $this->make_report_stub();

        $item = $this->make_grade_item_mock(0, 0, GRADE_TYPE_SCALE, GRADE_AGGREGATE_WEIGHTED_MEAN2);
        $gradeitems = [4 => $item];
        // Value > 1 triggers the grademax division branch.
        $gradevalues = [4 => 5];

        $result = $this->call_normalize($report, $gradeitems, $gradevalues);

        $this->assertArrayNotHasKey(4, $result, 'Scale/non-SUM item (value>1, grademax=0) must not appear in output.');
    }

    /**
     * Mixed items: one zero-denominator and one valid (grademax=100).
     * Only the valid item must appear in the normalised output; the
     * zero-denominator item must be excluded.
     */
    public function test_mixed_items_only_valid_items_are_normalised(): void {
        $report = $this->make_report_stub();

        $validitem = $this->make_grade_item_mock(100, 0, GRADE_TYPE_VALUE);
        $invaliditem = $this->make_grade_item_mock(0, 0, GRADE_TYPE_VALUE);

        $gradeitems = [10 => $validitem, 11 => $invaliditem];
        $gradevalues = [10 => 75, 11 => 0];

        $result = $this->call_normalize($report, $gradeitems, $gradevalues);

        $this->assertArrayHasKey(10, $result, 'Valid item must be present in normalised output.');
        $this->assertSame(0.75, $result[10], 'Valid item must be normalised to 75/100 = 0.75.');
        $this->assertArrayNotHasKey(11, $result, 'Zero-denominator item must be absent from normalised output.');
        $this->assertArrayHasKey(10, $gradeitems, 'Valid item must remain in gradeitems.');
    }

    /**
     * Edge case: grademax equals grademin, both non-zero (e.g. max=5, min=5).
     * Denominator (grademax - grademin) is zero; item must be skipped without exception.
     */
    public function test_grademax_equals_nonzero_grademin_is_skipped(): void {
        $report = $this->make_report_stub();

        $item = $this->make_grade_item_mock(5, 5, GRADE_TYPE_VALUE);
        $gradeitems = [5 => $item];
        $gradevalues = [5 => 5];

        $result = $this->call_normalize($report, $gradeitems, $gradevalues);

        $this->assertArrayNotHasKey(5, $result, 'Item with grademax==grademin must not appear in output.');
    }
    /**
     * Data for odd (non-zero-based) grade ranges, checked against core grade_category::aggregate_grades():
     * Natural assumes grademin 0, every other aggregation maps grademin..grademax onto 0..1.
     *
     * @return array
     */
    public static function odd_range_provider(): array {
        return [
            'natural, -10..10 graded 10' => [10, -10, GRADE_TYPE_VALUE, GRADE_AGGREGATE_SUM, 10, 1.0],
            'simple weighted, -10..10 graded 0' => [10, -10, GRADE_TYPE_VALUE, GRADE_AGGREGATE_WEIGHTED_MEAN2, 0, 0.5],
            'natural, 50..100 graded 100' => [100, 50, GRADE_TYPE_VALUE, GRADE_AGGREGATE_SUM, 100, 1.0],
            'mean, 50..100 graded 75' => [100, 50, GRADE_TYPE_VALUE, GRADE_AGGREGATE_MEAN, 75, 0.5],
            'natural, scale 1..4 graded 2' => [4, 1, GRADE_TYPE_SCALE, GRADE_AGGREGATE_SUM, 2, 0.5],
            'mean, scale 1..4 graded 2' => [4, 1, GRADE_TYPE_SCALE, GRADE_AGGREGATE_MEAN, 2, 1 / 3],
        ];
    }

    /**
     * Items whose grademin is not 0 must be normalised the way core does it. Before the fix a 50..100 item graded 100
     * normalised to 2.0 (the course total showed 125% and an A for a student on 75%).
     *
     * @dataProvider odd_range_provider
     * @param float $max
     * @param float $min
     * @param int $type
     * @param int $aggregation
     * @param float $value
     * @param float $expected
     */
    public function test_odd_ranges_normalise_like_core(float $max, float $min, int $type, int $aggregation,
            float $value, float $expected): void {
        $report = $this->make_report_stub();
        $item = $this->make_grade_item_mock($max, $min, $type, $aggregation);
        $gradeitems = [7 => $item];

        $result = $this->call_normalize($report, $gradeitems, [7 => $value]);

        $this->assertEqualsWithDelta($expected, $result[7], 0.000001);
        $this->assertEqualsWithDelta(
            \grade_grade::standardise_score($value, $aggregation == GRADE_AGGREGATE_SUM ? 0 : $min, $max, 0, 1),
            $result[7], 0.000001, 'Must match core standardise_score().');
    }
}

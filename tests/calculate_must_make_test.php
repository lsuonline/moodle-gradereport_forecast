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
use grade_report_forecast;
use ReflectionMethod;
use ReflectionProperty;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the calculateMustMake() guard on empty ungradedGradeItemKey (MD-998).
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \grade_report_forecast::calculateMustMake
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class calculate_must_make_test extends advanced_testcase {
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
     * Return a grade_report_forecast stub with constructor bypassed and
     * ungradedGradeItemKey set to the given value.
     *
     * @param mixed $key
     * @return grade_report_forecast
     */
    private function make_report_with_key($key): grade_report_forecast {
        $report = $this->getMockBuilder(grade_report_forecast::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();

        $prop = new ReflectionProperty(grade_report_forecast::class, 'ungradedGradeItemKey');
        $prop->setAccessible(true);
        $prop->setValue($report, $key);

        return $report;
    }

    /**
     * When ungradedGradeItemKey is null, calculateMustMake() must return [] immediately.
     */
    public function test_calculate_must_make_returns_empty_when_key_is_null(): void {
        $report = $this->make_report_with_key(null);

        $method = new ReflectionMethod(grade_report_forecast::class, 'calculateMustMake');
        $method->setAccessible(true);
        $result = $method->invoke($report);

        $this->assertSame([], $result, 'calculateMustMake() must return [] when ungradedGradeItemKey is empty.');
    }

    /**
     * When ungradedGradeItemKey is an empty string, calculateMustMake() must return [].
     */
    public function test_calculate_must_make_returns_empty_when_key_is_empty_string(): void {
        $report = $this->make_report_with_key('');

        $method = new ReflectionMethod(grade_report_forecast::class, 'calculateMustMake');
        $method->setAccessible(true);
        $result = $method->invoke($report);

        $this->assertSame([], $result, 'calculateMustMake() must return [] when ungradedGradeItemKey is empty string.');
    }
}

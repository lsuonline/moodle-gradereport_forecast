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
use context_course;
use grade_report_forecast;

defined('MOODLE_INTERNAL') || die();

/**
 * Rendering of a zero-range (max grade 0) item in the Projected Grades table (MD-998).
 *
 * Found by the 2026-10-07 Snap Playwright pass: the zero-range item was correctly
 * marked "static" with an empty input name, but print_table() still drew a text box
 * (name="", placeholder "0 - 0") that a student could type into with no effect.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \grade_report_forecast::print_table
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class zero_range_render_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->dirroot . '/grade/report/forecast/lib.php');
        // LSU core reads $CFG->manipulate_categories in grade_item::is_raw_used(); ensure it is defined.
        $CFG->manipulate_categories = 0;
        $this->resetAfterTest(true);
    }

    /**
     * An ungraded zero-range item renders as a plain dash, while a normal ungraded item keeps its input.
     */
    public function test_zero_range_item_renders_no_input(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');

        $normal = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Normal item',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 100, 'grademin' => 0]);
        $zero = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Zero max item',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 0, 'grademin' => 0]);

        // Freshly created items are flagged needsupdate; without a regrade every cell renders "Error".
        grade_regrade_final_grades($course->id);

        $this->setUser($student);
        $report = new grade_report_forecast($course->id, null, context_course::instance($course->id), $student->id);
        $this->assertTrue((bool) $report->fill_table());
        $html = $report->print_table(true);

        // The normal ungraded item is still a live forecast input.
        $this->assertStringContainsString('name="input-gradeitem-' . $normal->id . '"', $html);
        // The zero-range item is static and must not get any input at all.
        $this->assertStringContainsString('fcst-static-item-' . $zero->id . ' ', $html);
        $this->assertStringNotContainsString('name="input-gradeitem-' . $zero->id . '"', $html);
        $this->assertStringNotContainsString('name=""', $html, 'No nameless input may be rendered.');
        $this->assertMatchesRegularExpression(
            '~<td[^>]*fcst-static-item-' . $zero->id . '\s[^>]*>-</td>~', $html,
            'The zero-range cell must show the plain "-" no-grade marker.');
    }
}

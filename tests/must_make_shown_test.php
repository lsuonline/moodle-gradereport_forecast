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
use ReflectionProperty;
use context_course;

defined('MOODLE_INTERNAL') || die();

/**
 * End-to-end test for the "Must make" modal trigger path (MD-998).
 *
 * Robert's scenario: a course with two ungraded 0-10 activity items, a student
 * fills exactly ONE forecast input, leaving exactly one item ungraded. In that
 * state the report must:
 *   - report shouldShowMustMake() == true (totalUngradedItemCount - inputGradeItemCount == 1),
 *   - set ungradedGradeItemKey to the id of the item still left EMPTY, and
 *   - build a non-empty mustMakeArray keyed by every letter-grade boundary.
 *
 * These assertions exercise the real construct -> getJsonResponse() path used by
 * io.php (the AJAX endpoint), which is what the browser hits on every keystroke.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \grade_report_forecast::shouldShowMustMake
 * @covers     \grade_report_forecast::calculateMustMake
 * @covers     \grade_report_forecast::getCategoryGradeItemValuesArray
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class must_make_shown_test extends advanced_testcase {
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
     * Build a course with two ungraded 0-10 assignment grade items and an enrolled student.
     *
     * @return array [stdClass $course, stdClass $student, grade_item $item1, grade_item $item2]
     */
    private function build_two_ungraded_items_course(): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();

        $studentrole = $DB->get_record('role', ['shortname' => 'student']);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, $studentrole->id);

        // Two assignment activities, each with a 0-10 grade item, and NO grades for the student.
        $assign1 = $this->getDataGenerator()->create_module('assign',
            ['name' => 'Task one', 'course' => $course->id, 'grade' => 10]);
        $assign2 = $this->getDataGenerator()->create_module('assign',
            ['name' => 'Task two', 'course' => $course->id, 'grade' => 10]);

        $item1 = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign1->id, 'courseid' => $course->id,
        ]);
        $item2 = grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign2->id, 'courseid' => $course->id,
        ]);

        return [$course, $student, $item1, $item2];
    }

    /**
     * Read a private property from the report instance.
     *
     * @param grade_report_forecast $report
     * @param string $name
     * @return mixed
     */
    private function read_private($report, string $name) {
        $prop = new ReflectionProperty(grade_report_forecast::class, $name);
        $prop->setAccessible(true);
        return $prop->getValue($report);
    }

    /**
     * Filling exactly one of two ungraded items must trigger the must-make modal,
     * point ungradedGradeItemKey at the EMPTY item, and produce a fully-keyed mustMakeArray.
     */
    public function test_one_of_two_ungraded_filled_shows_must_make(): void {
        [$course, $student, $item1, $item2] = $this->build_two_ungraded_items_course();

        $this->setUser($student);
        $context = context_course::instance($course->id);

        // Emulate the io.php POST: BOTH items appear as input-gradeitem-<id> (that is how the
        // total ungraded count is derived), but only item1 carries an entered value. item2 is
        // left blank => it is the sole remaining ungraded item.
        $input = [
            'input-gradeitem-' . $item1->id => '8',
            'input-gradeitem-' . $item2->id => '',
        ];

        $report = new grade_report_forecast($course->id, null, $context, $student->id, null, $input);

        // Drive the real AJAX path; this populates ungradedGradeItemKey + mustMakeArray as a side effect.
        $json = $report->getJsonResponse();
        $response = json_decode($json, true);

        $this->assertTrue((bool) $response['showMustMake'],
            'showMustMake must be true when exactly one of two ungraded items is left blank.');

        $key = $this->read_private($report, 'ungradedGradeItemKey');
        $this->assertEquals($item2->id, $key,
            'ungradedGradeItemKey must be the id of the item left EMPTY (item2), not the filled one.');

        $mustmake = $this->read_private($report, 'mustMakeArray');
        $this->assertNotEmpty($mustmake, 'mustMakeArray must be non-empty when a must-make item exists.');
        $this->assertNotEmpty($response['mustMakeArray'],
            'mustMakeArray must be present and non-empty in the JSON response.');
        // JSON serialisation coerces float values (e.g. 4.0 -> 4), so compare keys, not strict values.
        $this->assertSame(array_keys($mustmake), array_keys($response['mustMakeArray']),
            'The JSON response must expose the same per-boundary cells as the computed mustMakeArray.');

        // Every letter-grade boundary must have a corresponding cell key (must-make-letter-id-<boundary>).
        $letters = $this->read_private($report, 'letters');
        $this->assertNotEmpty($letters, 'The course must have default grade letters.');
        foreach (array_keys($letters) as $boundary) {
            $cellid = 'must-make-letter-id-' . str_replace('.', '-', $boundary);
            $this->assertArrayHasKey($cellid, $mustmake,
                "mustMakeArray must contain a cell for every letter boundary ($cellid).");
        }
        $this->assertCount(count($letters), $mustmake,
            'mustMakeArray must contain exactly one entry per letter-grade boundary.');
    }

    /**
     * Negative case: BOTH items left blank (diff == 2) must NOT show must-make.
     */
    public function test_both_ungraded_blank_does_not_show_must_make(): void {
        [$course, $student, $item1, $item2] = $this->build_two_ungraded_items_course();

        $this->setUser($student);
        $context = context_course::instance($course->id);

        $input = [
            'input-gradeitem-' . $item1->id => '',
            'input-gradeitem-' . $item2->id => '',
        ];

        $report = new grade_report_forecast($course->id, null, $context, $student->id, null, $input);
        $response = json_decode($report->getJsonResponse(), true);

        $this->assertFalse((bool) $response['showMustMake'],
            'showMustMake must be false when two items remain ungraded (diff == 2).');
        $this->assertEmpty($response['mustMakeArray'],
            'mustMakeArray must stay empty when the must-make modal should not show.');
    }

    /**
     * Negative case: BOTH items filled (diff == 0) must NOT show must-make.
     */
    public function test_both_ungraded_filled_does_not_show_must_make(): void {
        [$course, $student, $item1, $item2] = $this->build_two_ungraded_items_course();

        $this->setUser($student);
        $context = context_course::instance($course->id);

        $input = [
            'input-gradeitem-' . $item1->id => '7',
            'input-gradeitem-' . $item2->id => '9',
        ];

        $report = new grade_report_forecast($course->id, null, $context, $student->id, null, $input);
        $response = json_decode($report->getJsonResponse(), true);

        $this->assertFalse((bool) $response['showMustMake'],
            'showMustMake must be false when both items are filled (diff == 0).');
        $this->assertEmpty($response['mustMakeArray'],
            'mustMakeArray must stay empty when the must-make modal should not show.');
    }
}

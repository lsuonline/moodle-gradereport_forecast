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
use grade_category;
use grade_item;
use grade_report_forecast;

defined('MOODLE_INTERNAL') || die();

/**
 * Mean-of-grades categories with nothing left to aggregate (MD-998).
 *
 * Found by adversarial review: after zero-range items are dropped (or ungraded items are
 * excluded), an empty list reached core's mean aggregation, which divides by the item count
 * and throws DivisionByZeroError; the on-load AJAX call then left every total on a spinner.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \grade_report_forecast::getJsonResponse
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class empty_aggregate_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->dirroot . '/grade/report/forecast/lib.php');
        $CFG->manipulate_categories = 0;
        // LSU core only recomputes manual grade items when this is on; harmless on upstream.
        $CFG->grade_item_manual_recompute = 1;
        $this->resetAfterTest(true);
    }

    /**
     * Build a course whose course category and one sub-category use Mean of grades.
     *
     * @return array [course, student, subcategory]
     */
    private function build(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');

        $coursecat = grade_category::fetch_course_category($course->id);
        $coursecat->aggregation = GRADE_AGGREGATE_MEAN;
        $coursecat->aggregateonlygraded = 1;
        $coursecat->update();

        $sub = $gen->create_grade_category(['courseid' => $course->id, 'fullname' => 'Mean sub',
            'aggregation' => GRADE_AGGREGATE_MEAN, 'aggregateonlygraded' => 1]);
        return [$course, $student, $sub];
    }

    /**
     * Run the same call io.php makes and return the decoded response.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @return array
     */
    private function respond($course, $student): array {
        grade_regrade_final_grades($course->id);
        $this->setUser($student);
        $report = new grade_report_forecast($course->id, null, context_course::instance($course->id), $student->id, null, []);
        $json = $report->getJsonResponse();
        $this->assertIsString($json);
        $data = json_decode($json, true);
        $this->assertIsArray($data, 'io.php response must be valid JSON');
        return $data;
    }

    /**
     * A Mean category whose only item has max grade 0 (graded 0, as H5P does) must not divide by zero.
     */
    public function test_mean_category_with_only_zero_range_item(): void {
        [$course, $student, $sub] = $this->build();
        $gen = $this->getDataGenerator();
        $zero = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Zero max',
            'categoryid' => $sub->id, 'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 0, 'grademin' => 0]);
        $normal = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Normal',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 100, 'grademin' => 0]);
        grade_item::fetch(['id' => $zero->id])->update_final_grade($student->id, 0);
        grade_item::fetch(['id' => $normal->id])->update_final_grade($student->id, 80);

        $data = $this->respond($course, $student);
        $this->assertStringContainsString('pts', $data['course']);
    }

    /**
     * A Mean course where nothing is graded yet (exclude empty grades) must not divide by zero.
     */
    public function test_mean_course_with_nothing_graded(): void {
        [$course, $student, $sub] = $this->build();
        $this->getDataGenerator()->create_grade_item(['courseid' => $course->id, 'itemname' => 'Ungraded',
            'categoryid' => $sub->id, 'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 100, 'grademin' => 0]);

        $data = $this->respond($course, $student);
        $this->assertSame('-', $data['course']);
    }
}

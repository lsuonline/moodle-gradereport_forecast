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
use grade_item;
use grade_report_forecast;

/**
 * MD-998: the numbers in the must-make modal, checked against hand computation.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \grade_report_forecast
 */
final class must_make_values_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/lib.php');
        require_once($CFG->dirroot . '/grade/report/forecast/lib.php');
        // LSU core: is_raw_used() reads manipulate_categories, and manual-item grades need the recompute flag.
        $CFG->manipulate_categories = 0;
        $CFG->grade_item_manual_recompute = 1;
        $this->resetAfterTest(true);
    }

    /**
     * Course (Natural) with a student and manual items; grades null = ungraded.
     *
     * @param array $items name => [grademax, grade|null, hidden]
     * @return array [course, student, grade_item[] by name]
     */
    private function build(array $items): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['showgrades' => 1]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        $made = [];
        foreach ($items as $name => [$max, $grade, $hidden]) {
            $rec = $gen->create_grade_item(['courseid' => $course->id, 'itemname' => $name,
                'gradetype' => GRADE_TYPE_VALUE, 'grademax' => $max, 'grademin' => 0]);
            $made[$name] = grade_item::fetch(['id' => $rec->id]);
            if ($grade !== null) {
                $made[$name]->update_final_grade($student->id, $grade, 'manual');
            }
            if ($hidden) {
                $made[$name]->set_hidden(1);
            }
        }
        grade_regrade_final_grades($course->id);
        return [$course, $student, $made];
    }

    /**
     * Run the io.php path as the student and return [response, cell value by letter].
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param array $post
     * @return array
     */
    private function must_make(\stdClass $course, \stdClass $student, array $post): array {
        $this->setUser($student);
        $context = context_course::instance($course->id);
        $report = new grade_report_forecast($course->id, null, $context, $student->id, null, $post);
        $response = json_decode($report->getJsonResponse(), true);
        $byletter = [];
        foreach (grade_get_letters($context) as $boundary => $letter) {
            $cell = 'must-make-letter-id-' . str_replace('.', '-', $boundary);
            $byletter[$letter] = isset($response['mustMakeArray'][$cell])
                ? html_entity_decode((string) $response['mustMakeArray'][$cell]) : null;
        }
        return [$response, $byletter];
    }

    /**
     * Two 0-5 items, the first graded 5: each point of the second moves the total by 10%, so the floored percentage
     * never equals most boundaries exactly. The old search answered X (impossible) for them, including A at 5/5.
     * Total = (5 + x) / 10.
     */
    public function test_coarse_item_gets_smallest_passing_value(): void {
        [$course, $student, $items] = $this->build(['Essay' => [5, 5, false], 'Final' => [5, null, false]]);

        [$response, $cells] = $this->must_make($course, $student, ['input-gradeitem-' . $items['Final']->id => '']);

        $this->assertTrue($response['showMustMake']);
        $this->assertSame('5', $cells['A'], '5/5 gives 100%, so an A is reachable with 5.');
        $this->assertSame('4', $cells['A-'], '4 gives 90%.');
        $this->assertSame('4', $cells['B+'], '87% needs 4 (3 gives only 80%).');
        $this->assertSame('3', $cells['C'], '73% needs 3.');
        $this->assertSame('2', $cells['D+'], '67% needs 2.');
        $this->assertSame('1', $cells['D'], '60% needs 1.');
        $this->assertSame('✓', $cells['F']);
    }

    /**
     * Fine-grained case, hand checked: 80 + 90 graded, a 0-100 item left. Total = (170 + x) / 300.
     * B (83%) needs 79 (78 gives 82.67%); B+ (87%) needs 91 (90 gives 86.67%).
     */
    public function test_fine_item_matches_hand_computation(): void {
        [$course, $student, $items] = $this->build(['E1' => [100, 80, false], 'E2' => [100, 90, false],
            'Final' => [100, null, false]]);

        [, $cells] = $this->must_make($course, $student, ['input-gradeitem-' . $items['Final']->id => '']);

        $this->assertSame('79', $cells['B']);
        $this->assertSame('91', $cells['B+']);
        $this->assertSame('100', $cells['A-']);
        $this->assertSame('✕', $cells['A']);
    }

    /**
     * A hidden ungraded item the student has no input for must not hijack the search. Essay 80, Final blank,
     * hidden item ungraded (left out, aggregate only graded): total = (80 + x) / 200, so D (60%) needs 40.
     * Before the fix the search wrote its attempts into the hidden item and reported D = 100.
     */
    public function test_hidden_ungraded_item_does_not_hijack_target(): void {
        [$course, $student, $items] = $this->build(['Essay' => [100, 80, false], 'Final' => [100, null, false],
            'Hidden later' => [100, null, true]]);

        [$response, $cells] = $this->must_make($course, $student, ['input-gradeitem-' . $items['Final']->id => '']);

        $this->assertTrue($response['showMustMake']);
        $this->assertEquals($items['Final']->id, $response['ungradedGradeItemKey']);
        $this->assertSame('40', $cells['D']);
        $this->assertSame('80', $cells['B-']);
        $this->assertSame('100', $cells['A-']);
    }

    /**
     * Junk typed or posted into an input must not reach the arithmetic (it used to 500 with a TypeError).
     */
    public function test_non_numeric_input_is_ignored(): void {
        [$course, $student, $items] = $this->build(['Essay' => [100, 80, false], 'Final' => [100, null, false]]);
        $key = 'input-gradeitem-' . $items['Final']->id;

        foreach (['0x10', 'abc', '50%', ['5']] as $junk) {
            [$response] = $this->must_make($course, $student, [$key => $junk]);
            $this->assertStringContainsString('80.00%', $response['course'], 'Junk must be ignored: ' . json_encode($junk));
        }
        [$response] = $this->must_make($course, $student, [$key => ' 1e2 ']);
        $this->assertStringContainsString('90.00%', $response['course'], 'A real number with spaces is still accepted.');
    }
}

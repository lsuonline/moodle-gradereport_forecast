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

defined('MOODLE_INTERNAL') || die();

/**
 * Access rules for the projected-grades AJAX endpoint (io.php) — MD-998.
 *
 * Found by the 2026-10-07 Snap Playwright pass: io.php only called require_login(), so a
 * student could POST courseid + another student's userid and read that student's
 * projected course total.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2026 Louisiana State University
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::gradereport_forecast_can_view_user
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class io_access_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->dirroot . '/grade/report/forecast/lib.php');
        $CFG->manipulate_categories = 0;
        $this->resetAfterTest(true);
    }

    /**
     * Build a course with a teacher and two students.
     *
     * @return array [course, context, teacher, student1, student2]
     */
    private function build(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['showgrades' => 1]);
        $teacher = $gen->create_user();
        $s1 = $gen->create_user();
        $s2 = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->enrol_user($s1->id, $course->id, 'student');
        $gen->enrol_user($s2->id, $course->id, 'student');
        return [$course, context_course::instance($course->id), $teacher, $s1, $s2];
    }

    /**
     * A student sees their own forecast but not a classmate's.
     */
    public function test_student_own_only(): void {
        [$course, $context, , $s1, $s2] = $this->build();
        $this->setUser($s1);
        $this->assertTrue(gradereport_forecast_can_view_user($course, $context, $s1->id));
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, $s2->id));
    }

    /**
     * A grader may view any student's forecast.
     */
    public function test_teacher_can_view_students(): void {
        [$course, $context, $teacher, $s1, $s2] = $this->build();
        $this->setUser($teacher);
        $this->assertTrue(gradereport_forecast_can_view_user($course, $context, $s1->id));
        $this->assertTrue(gradereport_forecast_can_view_user($course, $context, $s2->id));
    }

    /**
     * When the course disables the forecast for students, a student cannot use it even for themselves.
     */
    public function test_student_blocked_when_disabled_for_students(): void {
        [$course, $context, , $s1] = $this->build();
        grade_set_setting($course->id, 'report_forecast_enabledforstudents', 0);
        $this->setUser($s1);
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, $s1->id));
    }

    /**
     * A user who is not enrolled (no forecast:view in the course) is refused, as are unknown users.
     */
    public function test_outsider_and_unknown_user_refused(): void {
        [$course, $context, , $s1] = $this->build();
        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, $s1->id));
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, $outsider->id));

        $this->setAdminUser();
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, 999999));
    }

    /**
     * Under separate groups, a non-editing teacher without accessallgroups only sees their own groups.
     */
    public function test_separate_groups_teacher_limited_to_own_group(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['showgrades' => 1, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $context = context_course::instance($course->id);
        $teacher = $gen->create_user();
        $mine = $gen->create_user();
        $theirs = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $gen->enrol_user($mine->id, $course->id, 'student');
        $gen->enrol_user($theirs->id, $course->id, 'student');
        $ga = $gen->create_group(['courseid' => $course->id]);
        $gb = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $teacher->id]);
        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $mine->id]);
        $gen->create_group_member(['groupid' => $gb->id, 'userid' => $theirs->id]);

        $this->setUser($teacher);
        $this->assertTrue(gradereport_forecast_can_view_user($course, $context, $mine->id));
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, $theirs->id));
    }

    /**
     * A student cannot use it when the course hides the gradebook from students.
     */
    public function test_student_blocked_when_showgrades_off(): void {
        [$course, $context, , $s1] = $this->build();
        $course->showgrades = 0;
        $this->setUser($s1);
        $this->assertFalse(gradereport_forecast_can_view_user($course, $context, $s1->id));
    }
}

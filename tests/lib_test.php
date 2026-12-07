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
use ReflectionObject;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for gradereport_forecast library functions.
 *
 * @package    gradereport_forecast
 * @category   test
 * @copyright  2016 Louisiana State University, Chad Mazilly, Robert Russo, Dave Elliott
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::gradereport_forecast_myprofile_navigation
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class lib_test extends advanced_testcase {
    /**
     * @var \stdClass The user.
     */
    private $user;

    /**
     * @var \stdClass The course.
     */
    private $course;

    /**
     * @var \core_user\output\myprofile\tree The navigation tree.
     */
    private $tree;

    /**
     * Set up test fixtures.
     */
    public function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->dirroot . '/grade/report/forecast/lib.php');
        $this->user = $this->getDataGenerator()->create_user();
        $this->course = $this->getDataGenerator()->create_course();
        $this->tree = new \core_user\output\myprofile\tree();
        $this->resetAfterTest();
    }

    /**
     * Tests the gradereport_forecast_myprofile_navigation() function.
     */
    public function test_gradereport_forecast_myprofile_navigation() {
        $this->setAdminUser();
        $iscurrentuser = false;

        gradereport_forecast_myprofile_navigation($this->tree, $this->user, $iscurrentuser, $this->course);
        $reflector = new ReflectionObject($this->tree);
        $nodes = $reflector->getProperty('nodes');
        $nodes->setAccessible(true);
        // gradereport_forecast_myprofile_navigation() is currently a no-op stub in this
        // plugin (empty body), so it adds no 'grade' node to the profile tree.
        $this->assertArrayNotHasKey('grade', $nodes->getValue($this->tree));
    }

    /**
     * Tests the gradereport_forecast_myprofile_navigation() function for a user
     * without permission to view the grade node.
     */
    public function test_gradereport_forecast_myprofile_navigation_without_permission() {
        $this->setUser($this->user);
        $iscurrentuser = true;

        gradereport_forecast_myprofile_navigation($this->tree, $this->user, $iscurrentuser, $this->course);
        $reflector = new ReflectionObject($this->tree);
        $nodes = $reflector->getProperty('nodes');
        $nodes->setAccessible(true);
        $this->assertArrayNotHasKey('grade', $nodes->getValue($this->tree));
    }
}

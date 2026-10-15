@core @core_grades @gradereport @gradereport_forecast
Feature: Forecast (projected grades) report
  In order to plan my grades in a course
  As a student
  I need the Projected Grades report to load and let me forecast a course total

  Background:
    # LSU core reads $CFG->manipulate_categories in grade_item::is_raw_used(); ensure it is defined.
    Given the following config values are set as admin:
      | manipulate_categories | 0 |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |

  Scenario: A student can open the Projected Grades report and see their graded and ungraded items
    Given the following "activities" exist:
      | activity | course | idnumber | name          | grade |
      | assign   | C1     | a1       | Graded task   | 100   |
      | assign   | C1     | a2       | Ungraded task | 100   |
    And the following "grade grades" exist:
      | gradeitem   | user     | grade |
      | Graded task | student1 | 80.00 |
    When I am on the "Course 1" "grades > Forecast report > view" page logged in as "student1"
    Then I should see "Graded task"
    And I should see "Ungraded task"
    And I should see "Course total"
    # The ungraded item is rendered as a hypothetical-grade input (name prefixed input-gradeitem-).
    And "//input[starts-with(@name,'input-gradeitem-')]" "xpath_element" should exist

  @javascript
  Scenario: MD-998 A zero-max grade item does not hang the Projected Grades calculator
    # An H5P activity always creates a grade item with grademax 0. Before MD-998 the
    # projected-grade calculator divided by that zero range and the AJAX recalculation
    # (which now runs on page load) hung forever, so the course total never rendered.
    Given the following "grade items" exist:
      | itemname       | course | gradetype | grademax |
      | Zero max item  | C1     | value     | 0        |
    And the following "activities" exist:
      | activity | course | idnumber | name        | grade |
      | assign   | C1     | a1       | Graded task | 100   |
    And the following "grade grades" exist:
      | gradeitem   | user     | grade |
      | Graded task | student1 | 75.00 |
    # Grade the zero-max item too (H5P writes a 0 on attempt): an ungraded zero-max item is
    # filtered out before the old division, so only a graded one reaches the divide-by-zero.
    And the following "grade grades" exist:
      | gradeitem     | user     | grade |
      | Zero max item | student1 | 0.00  |
    When I am on the "Course 1" "grades > Forecast report > view" page logged in as "student1"
    Then I should see "Zero max item"
    And I should see "Graded task"
    And I should see "Course total"
    # If the zero-range item had caused a divide-by-zero hang, the course-total cell would
    # stay stuck on the AJAX spinner instead of resolving to a projected total (with "pts").
    And I wait until the page is ready
    And "//td[contains(@class,'fcst-course')][contains(., 'pts')]" "xpath_element" should exist
    And "//td[contains(@class,'fcst-course')]//img[contains(@src,'spinner')]" "xpath_element" should not exist

  @javascript
  Scenario: MD-998 Filling one of two ungraded items pops the must-make modal
    # Robert's scenario: with the must-make feature enabled and exactly one item left
    # ungraded, entering a hypothetical grade for the OTHER item must surface the
    # "must make" modal telling the student what score they still need per letter grade.
    Given the following config values are set as admin:
      | grade_report_forecast_mustmakeenabled | 1 |
    And the following "activities" exist:
      | activity | course | idnumber | name     | grade |
      | assign   | C1     | a1       | Task one | 10    |
      | assign   | C1     | a2       | Task two | 10    |
    When I am on the "Course 1" "grades > Forecast report > view" page logged in as "student1"
    And I wait until the page is ready
    # Two ungraded inputs exist; fill the first one, leaving exactly one item ungraded.
    And I set the field with xpath "(//input[starts-with(@name,'input-gradeitem-')])[1]" to "8"
    And I wait "3" seconds
    Then "#mustMakeModal" "css_element" should be visible
    # The letter-boundary cells must be populated (not blank) with the required score / check / X.
    And "//td[starts-with(@id,'must-make-letter-id-')][normalize-space(.)!='']" "xpath_element" should exist

  @javascript
  Scenario: MD-998 Entering a hypothetical grade updates the projected course total without error
    Given the following "activities" exist:
      | activity | course | idnumber | name          | grade |
      | assign   | C1     | a1       | Graded task   | 100   |
      | assign   | C1     | a2       | Ungraded task | 100   |
    And the following "grade grades" exist:
      | gradeitem   | user     | grade |
      | Graded task | student1 | 60.00 |
    When I am on the "Course 1" "grades > Forecast report > view" page logged in as "student1"
    And I wait until the page is ready
    # Enter a hypothetical 100 for the ungraded item; sending the keystrokes fires the
    # keyup handler that debounces and POSTs to io.php for a fresh projected total.
    And I set the field with xpath "//input[starts-with(@name,'input-gradeitem-')]" to "100"
    And I wait "2" seconds
    Then "//td[contains(@class,'fcst-course')][contains(., 'pts')]" "xpath_element" should exist
    And "//td[contains(@class,'fcst-course')]//img[contains(@src,'spinner')]" "xpath_element" should not exist

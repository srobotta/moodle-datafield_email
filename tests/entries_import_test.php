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

namespace datafield_email;

use dml_exception;
use mod_data\local\importer\csv_entries_importer;

/**
 * Unit tests for importing entries with an email field.
 *
 * @package    datafield_email
 * @category   test
 * @copyright  2024 Stephan Robotta <stephan.robotta@bfh.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\data_field_email::class)]
final class entries_import_test extends \advanced_testcase {
    /**
     * Set up function.
     */
    protected function setUp(): void {
        parent::setUp();

        global $CFG;
        require_once($CFG->dirroot . '/mod/data/lib.php');
        require_once($CFG->dirroot . '/lib/datalib.php');
        require_once($CFG->dirroot . '/lib/csvlib.class.php');
        require_once($CFG->dirroot . '/mod/data/tests/generator/lib.php');
    }

    /**
     * Get the test data.
     *
     * Sets up a database activity instance with an ID field (to identify the records)
     * and an email field, which is the subject under test.
     *
     * @return array
     */
    protected function get_test_data(): array {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_data');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->setUser($teacher);

        $data = $generator->create_instance(['course' => $course->id]);
        $cm = get_coursemodule_from_instance('data', $data->id);

        // Add fields.
        $fieldrecord = new \stdClass();
        $fieldrecord->name = 'ID'; // Identifier of the records for testing.
        $fieldrecord->type = 'number';
        $generator->create_field($fieldrecord, $data);

        $fieldrecord->name = 'Email';
        $fieldrecord->type = 'email';
        $generator->create_field($fieldrecord, $data);

        return [
            'teacher' => $teacher,
            'data' => $data,
            'cm' => $cm,
        ];
    }

    /**
     * Test importing entries that contain an email field.
     *
     * Valid email addresses are imported as they are, while invalid values are
     * cleaned by PARAM_EMAIL and therefore end up empty.
     *
     * @covers \data_field_email::update_content_import()
     * @throws dml_exception
     */
    public function test_import_email(): void {
        [
            'data' => $data,
            'cm' => $cm,
        ] = $this->get_test_data();

        $importer = new csv_entries_importer(
            self::get_fixture_path(__NAMESPACE__, 'test_data_import.csv'),
            'test_data_import.csv'
        );
        $importer->import_csv($cm, $data, 'UTF-8', 'comma');

        $expectedemails = [
            1 => 'first@example.com',
            2 => 'second.user@example.org',
            3 => '', // Invalid email is cleaned by PARAM_EMAIL and stored as empty.
            4 => '', // Must be empty as well, no weird code allowed.
        ];

        $records = $this->get_data_records($data->id);
        $this->assertCount(4, $records);
        foreach ($records as $record) {
            $identifier = $record->items['ID']->content;
            $this->assertEquals(
                $expectedemails[$identifier],
                $record->items['Email']->content,
                "The imported email for the record at position \"$identifier\" " .
                "which is \"{$record->items['Email']->content}\" does not match the expected value " .
                "\"{$expectedemails[$identifier]}\"."
            );
        }
        $this->assertCount(4, $importer->get_added_records_messages());
    }

    /**
     * Returns the records of the data instance.
     *
     * Each record has an item entry, which contains all fields associated with this item.
     * Each field has the parameters name, type and content.
     *
     * @param int $dataid Id of the data instance.
     * @return array The records of the data instance.
     * @throws dml_exception
     */
    private function get_data_records(int $dataid): array {
        global $DB;

        $records = $DB->get_records('data_records', ['dataid' => $dataid]);
        foreach ($records as $record) {
            $sql = 'SELECT f.name, f.type, con.content FROM
                {data_content} con JOIN {data_fields} f ON con.fieldid = f.id
                WHERE con.recordid = :recordid';
            $items = $DB->get_records_sql($sql, ['recordid' => $record->id]);
            $record->items = $items;
        }
        return $records;
    }
}

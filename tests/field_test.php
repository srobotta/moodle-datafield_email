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

/**
 * Unit tests for the email data field type.
 *
 * @package    datafield_email
 * @category   test
 * @copyright  2024 Stephan Robotta <stephan.robotta@bfh.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\data_field_email::class)]
final class field_test extends \advanced_testcase {
    /**
     * @var \mod_data_generator
     */
    protected $generator;

    /**
     * @var \stdClass
     */
    protected $data;

    /**
     * Set up function.
     */
    protected function setUp(): void {
        parent::setUp();

        global $CFG;
        require_once($CFG->dirroot . '/mod/data/lib.php');

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_data');
        $this->data = $this->generator->create_instance(['course' => $course->id]);
    }

    /**
     * Creates a data field of type email.
     *
     * @param int $param1 Whether the email should be rendered as a mailto link (1) or plain text (0).
     * @return \data_field_email The created email field.
     */
    protected function create_field_email(int $param1 = 0): \data_field_email {
        $record = (object)[
            'name' => 'Email',
            'type' => 'email',
            'param1' => $param1,
        ];
        return $this->generator->create_field($record, $this->data);
    }

    /**
     * Test that the email field supports preview mode.
     *
     * @covers \data_field_email::supports_preview()
     */
    public function test_supports_preview(): void {
        $field = $this->create_field_email();
        $this->assertTrue($field->supports_preview());
    }

    /**
     * Test the sample content returned for preview mode.
     *
     * @covers \data_field_email::get_data_content_preview()
     */
    public function test_get_data_content_preview(): void {
        $field = $this->create_field_email();
        $content = $field->get_data_content_preview(42);
        $this->assertEquals($field->field->id, $content->fieldid);
        $this->assertEquals(42, $content->recordid);
        $this->assertEquals('email@example.com', $content->content);
    }

    /**
     * Test validation of the submitted email address.
     *
     * Valid email addresses and empty values are accepted, while anything that
     * is not a valid email address returns the form error string.
     *
     * @covers \data_field_email::update_content()
     * @covers \data_field_email::field_validation()
     */
    public function test_field_validation(): void {
        $field = $this->create_field_email();
        $error = get_string('err_email', 'form');

        // Valid email addresses pass validation.
        $this->assertEmpty($field->field_validation([(object)['value' => 'user@example.com']]));
        $this->assertEmpty($field->field_validation([(object)['value' => 'first.last@example.org']]));

        // Empty submissions are allowed.
        $this->assertEmpty($field->field_validation([(object)['value' => '']]));
        $this->assertEmpty($field->field_validation([]));
        $this->assertEmpty($field->field_validation('not-an-array'));

        // Invalid email addresses are rejected.
        $this->assertEquals($error, $field->field_validation([(object)['value' => 'not an email']]));
        $this->assertEquals($error, $field->field_validation([(object)['value' => 'missing@domain']]));
        $this->assertEquals($error, $field->field_validation([(object)['value' => '@example.com']]));
    }

    /**
     * Test that update_content cleans the submitted value through PARAM_EMAIL.
     *
     * A valid email is stored as it is, while an invalid value is cleaned and
     * therefore ends up empty.
     *
     * @covers \data_field_email::update_content()
     * @covers \data_field_email::field_validation()
     */
    public function test_update_content(): void {
        global $DB;

        $field = $this->create_field_email();
        $recordid = data_add_record($this->data);

        // A valid email is stored unchanged.
        $field->update_content($recordid, 'valid@example.com');
        $content = $DB->get_record('data_content', ['fieldid' => $field->field->id, 'recordid' => $recordid]);
        $this->assertEquals('valid@example.com', $content->content);

        // An invalid value is cleaned by PARAM_EMAIL and stored empty.
        $field->update_content($recordid, 'this is not valid');
        $content = $DB->get_record('data_content', ['fieldid' => $field->field->id, 'recordid' => $recordid]);
        $this->assertSame('', $content->content);
    }

    /**
     * Test displaying the field in browse mode as plain text.
     *
     * @covers \data_field_email::update_content()
     * @covers \data_field_email::display_browse_field()
     */
    public function test_display_browse_field_plain(): void {
        $field = $this->create_field_email(0);
        $recordid = data_add_record($this->data);
        $field->update_content($recordid, 'user@example.com');

        $result = $field->display_browse_field($recordid, 'single');
        $this->assertEquals('user@example.com', $result);
        $this->assertStringNotContainsString('mailto:', $result);
    }

    /**
     * Test displaying the field in browse mode as a mailto link.
     *
     * @covers \data_field_email::update_content()
     * @covers \data_field_email::display_browse_field()
     */
    public function test_display_browse_field_mailto(): void {
        $field = $this->create_field_email(1);
        $recordid = data_add_record($this->data);
        $field->update_content($recordid, 'user@example.com');

        $result = $field->display_browse_field($recordid, 'single');
        $this->assertStringContainsString('mailto:user@example.com', $result);
        $this->assertStringContainsString('>user@example.com<', $result);
        $this->assertStringContainsString('class="data-field-link"', $result);
    }

    /**
     * Test that dangerous chars that are not allowed by RFC in local part but still
     * not filtered out via PARAM_EMAIL are correctly escaped and do not harm.
     *
     * @covers \data_field_email::update_content()
     * @covers \data_field_email::display_browse_field()
     */
    public function test_display_browse_field_escaping(): void {
        $field = $this->create_field_email(1);
        $recordid = data_add_record($this->data);
        $field->update_content($recordid, 'support?bcc=attacker%40evil.example&subject=Urgent@example.com');

        $result = $field->display_browse_field($recordid, 'single');
        $this->assertStringContainsString(
            'href="mailto:support%3Fbcc%3Dattacker%2540evil.example%26subject%3DUrgent@example.com',
            $result
        );
        $this->assertStringContainsString(
            '>support?bcc=attacker%40evil.example&amp;subject=Urgent@example.com</',
            $result
        );
        $this->assertStringContainsString('class="data-field-link"', $result);

        $field = $this->create_field_email(0);
        $recordid = data_add_record($this->data);
        // phpcs:ignore moodle.Strings.ForbiddenStrings.Found
        $field->update_content($recordid, '"/onmouseover=alert`1`//"@example.com');

        $result = $field->display_browse_field($recordid, 'single');
        // phpcs:ignore moodle.Strings.ForbiddenStrings.Found
        $this->assertStringContainsString('&quot;/onmouseover=alert`1`//&quot;@example.com', $result);
    }

    /**
     * Test that browse mode returns an empty string when there is no content.
     *
     * @covers \data_field_email::update_content()
     * @covers \data_field_email::display_browse_field()
     */
    public function test_display_browse_field_empty(): void {
        $field = $this->create_field_email();
        $recordid = data_add_record($this->data);

        // No content stored at all.
        $this->assertSame('', $field->display_browse_field($recordid, 'single'));

        // Content that is not a valid email ends up empty after cleaning.
        $field->update_content($recordid, 'not an email');
        $this->assertSame('', $field->display_browse_field($recordid, 'single'));
    }

    /**
     * Test that param1 is exported as part of the external config.
     *
     * @covers \data_field_email::get_config_for_external()
     */
    public function test_get_config_for_external(): void {
        $field = $this->create_field_email(1);
        $config = $field->get_config_for_external();
        $this->assertArrayHasKey('param1', $config);
        $this->assertEquals(1, $config['param1']);
    }

    /**
     * Test sql partial for the search query.
     *
     * @covers \data_field_email::generate_sql()
     */
    public function test_get_search_sql(): void {
        global $DB;

        $field = $this->create_field_email(0);
        $sqlparts = $field->generate_sql('ta', 'example.com');
        $this->assertCount(2, $sqlparts);
        $this->assertStringContainsString("ta.fieldid = {$field->field->id} AND ", $sqlparts[0]);

        // The LIKE clause is rendered differently depending on the database backend
        // (e.g. LOWER(...) LIKE LOWER(...) on MariaDB/MySQL, ILIKE on PostgreSQL), so
        // build the expected fragment with the same sql_like() call the field uses.
        $paramname = 'df_email_1';
        $expectedlike = $DB->sql_like('ta.content', ':' . $paramname, false);
        $this->assertStringContainsString($expectedlike, $sqlparts[0]);
        $this->assertContains('%example.com%', $sqlparts[1]);
    }
}

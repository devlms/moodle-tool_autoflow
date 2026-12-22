<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_autoflow\external;

use core_external\external_api;
use tool_autoflow\local\workflow_store;
use tool_autoflow\local\workflow_store_test;
use tool_autoflow\task\run_workflow as run_task;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_autoflow\external\get_editor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_autoflow\external\save_workflow::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_autoflow\external\run_workflow::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_autoflow\external\search_users::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_autoflow\local\node_catalogue::class)]
/**
 * Tests for the web service functions the editor calls.
 *
 * @package    tool_autoflow
 * @category   test
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_autoflow\external\get_editor
 * @covers     \tool_autoflow\external\save_workflow
 * @covers     \tool_autoflow\external\run_workflow
 * @covers     \tool_autoflow\external\search_users
 * @covers     \tool_autoflow\local\node_catalogue
 */
final class external_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    public function test_get_editor_for_a_new_workflow(): void {
        $result = external_api::clean_returnvalue(get_editor::execute_returns(), get_editor::execute(0));
        $this->assertSame(0, $result['id']);
        $this->assertSame('', $result['name']);
        $this->assertFalse($result['enabled']);
        $this->assertSame(['nodes' => [], 'edges' => []], json_decode($result['graph'], true));

        $types = array_column(json_decode($result['nodetypes'], true), null, 'type');
        $this->assertSame(
            ['trigger.manual', 'trigger.schedule', 'trigger.event', 'logic.condition', 'logic.set', 'action.log',
            'action.http', 'moodle.send_notification', 'moodle.enrol_user', 'moodle.add_to_group', 'moodle.add_to_cohort',
            'moodle.unenrol_user', 'moodle.call_function'],
            array_keys($types)
        );
        foreach ($types as $type => $info) {
            $this->assertNotSame($type, $info['label'], "$type has no label");
            foreach ($info['params'] as $param) {
                $this->assertNotSame($param['name'], $param['label'], "{$param['name']} of $type has no label");
            }
        }
        $this->assertSame('GET', $types['action.http']['params'][0]['optionlabels']['get']);
        $condition = $types['logic.condition'];
        $this->assertSame('Condition', $condition['label']);
        $this->assertSame('logic', $condition['category']);
        $this->assertSame(['true', 'false'], $condition['branches']);
        $this->assertSame('Operator', $condition['params'][1]['label']);
        $this->assertSame('select', $condition['params'][1]['kind']);
        $this->assertSame('is equal to', $condition['params'][1]['optionlabels']['eq']);
        $this->assertSame('trigger', $types['trigger.event']['category']);
        $this->assertSame('moodle', $types['moodle.send_notification']['category']);

        $this->assertContains('\\core\\event\\user_created', json_decode($result['events'], true));
        $functions = json_decode($result['functions'], true);
        $this->assertContains('core_webservice_get_site_info', $functions);
        $this->assertSame($functions, array_values(array_unique($functions)));
        $sorted = $functions;
        sort($sorted);
        $this->assertSame($sorted, $functions);
        $this->assertSame('Save', json_decode($result['strings'], true)['save']);
    }

    public function test_get_editor_sends_names_for_the_ids_in_the_graph(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Year one']);
        $graph = json_encode(['nodes' => [
            ['id' => 't', 'type' => 'trigger.event', 'data' => ['params' => ['eventname' => '\\core\\event\\course_completed']]],
            ['id' => 'c', 'type' => 'logic.condition', 'data' => ['params' => [
                'left' => '{{trigger.courseid}}', 'operator' => 'eq', 'right' => (string) $course->id]]],
        ], 'edges' => [['id' => 'e', 'source' => 't', 'target' => 'c']]]);
        $id = \tool_autoflow\local\workflow_store::save(0, 'Names', $graph, false)['id'];
        $result = external_api::clean_returnvalue(get_editor::execute_returns(), get_editor::execute($id));
        $names = json_decode($result['names'], true);
        $this->assertSame('Year one', $names['courseid:' . $course->id]);
        $this->assertSame('Course completed', $names['eventname:\\core\\event\\course_completed']);
    }

    public function test_get_editor_returns_a_saved_workflow(): void {
        $id = workflow_store::save(0, 'Welcome', workflow_store_test::graph(), true)['id'];
        $result = external_api::clean_returnvalue(get_editor::execute_returns(), get_editor::execute($id));
        $this->assertSame($id, $result['id']);
        $this->assertSame('Welcome', $result['name']);
        $this->assertTrue($result['enabled']);
        $this->assertJsonStringEqualsJsonString(workflow_store_test::graph(), $result['graph']);
    }

    public function test_save_returns_errors_for_a_draft(): void {
        $draft = json_encode(['nodes' => [['id' => 'a', 'type' => 'action.log', 'data' => ['params' => ['message' => 'x']]]],
            'edges' => []]);
        $result = external_api::clean_returnvalue(
            save_workflow::execute_returns(),
            save_workflow::execute(0, 'Draft', $draft, true)
        );
        $this->assertGreaterThan(0, $result['id']);
        $this->assertFalse($result['enabled']);
        $this->assertSame(
            [['code' => 'notrigger', 'message' => 'Add a trigger to start the workflow.', 'nodeids' => []]],
            $result['errors']
        );
    }

    public function test_save_and_enable_a_valid_workflow(): void {
        $result = external_api::clean_returnvalue(
            save_workflow::execute_returns(),
            save_workflow::execute(0, 'Ok', workflow_store_test::graph(), true)
        );
        $this->assertTrue($result['enabled']);
        $this->assertSame([], $result['errors']);
        $this->assertSame('Ok', workflow_store::get($result['id'])->name);
    }

    public function test_editor_reports_who_the_workflow_runs_as(): void {
        $new = external_api::clean_returnvalue(get_editor::execute_returns(), get_editor::execute(0));
        $this->assertEquals(get_admin()->id, $new['runasuserid']);
        $this->assertSame(fullname(get_admin()), $new['runasname']);
        $this->assertTrue($new['canchooserunas']);

        $teacher = $this->getDataGenerator()->create_user(['firstname' => 'Tess', 'lastname' => 'Teacher']);
        $id = workflow_store::save(0, 'T', workflow_store_test::graph(), true, (int) $teacher->id)['id'];
        $saved = external_api::clean_returnvalue(get_editor::execute_returns(), get_editor::execute($id));
        $this->assertEquals($teacher->id, $saved['runasuserid']);
        $this->assertSame('Tess Teacher', $saved['runasname']);

        // Without login as, the editor offers no choice.
        $manager = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        assign_capability('tool/autoflow:manage', CAP_ALLOW, $role, \context_system::instance());
        $this->getDataGenerator()->role_assign($role, $manager->id, \context_system::instance());
        $this->setUser($manager);
        $result = external_api::clean_returnvalue(get_editor::execute_returns(), get_editor::execute(0));
        $this->assertFalse($result['canchooserunas']);
    }

    public function test_save_with_a_run_as_user(): void {
        $teacher = $this->getDataGenerator()->create_user(['firstname' => 'Tess', 'lastname' => 'Teacher']);
        $result = external_api::clean_returnvalue(
            save_workflow::execute_returns(),
            save_workflow::execute(0, 'T', workflow_store_test::graph(), true, (int) $teacher->id)
        );
        $this->assertEquals($teacher->id, $result['runasuserid']);
        $this->assertSame('Tess Teacher', $result['runasname']);

        // Leaving it out means the person saving.
        $mine = external_api::clean_returnvalue(
            save_workflow::execute_returns(),
            save_workflow::execute(0, 'Mine', workflow_store_test::graph(), true)
        );
        $this->assertEquals(get_admin()->id, $mine['runasuserid']);
    }

    public function test_run_workflow_queues_a_manual_run(): void {
        $id = workflow_store::save(0, 'Ok', workflow_store_test::graph(), false)['id'];
        $result = external_api::clean_returnvalue(run_workflow::execute_returns(), run_workflow::execute($id));
        $this->assertTrue($result['queued']);
        $tasks = \core\task\manager::get_adhoc_tasks(run_task::class);
        $this->assertSame('manual', json_decode(reset($tasks)->get_custom_data_as_string(), true)['triggertype']);
    }

    public function test_every_function_needs_the_capability(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $id = workflow_store::save(0, 'Ok', workflow_store_test::graph(), false)['id'] ?? 0;
        foreach (
            [fn() => get_editor::execute(0), fn() => save_workflow::execute(0, 'x', '{}', false),
                fn() => run_workflow::execute($id), fn() => search_users::execute('ad')] as $call
        ) {
            try {
                $call();
                $this->fail('Allowed without tool/autoflow:manage');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
    }

    public function test_every_error_code_has_a_message(): void {
        foreach (
            ['notrigger', 'manytriggers', 'duplicateid', 'danglingedge', 'cycle', 'unreachable', 'unknowntype', 'badcron',
                'badevent', 'missingparam'] as $code
        ) {
            $this->assertTrue(get_string_manager()->string_exists("error:$code", 'tool_autoflow'), $code);
        }
    }

    /**
     * Search for users as the current user and return the cleaned reply.
     *
     * @param string $query
     * @return array
     */
    private function search(string $query): array {
        return external_api::clean_returnvalue(search_users::execute_returns(), search_users::execute($query));
    }

    /**
     * A manager who may pick another run-as user, without being a site admin.
     *
     * @return \stdClass
     */
    private function manager(): \stdClass {
        $manager = $this->getDataGenerator()->create_user(['firstname' => 'Mona', 'lastname' => 'Manager']);
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);
        return $manager;
    }

    public function test_search_users_hides_site_admins_from_others(): void {
        $this->setUser($this->manager());
        $this->assertNotContains((int) get_admin()->id, array_column($this->search('Admin')['users'], 'id'));
    }

    public function test_search_users_shows_site_admins_to_site_admins(): void {
        $this->assertContains((int) get_admin()->id, array_column($this->search('Admin')['users'], 'id'));
    }

    public function test_search_users_matches_name_and_email(): void {
        $gen = $this->getDataGenerator();
        $ines = $gen->create_user(['firstname' => 'Ines', 'lastname' => 'Moreau', 'email' => 'ines@example.edu']);
        $gen->create_user(['firstname' => 'Omar', 'lastname' => 'Haddad', 'email' => 'omar@example.edu']);

        $byname = $this->search('Morea')['users'];
        $this->assertSame([(int) $ines->id], array_column($byname, 'id'));
        $this->assertSame('Ines Moreau', $byname[0]['fullname']);
        $this->assertStringContainsString('ines@example.edu', $byname[0]['identity']);
        $this->assertSame([(int) $ines->id], array_column($this->search('ines@')['users'], 'id'));
    }

    public function test_search_users_skips_suspended_and_deleted_users(): void {
        $gen = $this->getDataGenerator();
        $gen->create_user(['firstname' => 'Zed', 'lastname' => 'Suspended', 'suspended' => 1]);
        $gone = $gen->create_user(['firstname' => 'Zed', 'lastname' => 'Deleted']);
        delete_user($gone);
        $this->assertSame([], $this->search('Zed')['users']);
    }

    public function test_search_users_says_when_there_are_more(): void {
        for ($i = 0; $i < search_users::LIMIT + 1; $i++) {
            $this->getDataGenerator()->create_user(['firstname' => 'Many', 'lastname' => "User $i"]);
        }
        $result = $this->search('Many');
        $this->assertCount(search_users::LIMIT, $result['users']);
        $this->assertTrue($result['overflow']);
        $this->assertFalse($this->search('User 1')['overflow']);
    }

    public function test_search_users_needs_login_as(): void {
        $role = $this->getDataGenerator()->create_role();
        assign_capability('tool/autoflow:manage', CAP_ALLOW, $role, \context_system::instance()->id);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign($role, $user->id, \context_system::instance()->id);
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        $this->search('Admin');
    }
}

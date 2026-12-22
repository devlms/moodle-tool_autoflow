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

namespace tool_autoflow\local;

/**
 * Names for the ids a workflow and its runs mention, so people read "Year one" and not "courseid 7".
 *
 * @package    tool_autoflow
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class names {
    /** @var string[] Which kind of thing each setting or output points at. */
    private const KINDS = [
        'userid' => 'user',
        'relateduserid' => 'user',
        'courseid' => 'course',
        'groupid' => 'group',
        'cohortid' => 'cohort',
        'eventname' => 'event',
    ];

    /** @var array Names already looked up, by kind and id. */
    private array $known = [];

    /**
     * The name of the thing a value points at.
     *
     * @param string $field Setting or output name, such as courseid.
     * @param mixed $value
     * @return string|null Null when the field is not an id we know, or nothing has that id.
     */
    public function of(string $field, $value): ?string {
        $kind = self::KINDS[$field] ?? null;
        if ($kind === null || !is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($kind !== 'event' && !ctype_digit($value)) {
            return null;
        }
        $key = $kind . ':' . $value;
        if (!array_key_exists($key, $this->known)) {
            $this->known[$key] = $this->find($kind, $value);
        }
        return $this->known[$key];
    }

    /**
     * Names for every id in a graph, keyed "field:value", for the editor.
     *
     * @param array $graph Decoded graph.
     * @return string[]
     */
    public function in_graph(array $graph): array {
        $found = [];
        foreach ($graph['nodes'] ?? [] as $node) {
            $params = $node['data']['params'] ?? [];
            if (!is_array($params)) {
                continue;
            }
            // A condition compares a placeholder with a value: "{{trigger.courseid}}" says the value is a course.
            if (
                isset($params['left'], $params['right']) && is_string($params['left'])
                    && preg_match('/^\{\{\s*[\w.]*?(\w+)\s*\}\}$/', $params['left'], $match)
            ) {
                $params[$match[1]] = $params['right'];
            }
            foreach ($params as $field => $value) {
                $name = $this->of((string) $field, $value);
                if ($name !== null) {
                    $found[$field . ':' . trim((string) $value)] = $name;
                }
            }
        }
        return $found;
    }

    /**
     * Look one name up.
     *
     * @param string $kind
     * @param string $value
     * @return string|null
     */
    private function find(string $kind, string $value): ?string {
        global $DB;
        if ($kind === 'event') {
            return class_exists($value) && is_subclass_of($value, \core\event\base::class) ? $value::get_name() : null;
        }
        if ($kind === 'user') {
            $user = \core_user::get_user((int) $value);
            return $user ? fullname($user) : null;
        }
        $sources = ['course' => ['course', 'fullname'], 'group' => ['groups', 'name'], 'cohort' => ['cohort', 'name']];
        [$table, $field] = $sources[$kind];
        $name = $DB->get_field($table, $field, ['id' => (int) $value]);
        return $name === false ? null : format_string($name, true, ['context' => \context_system::instance(), 'escape' => false]);
    }
}

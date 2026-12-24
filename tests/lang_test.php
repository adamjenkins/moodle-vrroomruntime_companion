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

namespace vrroomruntime_companion;

/**
 * Every English string of the plugin is used by its code.
 *
 * A key counts as used when the code names it in quotes, or when it starts with a prefix the code builds keys from
 * (get_string('testdetail_' . $kind), and the browser test's wire(..., 'testbrowser', ...) + its result word).
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class lang_test extends \basic_testcase {
    /**
     * The plugin's code: PHP outside lang/ and tests/, and the JavaScript sources except the LiveKit bundle.
     *
     * @return string
     */
    private function code(): string {
        $root = dirname(__DIR__);
        $code = '';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            if (preg_match('~^/(lang|tests|amd/build|node_modules|\.git)/~', $path) || $path === '/amd/src/livekit-lazy.js') {
                continue;
            }
            if (preg_match('~\.(php|js)$~', $path)) {
                $code .= file_get_contents($file->getPathname()) . "\n";
            } else if (str_ends_with($path, '.mustache')) {
                // A template's strings, written as code would name them.
                preg_match_all(
                    '~\{\{#str\}\}\s*([a-z0-9_]+)\s*,\s*vrroomruntime_companion\b~',
                    file_get_contents($file->getPathname()),
                    $strings
                );
                $code .= "'" . implode("' '", $strings[1]) . "'\n";
            }
        }
        return $code;
    }

    /**
     * No string in lang/en is left unused.
     */
    public function test_every_string_is_used(): void {
        $string = [];
        include(dirname(__DIR__) . '/lang/en/vrroomruntime_companion.php');
        $code = $this->code();
        $this->assertStringContainsString('vrroomruntime_companion', $code, 'The code was not found.');

        preg_match_all("~(?:get_string|string_exists)\\(\\s*'([a-z0-9_]+)'\\s*\\.~", $code, $php);
        preg_match_all("~\\bwire\\([^;]*?'([a-z0-9_]+)'~", $code, $js);
        $prefixes = array_unique(array_merge($php[1], $js[1]));
        $this->assertNotEmpty($prefixes, 'No key prefixes found in the code.');

        $unused = [];
        foreach (array_keys($string) as $key) {
            if (preg_match('~[\'"]' . preg_quote($key, '~') . '[\'"]~', $code)) {
                continue;
            }
            foreach ($prefixes as $prefix) {
                if (str_starts_with($key, $prefix) && $key !== $prefix) {
                    continue 2;
                }
            }
            $unused[] = $key;
        }
        $this->assertSame([], $unused, 'Strings no code uses.');
    }
}

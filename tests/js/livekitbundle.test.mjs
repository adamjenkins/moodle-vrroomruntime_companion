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

/**
 * The generated LiveKit bundle (tools/build-livekit.sh): its licence notices ship with it, and it carries no ESLint
 * directive but its first line (an inner one is reported as unused under the file-wide disable).
 *
 * Run with: node --test tests/js/livekitbundle.test.mjs
 *
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync, existsSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const BUNDLE = join(ROOT, 'amd', 'src', 'livekit-lazy.js');
const NOTICES = join(ROOT, 'livekit-licences.txt');

/**
 * The packages the bundle's header lists, as name@version.
 *
 * @returns {string[]}
 */
const listedPackages = () => {
    // The header comment after the first line's file-wide disable (which has its own closing mark).
    const header = readFileSync(BUNDLE, 'utf8').split('\n').slice(1).join('\n').split('*/')[0];
    return [...header.matchAll(/^ \* {2}- (\S+@\d\S*) /gm)].map((m) => m[1]);
};

test('the bundle lists its packages', () => {
    const packages = listedPackages();
    assert.ok(packages.includes('livekit-client@2.22.3'), packages.join(', '));
    assert.ok(packages.length > 5, packages.join(', '));
});

test('the bundle has one ESLint directive: the file-wide disable on its first line', () => {
    const lines = readFileSync(BUNDLE, 'utf8').split('\n');
    assert.equal(lines[0], '/* eslint-disable */');
    const inner = lines.map((line, i) => [i + 1, line]).slice(1).filter(([, line]) => /eslint-(disable|enable)/.test(line));
    assert.deepEqual(inner.map(([n]) => n), []);
});

test('every bundled package has its licence notice in livekit-licences.txt', () => {
    assert.ok(existsSync(NOTICES), 'livekit-licences.txt is missing');
    const notices = readFileSync(NOTICES, 'utf8');
    // One section per package: a line "== name@version (licence) ==", then the package's licence file.
    const sections = new Map();
    const parts = notices.split(/^== (\S+@\S+) \([^)]*\) ==$/m);
    for (let i = 1; i < parts.length; i += 2) {
        sections.set(parts[i], parts[i + 1].trim());
    }
    listedPackages().forEach((pkg) => {
        assert.ok(sections.has(pkg), `no notice for ${pkg}`);
        assert.ok(sections.get(pkg).length > 200, `the notice for ${pkg} is too short to be a licence text`);
    });
});

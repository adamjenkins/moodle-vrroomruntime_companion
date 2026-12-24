#!/usr/bin/env bash
# This file is part of Moodle - http://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <http://www.gnu.org/licenses/>.
#
# Builds amd/src/livekit-lazy.js: the LiveKit JavaScript client (livekit-client) and the packages it
# bundles, as one ES module, which Moodle's grunt then turns into an AMD module like any other file
# in amd/src. Only Room, RoomEvent, Track, ConnectionState and DisconnectReason are exported.
#
# The bundle must not contain a dynamic import(): grunt rewrites it into a RequireJS call that fails
# (the script stops with an error if one is found).
#
# Usage: tools/build-livekit.sh
#   The npm work happens in a temporary directory (mktemp -d under ${TMPDIR:-/tmp}) that is
#   removed on exit. Nothing is written into the repository except amd/src/livekit-lazy.js and
#   livekit-licences.txt (the licence file of every bundled package, as the MIT, BSD and Apache
#   licences ask a copy to carry). After running it, update thirdpartylibs.xml if the version
#   changed, then rebuild amd/build.
#
# @package    vrroomruntime_companion
# @copyright  2026 Adam Jenkins <adam@wisecat.net>
# @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

set -euo pipefail

LIVEKIT_VERSION="2.22.3"
ESBUILD_VERSION="0.28.2"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
OUT="$(cd "${SCRIPT_DIR}/.." && pwd)/amd/src/livekit-lazy.js"
NOTICES="$(cd "${SCRIPT_DIR}/.." && pwd)/livekit-licences.txt"

WORK="$(mktemp -d "${TMPDIR:-/tmp}/vrroom-livekit-build.XXXXXX")"
cleanup() {
    rm -rf "${WORK}"
}
trap cleanup EXIT

cd "${WORK}"
npm init -y >/dev/null
npm install --prefer-offline --no-audit --no-fund --save-exact \
    "livekit-client@${LIVEKIT_VERSION}" "esbuild@${ESBUILD_VERSION}" >/dev/null

cat > "${WORK}/entry.js" <<'EOF'
export {Room, RoomEvent, Track, ConnectionState, DisconnectReason} from 'livekit-client';
EOF

npx --no-install esbuild "${WORK}/entry.js" --bundle --format=esm --target=es2020 \
    --legal-comments=inline --metafile="${WORK}/meta.json" --outfile="${WORK}/bundle.js" --log-level=warning

# The packages in the bundle, with their versions and licences (from package.json). livekit-client's
# own dist file already inlines its dependencies, so esbuild's metafile names only livekit-client:
# the production dependency tree of every package in the metafile is listed as well.
cat > "${WORK}/licences.cjs" <<'EOF'
const fs = require('fs');
const path = require('path');
const work = process.argv[2];
// Licence texts for packages that publish none in their npm package, taken from their source repository at the same
// version (tools/licences/<name with / as ->@<version>.txt): a new version needs its own file.
const fallbacks = process.argv[3];
const meta = JSON.parse(fs.readFileSync(path.join(work, 'meta.json'), 'utf8'));
const readPackage = (dir) => JSON.parse(fs.readFileSync(path.join(dir, 'package.json'), 'utf8'));
// Find an installed dependency the way Node does: the nearest node_modules upwards.
const resolveDependency = (fromdir, name) => {
    let dir = fromdir;
    for (;;) {
        const candidate = path.join(dir, 'node_modules', name);
        if (fs.existsSync(path.join(candidate, 'package.json'))) {
            return candidate;
        }
        if (path.resolve(dir) === path.resolve(work)) {
            return null;
        }
        const parent = path.dirname(dir);
        if (parent === dir) {
            return null;
        }
        dir = parent;
    }
};
const seen = new Set();
const visit = (dir) => {
    const resolved = path.resolve(dir);
    if (seen.has(resolved)) {
        return;
    }
    seen.add(resolved);
    const pkg = readPackage(resolved);
    Object.keys(pkg.dependencies || {}).forEach((name) => {
        const depdir = resolveDependency(resolved, name);
        if (depdir) {
            visit(depdir);
        }
    });
};
Object.keys(meta.inputs).forEach((input) => {
    const match = /^(.*node_modules\/(?:@[^/]+\/)?[^/]+)\//.exec(input);
    if (match) {
        visit(path.join(work, match[1]));
    }
});
const lines = [];
const notices = [];
seen.forEach((dir) => {
    const pkg = readPackage(dir);
    let licence = pkg.license;
    if (licence && typeof licence === 'object') {
        licence = licence.type;
    }
    if (!licence && Array.isArray(pkg.licenses)) {
        licence = pkg.licenses.map((entry) => entry.type).join(' OR ');
    }
    licence = String(licence || 'UNKNOWN').replace(/\*\//g, '');
    lines.push(pkg.name + '@' + pkg.version + ' ' + licence);
    // The package's own licence file(s), for livekit-licences.txt.
    const files = fs.readdirSync(dir).filter((f) => /^(licen[cs]e|copying|notice)([.-].*)?$/i.test(f)).sort();
    const texts = files.map((f) => fs.readFileSync(path.join(dir, f), 'utf8').trim()).filter((t) => t !== '');
    const fallback = path.join(fallbacks, pkg.name.replace(/^@/, '').replace(/\//g, '-') + '@' + pkg.version + '.txt');
    if (!texts.length && fs.existsSync(fallback)) {
        texts.push(fs.readFileSync(fallback, 'utf8').trim());
    }
    notices.push({key: pkg.name + '@' + pkg.version, licence, text: texts.join('\n\n')});
});
lines.sort();
process.stdout.write(Array.from(new Set(lines)).join('\n') + '\n');
const unique = new Map();
notices.forEach((n) => unique.set(n.key, n));
const sorted = Array.from(unique.values()).sort((a, b) => (a.key < b.key ? -1 : 1));
const missing = sorted.filter((n) => n.text === '').map((n) => n.key);
if (missing.length) {
    process.stderr.write('No licence file in: ' + missing.join(', ') + '\n');
    process.exit(1);
}
fs.writeFileSync(path.join(work, 'notices.txt'), sorted.map((n) => '== ' + n.key + ' (' + n.licence + ') ==\n\n'
    + n.text + '\n').join('\n'));
EOF
node "${WORK}/licences.cjs" "${WORK}" "${SCRIPT_DIR}/licences" > "${WORK}/licences.txt"

if grep -q 'UNKNOWN' "${WORK}/licences.txt"; then
    echo "A bundled package has no licence in its package.json:" >&2
    cat "${WORK}/licences.txt" >&2
    exit 1
fi

{
    echo "/* eslint-disable */"
    echo "/**"
    echo " * livekit-client ${LIVEKIT_VERSION} and the packages it bundles, as one ES module."
    echo " *"
    echo " * Named -lazy so that Moodle leaves it out of core/first.js and loads it only where it is imported."
    echo " *"
    echo " * GENERATED FILE - do not edit. Rebuild with tools/build-livekit.sh"
    echo " * (esbuild ${ESBUILD_VERSION}, --format=esm --target=es2020)."
    echo " *"
    echo " * Bundled packages and licences (livekit-client and its production dependency tree;"
    echo " * livekit-client's dist file inlines its dependencies):"
    while IFS= read -r line; do
        echo " *  - ${line}"
    done < "${WORK}/licences.txt"
    echo " *"
    echo " * Their licence texts are in livekit-licences.txt, next to this plugin's LICENSE."
    echo " */"
    # The packages' own ESLint directives go: under the file-wide disable above, ESLint reports each one as unused.
    sed -E 's#[[:space:]]*// eslint-(disable|enable)[^[:cntrl:]]*$##' "${WORK}/bundle.js"
} > "${WORK}/livekit-lazy.js"

if tail -n +2 "${WORK}/livekit-lazy.js" | grep -qE 'eslint-(disable|enable)'; then
    echo "The bundle still contains an ESLint directive after its first line." >&2
    exit 1
fi

if grep -qF 'import(' "${WORK}/livekit-lazy.js"; then
    echo "The bundle contains a dynamic import(), which grunt cannot turn into AMD." >&2
    exit 1
fi

{
    echo "Licences of the packages bundled in amd/src/livekit-lazy.js (livekit-client ${LIVEKIT_VERSION} and its"
    echo "production dependency tree), each package's own licence file as published on npm."
    echo "GENERATED FILE - do not edit. Rebuild with tools/build-livekit.sh."
    echo
    cat "${WORK}/notices.txt"
} > "${WORK}/livekit-licences.txt"

mv "${WORK}/livekit-lazy.js" "${OUT}"
mv "${WORK}/livekit-licences.txt" "${NOTICES}"
echo "Wrote ${OUT} ($(wc -c < "${OUT}") bytes) and ${NOTICES}"
echo "Bundled packages and licences:"
cat "${WORK}/licences.txt"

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
 * Browser checks of the companion test page: can this browser open the companion WebSocket, and
 * can it reach the voice server?
 *
 * The sync check opens the sync address with the protocol's subprotocol and closes it again as soon
 * as it is open (no token is sent, so the server ends the session by itself if the close is lost).
 * It tells apart what an administrator can fix: an address the page may not use (ws:// from an
 * https site), no answer at all (timeout), a refused or failed connection (certificate, proxy
 * without WebSocket upgrade), and a server that answers without this protocol.
 *
 * The voice check joins a throwaway LiveKit room of one with a short-lived token that may send and
 * receive nothing, which proves that this browser reaches the voice server and its media ports.
 *
 * @module     vrroomruntime_companion/testconnection
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {SUBPROTOCOL, CLOSE} from 'vrroomruntime_companion/syncprotocol';
import {Room} from 'vrroomruntime_companion/livekit-lazy';

/** Give up after this long (ms). */
const TIMEOUT = 8000;

/** Give up on the voice server after this long (ms): media setup takes longer than a socket. */
const VOICE_TIMEOUT = 15000;

/**
 * Whether this page may open a connection to an address: an https page may not use ws://.
 *
 * @param {string} url The address.
 * @returns {boolean}
 */
const allowedFromPage = (url) => !(window.location.protocol === 'https:' && /^ws:\/\//.test(url));

/**
 * Try to open the WebSocket.
 *
 * @param {string} syncurl The sync address (ws:// or wss://).
 * @returns {Promise<string>} 'ok', 'mixed', 'timeout', 'failed' or 'protocol'.
 */
const check = (syncurl) => new Promise((resolve) => {
    if (!allowedFromPage(syncurl)) {
        resolve('mixed');
        return;
    }
    let ws = null;
    let done = false;
    let timer = null;
    const finish = (result) => {
        if (done) {
            return;
        }
        done = true;
        if (timer) {
            clearTimeout(timer);
        }
        if (ws) {
            ws.onopen = null;
            ws.onerror = null;
            ws.onclose = null;
            try {
                ws.close(CLOSE.NORMAL);
            } catch (error) {
                // Already closed.
            }
        }
        resolve(result);
    };
    try {
        ws = new WebSocket(syncurl, [SUBPROTOCOL]);
    } catch (error) {
        finish('failed');
        return;
    }
    timer = setTimeout(() => finish('timeout'), TIMEOUT);
    ws.onopen = () => finish(ws.protocol === SUBPROTOCOL ? 'ok' : 'protocol');
    ws.onerror = () => finish('failed');
    ws.onclose = () => finish('failed');
});

/**
 * Leave a LiveKit room, ignoring any failure.
 *
 * @param {Object} room The LiveKit room.
 */
const disconnect = (room) => {
    Promise.resolve().then(() => room.disconnect()).catch(() => undefined);
};

/**
 * Try to join the throwaway voice room.
 *
 * @param {string} url The LiveKit address.
 * @param {string} token The test token.
 * @param {Function} [RoomClass] The LiveKit Room class (the transport passes its own).
 * @returns {Promise<string>} 'ok', 'mixed', 'timeout' or 'failed'.
 */
export const checkVoice = (url, token, RoomClass = Room) => {
    if (!allowedFromPage(url)) {
        return Promise.resolve('mixed');
    }
    let room = null;
    let timer = null;
    const timeout = new Promise((resolve) => {
        timer = setTimeout(() => resolve('timeout'), VOICE_TIMEOUT);
    });
    const joined = Promise.resolve()
        .then(() => {
            room = new RoomClass({adaptiveStream: false, dynacast: false});
            return room.connect(url, token, {autoSubscribe: false});
        })
        .then(() => 'ok')
        .catch(() => 'failed');
    return Promise.race([joined, timeout]).then((result) => {
        clearTimeout(timer);
        if (room) {
            disconnect(room);
        }
        return result;
    });
};

/**
 * Wire one check button.
 *
 * @param {HTMLElement} root The region holding the button and the status paragraph.
 * @param {Function} run Returns a promise of a result word.
 * @param {string} prefix String key prefix: the result word is appended.
 * @param {string} address The address named in the messages.
 */
const wire = (root, run, prefix, address) => {
    const button = root.querySelector('button');
    const status = root.querySelector('[role="status"]');
    if (!button || !status) {
        return;
    }
    let running = false;
    button.addEventListener('click', (e) => {
        e.preventDefault();
        if (running) {
            return;
        }
        running = true;
        button.disabled = true;
        const pending = new Pending('vrroomruntime_companion/testconnection:' + prefix);
        Promise.resolve(getString('testbrowserrunning', 'vrroomruntime_companion')).then((text) => {
            status.textContent = text;
            return run();
        }).then((result) => getString(prefix + result, 'vrroomruntime_companion', address))
        .then((text) => {
            status.textContent = text;
            return undefined;
        }).catch(Notification.exception).then(() => {
            running = false;
            button.disabled = false;
            pending.resolve();
            return undefined;
        }).catch(() => undefined);
    });
};

/**
 * Set up the browser checks. The addresses and the voice token are read from the regions' data attributes
 * (data-syncurl; data-livekiturl and data-livekittoken), not passed as arguments.
 *
 * @param {string} rootid Id of the region holding the sync check's button and status paragraph.
 * @param {string} [voiceid] Id of the voice check's region ('' without voice).
 */
export const init = (rootid, voiceid) => {
    const root = document.getElementById(rootid);
    const syncurl = root ? root.dataset.syncurl : '';
    if (root && typeof syncurl === 'string' && /^wss?:\/\//.test(syncurl)) {
        wire(root, () => check(syncurl), 'testbrowser', syncurl);
    }
    const voiceroot = voiceid ? document.getElementById(voiceid) : null;
    const livekiturl = voiceroot ? voiceroot.dataset.livekiturl : '';
    const livekittoken = voiceroot ? voiceroot.dataset.livekittoken : '';
    if (voiceroot && typeof livekiturl === 'string' && /^wss?:\/\//.test(livekiturl) && livekittoken) {
        wire(voiceroot, () => checkVoice(livekiturl, livekittoken), 'testvoice', livekiturl);
    }
};

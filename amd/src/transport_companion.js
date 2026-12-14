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
 * Companion transport: the live room through the site's companion service.
 *
 * Positions and states go over one WebSocket to vrroom-sync (protocol 'vrroom-sync.1', see
 * vrroomruntime_companion/syncprotocol); voice goes through the companion stack's LiveKit server
 * (microphone only). The browser never connects to other browsers, so the other people in the room
 * do not see its IP address.
 *
 * Moodle (web service vrroomruntime_companion_join) runs the access checks and hands out short-lived
 * tokens: one for vrroom-sync, sent in the first frame (never in the URL) and refreshed through Moodle
 * before it expires, and one for LiveKit. Peer ids, names and kinds come from vrroom-sync, which takes
 * them from the verified token only.
 *
 * Implements the Phase 3 transport interface (vrroomruntime_builtin/live/transport), so the built-in
 * avatars, voice chat and panel work unchanged. Pose and state messages use the Phase 3 codec in both
 * directions; vrroom-sync validates and re-encodes them with a copy of the same codec.
 *
 * The per-peer maps of presence and remote voice streams follow the built-in mesh transport, which
 * adapts mod_gear's collaborative mode.
 *
 * Nothing about tokens or names is logged; core/log receives close codes and states only.
 * Beyond the Phase 3 interface: state events carry a plain-language 'message' for the student
 * (empty when the controller's own text fits), a 'voice' event {available, reason, message, brief} says
 * when the voice server cannot be reached (so the microphone reaches nobody), and the features the
 * companion announced (e.g. 'hands1') are in capabilities, joinInfo() and hasFeature().
 *
 * Presence (feature 'present1', opt-in per session): every join token asks for presence receipts (claim receipts:
 * true, vrroomruntime_companion_join); a companion that knows them lists 'present1' in this session's welcome and sends
 * a student's browser a receipt every 30 s, signed with the shared secret. An older companion lists nothing new and
 * sends none. The transport hands each one to Moodle (web service
 * vrroomruntime_companion_present) with the activity and attempt it joined with; Moodle checks the receipt and records
 * that the student was in that room. Presence rests on the companion's signature, never on this browser's say-so, so a
 * failed call is only logged at debug level.
 *
 * House rules' let-throughs (feature 'rule1', opt-in per session the same way, claim rules: true): a companion that
 * knows them lists 'rule1' in this session's welcome and relays a let-through only to the one person it names, so a
 * student at a role-play place lets someone through in a companion room as in a mesh room. With an older companion
 * hasFeature('rule1') is false and the person menu offers no let-through.
 *
 * @module     vrroomruntime_companion/transport_companion
 * @copyright  2026 Boban Blagojevic
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Log from 'core/log';
import {getStrings} from 'core/str';
import {Transport} from 'vrroomruntime_builtin/live/transport';
import {encode, decode} from 'vrroomruntime_builtin/live/codec';
import * as Proto from 'vrroomruntime_companion/syncprotocol';
import {Room, RoomEvent, Track} from 'vrroomruntime_companion/livekit-lazy';
import {checkVoice} from 'vrroomruntime_companion/testconnection';

/** Web service that runs the access checks and returns the tokens. */
const JOIN_METHOD = 'vrroomruntime_companion_join';

/** Timeout of a join service call (ms). */
const REQUEST_TIMEOUT = 10000;

/** Wait this long for the welcome after opening the socket (ms). */
const WELCOME_TIMEOUT = 10000;

/** Application ping interval (ms). */
const PING_INTERVAL = 20000;

/** No pong within this time closes the socket and reconnects (ms). */
const PONG_TIMEOUT = 10000;

/** Pose frames are dropped while more than this many bytes wait to be sent. */
const POSE_BUFFER_LIMIT = 32768;

/** After a token refresh failed for a network reason, try again after this long (ms). */
const REFRESH_RETRY = 15000;

/** Wait this long after a lost voice connection before reconnecting it (ms). */
const VOICE_RETRY_DELAY = 5000;

/** Reconnect the voice connection at most once per this interval (ms). */
const VOICE_RETRY_INTERVAL = 30000;

/** WebSocket readyState OPEN. */
const OPEN = 1;

/** Largest ping counter before it wraps. */
const MAX_PING = 2147483647;

/** Wait this long for the companion's health address to answer the browser (ms). */
const PROBE_TIMEOUT = 4000;

/** Prefix of debug log lines. */
const LOGPREFIX = 'vrroomruntime_companion/transport_companion: ';

/** Join service error codes → state reasons. */
const REASONS = Object.freeze({
    errorlivedisabled: 'disabled',
    errorlivenoroom: 'noroom',
    errorlivenotallowed: 'notallowed',
    errornotyourattempt: 'notallowed',
    errorattempttimeup: 'notallowed',
    errorattemptclosed: 'notallowed',
    nopermissions: 'notallowed',
    requireloginerror: 'sessionexpired',
    servicerequireslogin: 'sessionexpired',
    invalidsesskey: 'sessionexpired',
    network: 'network',
});

/**
 * Plain-language messages for students, by state and reason (strings of this plugin). The live
 * controller shows detail.message when there is one, in place of its own text for the reason, so
 * the student is told whose problem it is and that the room itself still works alone.
 */
const MESSAGE_KEYS = Object.freeze({
    failed: Object.freeze({
        network: 'livefailnetwork',
        sessionexpired: 'livesessionexpired',
        refused: 'liverefused',
        servererror: 'liveservererror',
        mismatch: 'livemismatch',
        full: 'livefullsolo',
        removed: 'liveremoved',
    }),
    left: Object.freeze({
        removed: 'liveremoved',
        network: 'livelostnetwork',
        sessionexpired: 'livesessionexpired',
        mismatch: 'livemismatch',
    }),
    reconnecting: Object.freeze({
        network: 'livereconnectingalone',
    }),
});

/** Messages of the voice event, by reason: the panel's detail. */
const VOICE_MESSAGE_KEYS = Object.freeze({
    unreachable: 'voiceunreachable',
    checkfailed: 'voicecheckfailed',
});

/**
 * Short messages of the voice event, by reason: for the 3D view itself (a notice in the scene and
 * a badge), which is all a student sees in fullscreen or in a headset.
 */
const VOICE_SHORT_KEYS = Object.freeze({
    unreachable: 'voiceunreachableshort',
    checkfailed: 'voicecheckfailedshort',
});

/** Web service of the person menu's details, per viewer: moderate, blocked, canmessage, messageurl. */
const PEERS_METHOD = 'vrroomruntime_companion_peers';

/** Most peer ids asked for in one call (the service's own limit). */
const PEERS_MAX = 200;

/**
 * The default person-details service call.
 *
 * @param {number} cmid The activity.
 * @param {string[]} peerids The people.
 * @returns {Promise<Object[]>} [{peerid, moderate, blocked, canmessage, messageurl}]
 */
const defaultPeers = (cmid, peerids) => Promise.resolve(
    Ajax.call([{methodname: PEERS_METHOD, args: {cmid: cmid, peerids: peerids}}], true, true, false, REQUEST_TIMEOUT)[0]
);

/**
 * A function given in the options, or the default.
 *
 * @param {*} given
 * @param {Function} fallback
 * @returns {Function}
 */
const functionOr = (given, fallback) => (typeof given === 'function' ? given : fallback);

/** Web service that records a presence receipt of the companion (present1) in the student's attempt. */
const PRESENT_METHOD = 'vrroomruntime_companion_present';

/** The companion feature of presence receipts. */
const PRESENT_FEATURE = 'present1';

/**
 * The default presence service call. It does not extend the Moodle session: receipts come every 30 s whether the
 * student does anything or not.
 *
 * @param {{cmid: number, attemptid: number, receipt: string}} args
 * @returns {Promise<Object>} {recorded}
 */
const defaultPresent = (args) => Promise.resolve(
    Ajax.call([{methodname: PRESENT_METHOD, args: args}], true, true, true, REQUEST_TIMEOUT)[0]
);

/** Web service of the students' voice check (a LiveKit test token, once per Moodle session). */
const VOICECHECK_METHOD = 'vrroomruntime_companion_voicecheck';

/** Where a browser keeps its voice check result for the Moodle session (with the session key appended). */
const VOICECHECK_KEY = 'vrroomruntime_companion/voicecheck/';

/**
 * The default voice check service call.
 *
 * @param {number} cmid The activity.
 * @returns {Promise<Object>} {status, url, token}
 */
const defaultVoiceCheck = (cmid) => Promise.resolve(
    Ajax.call([{methodname: VOICECHECK_METHOD, args: {cmid: cmid}}], true, true, false, REQUEST_TIMEOUT)[0]
);

/**
 * The browser's session storage, or null when it has none or refuses it.
 *
 * @returns {Storage|null}
 */
const sessionStore = () => {
    try {
        return typeof window !== 'undefined' && window.sessionStorage ? window.sessionStorage : null;
    } catch (error) {
        return null;
    }
};

/**
 * Messages of a socket that could not connect, after the browser asked the companion's health
 * address: it answered (the live connection itself is blocked), or it did not while Moodle reached
 * the companion lately (this network blocks it), or it did not and nothing else is known.
 */
const PROBE_KEYS = Object.freeze({
    socket: 'livefailsocket',
    blocked: 'livefailblocked',
    unreachable: 'livefailprobe',
});

/** Every string key above, loaded once per page. */
const MESSAGE_STRINGS = Array.from(new Set([].concat(
    ...Object.values(MESSAGE_KEYS).map((keys) => Object.values(keys)),
    Object.values(PROBE_KEYS),
    Object.values(VOICE_MESSAGE_KEYS),
    Object.values(VOICE_SHORT_KEYS)
)));

/** @type {Promise<Object<string, string>>|null} key → text, loaded on first use */
let messagesPromise = null;

/** @type {Object<string, string>} key → text, filled once loaded */
const messages = {};

/**
 * Load the message strings once (never rejects; a failure leaves the messages empty, and the
 * controller then shows its own text).
 *
 * @returns {Promise<Object<string, string>>}
 */
const loadMessages = () => {
    if (!messagesPromise) {
        messagesPromise = Promise.resolve().then(() => getStrings(MESSAGE_STRINGS.map((key) => ({
            key: key,
            component: 'vrroomruntime_companion',
        })))).then((texts) => {
            MESSAGE_STRINGS.forEach((key, i) => {
                messages[key] = String(texts[i] || '');
            });
            return messages;
        }).catch((error) => {
            Log.debug(error);
            return messages;
        });
    }
    return messagesPromise;
};

/**
 * The message for a state and reason, or '' (also while the strings are still loading).
 *
 * @param {string} state
 * @param {string} reason
 * @returns {string}
 */
const messageFor = (state, reason) => {
    const keys = Object.prototype.hasOwnProperty.call(MESSAGE_KEYS, state) ? MESSAGE_KEYS[state] : null;
    const key = keys && Object.prototype.hasOwnProperty.call(keys, reason) ? keys[reason] : '';
    return key && messages[key] ? messages[key] : '';
};

/**
 * Turn a web-service rejection into an Error carrying an errorcode.
 *
 * Moodle exceptions arrive as objects with an errorcode; anything else is a network failure.
 *
 * @param {*} exception The rejection value.
 * @returns {Error} With errorcode ('network' for network failures) and cause.
 */
const toServiceError = (exception) => {
    const code = exception && typeof exception === 'object' && typeof exception.errorcode === 'string'
        ? exception.errorcode : 'network';
    const message = exception && typeof exception === 'object' && typeof exception.message === 'string'
        ? exception.message : code;
    const error = new Error(message);
    error.errorcode = code;
    error.cause = exception;
    return error;
};

/**
 * Map a join service error to a state reason.
 *
 * @param {*} error Error with errorcode.
 * @returns {string}
 */
const reasonFor = (error) => {
    const code = error && typeof error.errorcode === 'string' ? error.errorcode : '';
    return Object.prototype.hasOwnProperty.call(REASONS, code) ? REASONS[code] : 'error';
};

/**
 * An Error for a failed join.
 *
 * @param {string} reason State reason.
 * @param {*} [cause] Original error.
 * @returns {Error} With reason, errorcode and cause.
 */
const joinError = (reason, cause) => {
    const error = new Error(cause && cause.message ? cause.message : reason);
    error.reason = reason;
    error.errorcode = cause && cause.errorcode ? cause.errorcode : reason;
    error.cause = cause;
    return error;
};

/**
 * An Error for a socket that closed (or was given up) before or after the welcome.
 *
 * @param {number} code Close code.
 * @param {boolean} aborted Whether this side closed it on purpose (leave, a newer socket).
 * @returns {Error} With closefailure true, code and aborted.
 */
const closeFailure = (code, aborted) => {
    const error = new Error('Socket closed (' + code + ')');
    error.closefailure = true;
    error.code = code;
    error.aborted = aborted;
    return error;
};

/**
 * Whether a join service error is a network failure (not an answer of Moodle).
 *
 * @param {*} error Error with errorcode.
 * @returns {boolean}
 */
const isNetworkError = (error) => !error || error.errorcode === 'network';

/**
 * How a person's avatar looks, as on the mesh's roster (mod_vrroom's live/mesh.js LOOK_FIELDS), all strings ('' for
 * today's look): appearance (vrroom-avatar/1 JSON), picture (profile picture URL), assets (JSON of costume URLs).
 * The companion service knows none of it: Moodle's vrroomruntime_companion_peers gives it to each browser.
 */
const LOOK_FIELDS = Object.freeze(['appearance', 'picture', 'assets']);

/** What Moodle says about a person for the person menu, per viewer (as the mesh's PERSON_FLAGS). */
const PERSON_FLAGS = Object.freeze(['moderate', 'blocked', 'canmessage']);

/** Milliseconds to gather people who join together into one call for their looks. */
const LOOKS_DELAY = 200;

/**
 * Copy a peer for listeners.
 *
 * @param {Object} peer
 * @returns {Object}
 */
const copyPeer = (peer) => {
    const copy = {peerid: peer.peerid, name: peer.name, kind: peer.kind, connected: peer.connected,
        present: peer.present === true};
    LOOK_FIELDS.forEach((field) => {
        copy[field] = typeof peer[field] === 'string' ? peer[field] : '';
    });
    PERSON_FLAGS.forEach((field) => {
        copy[field] = peer[field] === true;
    });
    copy.messageurl = typeof peer.messageurl === 'string' ? peer.messageurl : '';
    return copy;
};

/**
 * The default join service call.
 *
 * @param {Object} args {cmid, attemptid, groupid, refresh}.
 * @param {boolean} nosessionupdate Whether the call must not extend the Moodle session.
 * @returns {Promise<Object>}
 */
const defaultCall = (args, nosessionupdate) => Promise.resolve(
    Ajax.call([{methodname: JOIN_METHOD, args: args}], true, true, nosessionupdate, REQUEST_TIMEOUT)[0]
);

/**
 * Normalise the voice block of a join service result.
 *
 * @param {*} value The voice block.
 * @returns {{available: boolean, url: string, token: string, expires: number}}
 */
const normaliseVoice = (value) => {
    const voice = value && typeof value === 'object' ? value : {};
    const url = typeof voice.url === 'string' && /^wss?:\/\//.test(voice.url) ? voice.url : '';
    return {
        available: !!voice.available && url !== '',
        url: url,
        token: typeof voice.token === 'string' ? voice.token : '',
        expires: Number(voice.expires) || 0,
    };
};

/**
 * Stop receiving a remote track, ignoring a publication that is gone.
 *
 * @param {Object} publication A LiveKit RemoteTrackPublication.
 */
const unsubscribeQuietly = (publication) => {
    try {
        if (publication && typeof publication.setSubscribed === 'function') {
            publication.setSubscribed(false);
        }
    } catch (error) {
        Log.debug(error);
    }
};

/**
 * Disconnect a LiveKit room, ignoring any failure.
 *
 * @param {Object} room The LiveKit room.
 */
const disconnectQuietly = (room) => {
    Promise.resolve().then(() => room.disconnect(false)).catch(() => undefined);
};

/**
 * Check and normalise a join service result.
 *
 * @param {*} result The result.
 * @returns {Object|null}
 */
const normaliseResult = (result) => {
    if (!result || typeof result !== 'object' || !Proto.isPeerId(result.peerid)) {
        return null;
    }
    if (typeof result.syncurl !== 'string' || !/^wss?:\/\//.test(result.syncurl)
            || typeof result.token !== 'string' || result.token === '') {
        return null;
    }
    return {
        peerid: result.peerid,
        groupid: Number(result.groupid) || 0,
        roomname: String(result.roomname || ''),
        maxpeers: Number(result.maxpeers) || 0,
        selfname: String(result.selfname || ''),
        kind: result.kind === 'preview' ? 'preview' : 'attempt',
        syncurl: result.syncurl,
        token: result.token,
        expires: Number(result.expires) || 0,
        refreshafter: Number(result.refreshafter) || 0,
        voice: normaliseVoice(result.voice),
    };
};

/**
 * Transport over the companion service.
 */
class CompanionTransport extends Transport {
    /**
     * Constructor.
     *
     * @param {Object} liveconfig The launch config live block.
     * @param {Object} options {WebSocket?: constructor, Room?: constructor, call?: Function, fetch?: Function,
     *     present?: Function} (tests).
     */
    constructor(liveconfig, options) {
        super();
        this.config = liveconfig || {};
        this.WebSocket = options.WebSocket
            || (typeof window !== 'undefined' && window.WebSocket ? window.WebSocket : null);
        this.RoomClass = options.Room || Room;
        this.call = typeof options.call === 'function' ? options.call : defaultCall;
        this.voicecheck = typeof options.voicecheck === 'function' ? options.voicecheck : defaultVoiceCheck;
        this.peersCall = typeof options.peers === 'function' ? options.peers : defaultPeers;
        this.presentCall = functionOr(options.present, defaultPresent);
        this.store = options.store !== undefined ? options.store : sessionStore();
        const pagesesskey = typeof M !== 'undefined' && M.cfg && M.cfg.sesskey ? String(M.cfg.sesskey) : '';
        this.sesskey = options.sesskey !== undefined ? String(options.sesskey) : pagesesskey;
        /** The voice check of this page, once started. */
        this.voicechecking = null;
        /** The other members of this browser's talk circle (sorted peer ids), or null. */
        this.talkcircle = null;
                /** Whether this browser's voice check failed (until the voice room connects). */
        this.voicecheckfailed = false;
        if (typeof options.fetch === 'function') {
            this.fetch = options.fetch;
        } else {
            this.fetch = typeof window !== 'undefined' && typeof window.fetch === 'function' ? window.fetch.bind(window) : null;
        }
        this.state = 'idle';
        this.self = null;
        this.room = null;
        this.groupid = Number(this.config.groupid) || Number(this.config.defaultgroupid) || 0;
        /** @type {Map<string, Object>} peer id → peer */
        this.peers = new Map();
        /** Latest join service result (normalised) and when it arrived (ms). */
        this.result = null;
        this.tokenreceived = 0;
        this.joining = null;
        this.disposed = false;
        // The socket.
        this.ws = null;
        this.welcomed = false;
        this.connecting = null;
        this.welcometimer = null;
        this.pingtimer = null;
        this.pongtimer = null;
        this.pingcount = 0;
        this.refreshtimer = null;
        this.refreshing = false;
        // Reconnecting.
        this.retrytimer = null;
        this.retrying = false;
        this.retryattempt = 0;
        this.retrystart = 0;
        this.refreshfirst = false;
        /** @type {Set<Object>} pending waits {timer, reject} */
        this.waits = new Set();
        // Voice.
        this.lkroom = null;
        this.voiceconnected = false;
        this.localtrack = null;
        this.publishedtrack = null;
        this.publishqueue = Promise.resolve();
        this.voicetimer = null;
        this.lastvoiceattempt = 0;
        /** @type {Map<string, {stream: MediaStream, mst: MediaStreamTrack}>} subscribed LiveKit audio */
        this.remote = new Map();
        /** @type {Set<string>} peers whose track event was emitted */
        this.emitted = new Set();
        /** Whether voice reaches the voice server: null until known, then true or false. */
        this.voiceok = null;
        this.voicereason = '';
        /** Features the companion service announced in its last welcome (e.g. 'hands1'). */
        this.features = [];
        /** Protocol closes (4000) in a row, and when the current session was welcomed (ms). */
        this.protocolcloses = 0;
        this.welcometime = 0;
        if (!options.call) {
            // Real pages only: the tests pass their own call and need no strings.
            loadMessages();
        }
    }

    /**
     * Transport kind.
     *
     * @returns {string}
     */
    get kind() {
        return 'companion';
    }

    /**
     * What this transport can do.
     *
     * @returns {{voice: boolean, maxpeers: number}}
     */
    get capabilities() {
        const maxpeers = this.room ? this.room.maxpeers : this.config.maxpeers;
        return {voice: !!this.config.voice, maxpeers: Number(maxpeers) || 0, features: this.features.slice()};
    }

    /**
     * Whether the companion service announced a feature in its last welcome.
     *
     * @param {string} name Feature name, for example 'hands1' (gesture keys in poses are relayed).
     * @returns {boolean}
     */
    hasFeature(name) {
        return this.features.indexOf(String(name)) !== -1;
    }

    /**
     * The voice connection: whether it is set up for this room and whether it currently works.
     *
     * @returns {{configured: boolean, available: (boolean|null)}} available is null until known.
     */
    getVoiceState() {
        return {configured: !!this.config.voice, available: this.voiceok};
    }

    /**
     * The current state (one of STATES).
     *
     * @returns {string}
     */
    getState() {
        return this.state;
    }

    /**
     * Change state and tell listeners.
     *
     * @param {string} state
     * @param {string} reason
     * @param {string} [message] A message that replaces the usual one of the state and reason.
     */
    setState(state, reason, message = '') {
        this.state = state;
        Log.debug(LOGPREFIX + 'state ' + state + (reason ? ' (' + reason + ')' : ''));
        this.emit('state', {state: state, reason: reason, message: message || messageFor(state, reason)});
    }

    /**
     * Why a socket could not connect, for the student: the browser asks the companion's health
     * address. Called only after the socket failed, so a working join waits for nothing.
     *
     * @returns {Promise<string>} The message, or '' for the usual network message.
     */
    explainSocketFailure() {
        const url = Proto.healthUrl(this.result ? this.result.syncurl : '');
        return Proto.probeReach(this.fetch, url, PROBE_TIMEOUT).then((reached) => {
            Log.debug(LOGPREFIX + 'health probe: ' + reached);
            let key = '';
            if (reached === true) {
                key = PROBE_KEYS.socket;
            } else if (reached === false) {
                key = this.config.reach === 'ok' ? PROBE_KEYS.blocked : PROBE_KEYS.unreachable;
            }
            return key && messages[key] ? messages[key] : '';
        });
    }

    /**
     * Change the voice state and tell listeners (event 'voice' {available, reason, message, brief}:
     * message for the panel, brief for the 3D view).
     * Sent only on a change: available after the voice room connected, not available when it
     * could not connect or was lost (the transport keeps retrying, at most once per 30 s), or a new
     * reason while it is down (the session's voice check failed: 'checkfailed' from then on).
     *
     * @param {boolean} available
     * @param {string} reason '', 'unreachable', or 'checkfailed' (the voice check of the session failed).
     */
    setVoice(available, reason) {
        // Once this browser's voice check failed, voice that is down is down for that reason (the plainer message).
        if (available) {
            this.voicecheckfailed = false;
        } else if (this.voicecheckfailed) {
            reason = 'checkfailed';
        }
        if (this.voiceok === available && this.voicereason === reason) {
            return;
        }
        this.voiceok = available;
        this.voicereason = reason;
        const text = (keys) => {
            const key = Object.prototype.hasOwnProperty.call(keys, reason) ? keys[reason] : '';
            return key && messages[key] ? messages[key] : '';
        };
        Log.debug(LOGPREFIX + 'voice ' + (available ? 'available' : 'unavailable (' + reason + ')'));
        this.emit('voice', {
            available: available,
            reason: reason,
            message: text(VOICE_MESSAGE_KEYS),
            brief: text(VOICE_SHORT_KEYS),
        });
    }

    /**
     * Whether the room is in use (joined or reconnecting).
     *
     * @returns {boolean}
     */
    isActive() {
        return this.state === 'joined' || this.state === 'reconnecting';
    }

    /**
     * What join() resolves with.
     *
     * @returns {Object}
     */
    joinInfo() {
        return {
            self: this.getSelf(),
            room: this.room ? {groupid: this.room.groupid, name: this.room.name, maxpeers: this.room.maxpeers} : null,
            peers: this.getPeers(),
            features: this.features.slice(),
        };
    }

    /**
     * Wait for a while; rejected with a 'closed' join error when the transport stops.
     *
     * @param {number} ms Milliseconds.
     * @returns {Promise<void>}
     */
    wait(ms) {
        return new Promise((resolve, reject) => {
            const entry = {timer: null, reject: reject};
            entry.timer = setTimeout(() => {
                this.waits.delete(entry);
                resolve();
            }, ms);
            this.waits.add(entry);
        });
    }

    /**
     * Cancel every pending wait.
     */
    cancelWaits() {
        this.waits.forEach((entry) => {
            clearTimeout(entry.timer);
            entry.reject(joinError('closed'));
        });
        this.waits.clear();
    }

    /**
     * Call the join service.
     *
     * @param {boolean} refresh Whether this only renews the tokens of an open session.
     * @returns {Promise<Object>} The normalised result; rejects with an Error carrying errorcode.
     */
    fetchJoin(refresh) {
        const args = {
            cmid: Number(this.config.cmid) || 0,
            attemptid: Number(this.config.attemptid) || 0,
            groupid: this.groupid,
            refresh: !!refresh,
        };
        return Promise.resolve().then(() => this.call(args, !!refresh)).then((raw) => {
            const result = normaliseResult(raw);
            if (!result) {
                const error = new Error('Invalid join result');
                error.errorcode = 'invalidresponse';
                throw error;
            }
            return result;
        }, (exception) => {
            throw toServiceError(exception);
        });
    }

    /**
     * Take over a join service result: tokens, ids, room.
     *
     * @param {Object} result Normalised result.
     * @param {boolean} refresh Whether it came from a refresh (keeps the previous voice block).
     */
    applyResult(result, refresh) {
        if (refresh && this.result) {
            result.voice = this.result.voice;
        }
        this.result = result;
        this.tokenreceived = Date.now();
        this.groupid = result.groupid;
        if (!this.room) {
            this.room = {groupid: result.groupid, name: result.roomname, maxpeers: result.maxpeers};
        } else {
            this.room.groupid = result.groupid;
            this.room.name = result.roomname;
        }
    }

    /**
     * Whether the sync token is close to its expiry (past the refresh point the server gave).
     * Measured on the local clock from when the token arrived, so clock differences do not matter.
     *
     * @returns {boolean}
     */
    tokenStale() {
        return !this.result || Date.now() >= this.tokenreceived + Proto.refreshDelay(this.result.refreshafter);
    }

    /**
     * Join the room.
     *
     * @param {number|{groupid: number}} [groupid] Group room; the default room when left out.
     * @returns {Promise<Object>} {self, room, peers}; rejects with an Error carrying reason.
     */
    join(groupid) {
        if (this.disposed) {
            return Promise.reject(joinError('closed'));
        }
        if (this.isActive()) {
            return Promise.resolve(this.joinInfo());
        }
        if (this.joining) {
            return this.joining;
        }
        const requested = Number(groupid && typeof groupid === 'object' ? groupid.groupid : groupid);
        if (isFinite(requested) && requested > 0) {
            this.groupid = requested;
        } else {
            this.groupid = Number(this.config.groupid) || Number(this.config.defaultgroupid) || 0;
        }
        if (!this.WebSocket) {
            this.setState('failed', 'error');
            return Promise.reject(joinError('error'));
        }
        this.self = null;
        this.room = null;
        this.setState('joining', '');
        this.joining = this.fetchJoin(false).then((result) => {
            if (this.state !== 'joining') {
                throw joinError('closed');
            }
            this.applyResult(result, false);
            return this.connectForJoin();
        }).then((welcome) => {
            this.joining = null;
            if (this.state !== 'joining') {
                this.closeSocket(Proto.CLOSE.NORMAL);
                throw joinError('closed');
            }
            this.applyWelcome(welcome);
            this.afterWelcome();
            this.setState('joined', '');
            this.checkVoiceOnce();
            this.startVoice(this.result.voice);
            return this.joinInfo();
        }).catch((error) => this.failJoin(error));
        return this.joining;
    }

    /**
     * Open the socket for a join, marking failures of the socket itself, which the health probe
     * can explain.
     *
     * @returns {Promise<Object>} The welcome frame; rejects with a join error.
     */
    connectForJoin() {
        return this.connectWhileJoining(false, false).catch((error) => {
            if (error && typeof error === 'object') {
                error.socket = true;
            }
            throw error;
        });
    }

    /**
     * End a join that failed: stop, then report the failure (after the health probe when the socket
     * could not connect), and reject with it.
     *
     * @param {*} problem The failure.
     * @returns {Promise<never>}
     */
    failJoin(problem) {
        const reason = problem && problem.reason ? problem.reason : reasonFor(problem);
        const failure = problem && problem.reason ? problem : joinError(reason, problem);
        if (this.state !== 'joining') {
            this.joining = null;
            return Promise.reject(failure);
        }
        this.stopEverything();
        this.self = null;
        const explained = reason === 'network' && problem && problem.socket
            ? this.explainSocketFailure() : Promise.resolve('');
        return explained.then((message) => {
            this.joining = null;
            if (this.state === 'joining') {
                this.setState('failed', reason, message);
            }
            throw failure;
        });
    }

    /**
     * Open the socket while joining, following the close-code table: one retry after a lost
     * connection, one token refresh after a refused token.
     *
     * @param {boolean} retried Whether a retry was already made.
     * @param {boolean} refreshed Whether a refresh was already made.
     * @returns {Promise<Object>} The welcome frame; rejects with a join error.
     */
    connectWhileJoining(retried, refreshed) {
        return this.connectOnce().catch((failure) => {
            if (this.state !== 'joining') {
                throw joinError('closed');
            }
            const code = failure && failure.code ? failure.code : 1006;
            Log.debug(LOGPREFIX + 'socket closed while joining (' + code + ')');
            const action = Proto.closeAction(code, false);
            if (action.action === 'retry') {
                if (retried) {
                    throw joinError('network');
                }
                return this.retryWhileJoining(refreshed);
            }
            if (action.action === 'refresh') {
                if (refreshed) {
                    throw joinError(action.reason);
                }
                return this.refreshWhileJoining(retried);
            }
            if (action.action === 'left') {
                throw joinError(action.reason || 'closed');
            }
            throw joinError(action.reason || 'error');
        });
    }

    /**
     * Wait the first backoff, then open the socket again while joining (the one retry).
     *
     * @param {boolean} refreshed Whether a refresh was already made.
     * @returns {Promise<Object>} The welcome frame; rejects with a join error.
     */
    retryWhileJoining(refreshed) {
        return this.wait(Proto.backoff(0)).then(() => this.connectWhileJoining(true, refreshed));
    }

    /**
     * Fetch a fresh token, then open the socket again while joining (the one refresh).
     *
     * @param {boolean} retried Whether a retry was already made.
     * @returns {Promise<Object>} The welcome frame; rejects with a join error.
     */
    refreshWhileJoining(retried) {
        return this.fetchJoin(true).then((result) => {
            if (this.state !== 'joining') {
                throw joinError('closed');
            }
            this.applyResult(result, true);
            return this.connectWhileJoining(retried, true);
        }, (error) => {
            throw joinError(isNetworkError(error) ? 'network' : reasonFor(error), error);
        });
    }

    /**
     * Open one socket and wait for the welcome.
     *
     * @returns {Promise<Object>} The welcome frame; rejects with {code} when the socket closes first.
     */
    connectOnce() {
        this.closeSocket(Proto.CLOSE.NORMAL);
        return new Promise((resolve, reject) => {
            let ws;
            try {
                ws = new this.WebSocket(this.result.syncurl, [Proto.SUBPROTOCOL]);
            } catch (error) {
                Log.debug(error);
                reject(closeFailure(1006, false));
                return;
            }
            this.ws = ws;
            this.welcomed = false;
            this.connecting = {resolve: resolve, reject: reject};
            this.welcometimer = setTimeout(() => {
                this.welcometimer = null;
                if (this.ws === ws && !this.welcomed) {
                    this.dropSocket(ws, 1006);
                }
            }, WELCOME_TIMEOUT);
            ws.onopen = () => {
                if (this.ws === ws) {
                    this.sendFrame(Proto.hello(this.result.token));
                }
            };
            ws.onmessage = (e) => {
                if (this.ws === ws) {
                    this.onFrame(e.data);
                }
            };
            ws.onerror = () => {
                // A close event follows.
            };
            ws.onclose = (e) => {
                if (this.ws === ws) {
                    this.onSocketClosed(e && e.code ? e.code : 1006);
                }
            };
        });
    }

    /**
     * Give up a socket as lost (watchdogs): detach it, close it and handle it like a lost connection.
     *
     * @param {WebSocket} ws The socket.
     * @param {number} code The code to handle it with.
     */
    dropSocket(ws, code) {
        this.detachSocket();
        try {
            ws.close(Proto.CLOSE.PROTOCOL);
        } catch (error) {
            Log.debug(error);
        }
        this.onSocketClosed(code);
    }

    /**
     * Stop listening to the current socket and its timers (the socket itself stays as it is).
     *
     * @returns {WebSocket|null} The detached socket.
     */
    detachSocket() {
        const ws = this.ws;
        this.ws = null;
        if (ws) {
            ws.onopen = null;
            ws.onmessage = null;
            ws.onerror = null;
            ws.onclose = null;
        }
        if (this.welcometimer) {
            clearTimeout(this.welcometimer);
            this.welcometimer = null;
        }
        this.stopPing();
        return ws;
    }

    /**
     * Close the current socket on purpose (no reconnect). A pending connect is rejected.
     *
     * @param {number} code Close code.
     */
    closeSocket(code) {
        const ws = this.detachSocket();
        this.welcomed = false;
        if (ws) {
            try {
                ws.close(code);
            } catch (error) {
                Log.debug(error);
            }
        }
        const connecting = this.connecting;
        this.connecting = null;
        if (connecting) {
            connecting.reject(closeFailure(code, true));
        }
    }

    /**
     * The current socket closed (or was given up).
     *
     * @param {number} code Close code.
     */
    onSocketClosed(code) {
        this.detachSocket();
        const waswelcomed = this.welcomed;
        this.welcomed = false;
        const connecting = this.connecting;
        this.connecting = null;
        if (connecting) {
            connecting.reject(closeFailure(code, false));
            return;
        }
        if (waswelcomed && this.isActive()) {
            Log.debug(LOGPREFIX + 'socket closed (' + code + ')');
            this.onLost(code);
        }
    }

    /**
     * Send a frame on the open socket.
     *
     * @param {string} frame
     * @returns {boolean} Whether it was sent.
     */
    sendFrame(frame) {
        const ws = this.ws;
        if (!ws || ws.readyState !== OPEN) {
            return false;
        }
        try {
            ws.send(frame);
            return true;
        } catch (error) {
            Log.debug(error);
            return false;
        }
    }

    /**
     * A frame from the server.
     *
     * @param {*} data Message data.
     */
    onFrame(data) {
        const frame = Proto.parse(data);
        if (!frame) {
            return;
        }
        if (frame.t === 'welcome') {
            if (!this.welcomed && this.connecting) {
                this.welcomed = true;
                if (this.welcometimer) {
                    clearTimeout(this.welcometimer);
                    this.welcometimer = null;
                }
                const connecting = this.connecting;
                this.connecting = null;
                connecting.resolve(frame);
            }
            return;
        }
        if (frame.t === 'error') {
            Log.debug(LOGPREFIX + 'server error ' + frame.code);
            return;
        }
        if (!this.welcomed) {
            return;
        }
        switch (frame.t) {
            case 'join':
                this.addPeer(frame.peer);
                break;
            case 'leave':
                this.removePeer(frame.p, frame.r);
                break;
            case 'poses':
                frame.b.forEach((entry) => this.deliver(entry[0], 'pose', entry[1]));
                break;
            case 'state':
                this.deliver(frame.p, 'state', frame.d);
                break;
            case 'authok':
                // The session now lasts until frame.exp; the refresh timer is already set.
                break;
            case 'pong':
                if (this.pongtimer) {
                    clearTimeout(this.pongtimer);
                    this.pongtimer = null;
                }
                break;
            case 'present':
                this.forwardPresence(frame.receipt);
                break;
            default:
                break;
        }
    }

    /**
     * Feature present1: hand a presence receipt from the companion to Moodle, which checks it and records the student's
     * presence in their attempt. Only for a student's attempt (a teacher's preview has none) and only when the
     * companion announced the feature. Failures are quiet: the next receipt comes in 30 s.
     *
     * @param {string} receipt The receipt, as the companion signed it.
     * @returns {Promise<void>}
     */
    forwardPresence(receipt) {
        const attemptid = Number(this.config.attemptid) || 0;
        if (!this.hasFeature(PRESENT_FEATURE) || attemptid <= 0 || (this.result && this.result.kind !== 'attempt')) {
            return Promise.resolve();
        }
        const args = {cmid: Number(this.config.cmid) || 0, attemptid: attemptid, receipt: String(receipt)};
        return Promise.resolve().then(() => this.presentCall(args)).then(() => undefined, (error) => {
            Log.debug(LOGPREFIX + 'presence not recorded');
            Log.debug(error);
        });
    }

    /**
     * Decode a codec string of a known peer and pass it on.
     *
     * @param {string} peerid
     * @param {string} channel 'pose' or 'state'.
     * @param {string} data Codec string.
     */
    deliver(peerid, channel, data) {
        if (!this.peers.has(peerid)) {
            return;
        }
        const message = decode(channel, data);
        if (message) {
            this.emit('message', {peerid: peerid, channel: channel, message: message});
        }
    }

    /**
     * Take over a welcome: self, room size and the roster (a diff against the peers already known,
     * so a reconnect keeps the people who are still there).
     *
     * @param {Object} welcome Parsed welcome frame.
     */
    applyWelcome(welcome) {
        this.features = Array.isArray(welcome.features) ? welcome.features.slice() : [];
        this.welcometime = Date.now();
        this.self = {
            peerid: welcome.self.p,
            name: welcome.self.name,
            kind: welcome.self.kind,
            connected: true,
            present: welcome.self.present === true,
        };
        if (this.room) {
            this.room.maxpeers = welcome.room.max;
        }
        const seen = new Set();
        const states = [];
        welcome.peers.forEach((entry) => {
            if (entry.p === this.self.peerid) {
                return;
            }
            seen.add(entry.p);
            this.addPeer(entry);
            if (entry.s !== null) {
                states.push([entry.p, entry.s]);
            }
        });
        Array.from(this.peers.keys()).forEach((peerid) => {
            if (!seen.has(peerid)) {
                this.removePeer(peerid, 'left');
            }
        });
        states.forEach((entry) => this.deliver(entry[0], 'state', entry[1]));
    }

    /**
     * Add (or update) a peer of the roster.
     *
     * @param {{p: string, name: string, kind: string, present: (boolean|undefined)}} entry
     */
    addPeer(entry) {
        if (this.self && entry.p === this.self.peerid) {
            return;
        }
        const peer = this.peers.get(entry.p);
        if (!peer) {
            // Whether they may present: the server's word (from their signed token), never anything a peer sends.
            const added = {peerid: entry.p, name: entry.name, kind: entry.kind, connected: true,
                present: entry.present === true};
            this.peers.set(entry.p, added);
            this.emit('peerjoined', {peer: copyPeer(added)});
            this.queueLooks([entry.p]);
            if (this.remote.has(entry.p)) {
                this.emitTrack(entry.p);
            }
        } else if (peer.name !== entry.name || peer.kind !== entry.kind || peer.present !== (entry.present === true)) {
            peer.present = entry.present === true;
            peer.name = entry.name;
            peer.kind = entry.kind;
            this.emit('peerupdated', {peer: copyPeer(peer)});
        }
    }

    /**
     * Remove a peer of the roster.
     *
     * @param {string} peerid
     * @param {string} reason
     */
    removePeer(peerid, reason) {
        if (!this.peers.has(peerid)) {
            return;
        }
        if (this.emitted.delete(peerid)) {
            this.emit('trackended', {peerid: peerid});
        }
        this.peers.delete(peerid);
        this.emit('peerleft', {peerid: peerid, reason: reason});
    }

    /**
     * Remove every peer.
     *
     * @param {string} reason
     */
    removeAllPeers(reason) {
        Array.from(this.peers.keys()).forEach((peerid) => this.removePeer(peerid, reason));
    }

    /**
     * After a welcome: ping and token refresh run, reconnect state is reset.
     */
    afterWelcome() {
        this.retrying = false;
        this.retryattempt = 0;
        this.retrystart = 0;
        this.refreshfirst = false;
        this.startPing();
        this.scheduleRefresh(Proto.refreshDelay(this.result.refreshafter) - (Date.now() - this.tokenreceived));
    }

    /**
     * Start the application ping.
     */
    startPing() {
        this.stopPing();
        this.pingtimer = setInterval(() => {
            const ws = this.ws;
            if (!ws || !this.welcomed || this.pongtimer) {
                return;
            }
            this.pingcount = this.pingcount >= MAX_PING ? 0 : this.pingcount + 1;
            if (!this.sendFrame(Proto.ping(this.pingcount))) {
                return;
            }
            this.pongtimer = setTimeout(() => {
                this.pongtimer = null;
                if (this.ws === ws && this.welcomed) {
                    Log.debug(LOGPREFIX + 'no pong');
                    this.dropSocket(ws, 1006);
                }
            }, PONG_TIMEOUT);
        }, PING_INTERVAL);
    }

    /**
     * Stop the application ping.
     */
    stopPing() {
        if (this.pingtimer) {
            clearInterval(this.pingtimer);
            this.pingtimer = null;
        }
        if (this.pongtimer) {
            clearTimeout(this.pongtimer);
            this.pongtimer = null;
        }
    }

    /**
     * Schedule the next token refresh.
     *
     * @param {number} delay Milliseconds (at least 1 s is waited).
     */
    scheduleRefresh(delay) {
        if (this.refreshtimer) {
            clearTimeout(this.refreshtimer);
        }
        this.refreshtimer = setTimeout(() => {
            this.refreshtimer = null;
            this.refreshToken();
        }, Math.max(1000, Number(delay) || 0));
    }

    /**
     * Renew the sync token through Moodle (which re-runs every access check) and send it.
     */
    refreshToken() {
        if (this.state !== 'joined' || this.refreshing) {
            return;
        }
        this.refreshing = true;
        this.fetchJoin(true).then((result) => {
            this.refreshing = false;
            if (!this.isActive()) {
                return;
            }
            this.applyResult(result, true);
            if (this.welcomed) {
                this.sendFrame(Proto.auth(result.token));
            }
            // Looks can change while people are in the room (the mesh asks again on every poll).
            this.queueLooks(Array.from(this.peers.keys()));
            this.scheduleRefresh(Proto.refreshDelay(result.refreshafter));
            return;
        }, (error) => {
            this.refreshing = false;
            if (!this.isActive()) {
                return;
            }
            if (isNetworkError(error)) {
                // Try again; vrroom-sync closes the session (4410) if the token runs out first.
                this.scheduleRefresh(REFRESH_RETRY);
                return;
            }
            const reason = reasonFor(error);
            Log.debug(LOGPREFIX + 'access ended (' + reason + ')');
            this.shutdown('left', reason === 'sessionexpired' ? 'sessionexpired' : 'closed');
        }).catch((error) => Log.debug(error));
    }

    /**
     * The welcomed socket closed: act on the close code (§2.4 of the protocol).
     *
     * @param {number} code Close code.
     */
    onLost(code) {
        const lasted = this.welcometime ? Date.now() - this.welcometime : 0;
        const protocol = Proto.protocolCloseAction(this.protocolcloses, code, lasted);
        this.protocolcloses = protocol.count;
        if (protocol.giveup) {
            // The service keeps closing for malformed frames: reconnecting would send the same ones.
            this.protocolcloses = 0;
            this.shutdown('left', 'mismatch');
            return;
        }
        const action = Proto.closeAction(code, true);
        if (action.action === 'left') {
            this.shutdown('left', action.reason);
            return;
        }
        if (action.action === 'fail') {
            this.shutdown('failed', action.reason);
            return;
        }
        this.startReconnect(action.action === 'refresh');
    }

    /**
     * Start (or continue) reconnecting with back-off.
     *
     * @param {boolean} refreshfirst Whether the next attempt needs a new token first.
     */
    startReconnect(refreshfirst) {
        if (refreshfirst) {
            this.refreshfirst = true;
        }
        if (this.refreshtimer) {
            clearTimeout(this.refreshtimer);
            this.refreshtimer = null;
        }
        if (!this.retrying) {
            this.retrying = true;
            this.retryattempt = 0;
            this.retrystart = Date.now();
        }
        if (this.state === 'joined') {
            this.setState('reconnecting', 'network');
        }
        if (Date.now() - this.retrystart >= Proto.GIVE_UP_AFTER) {
            this.shutdown('left', 'network');
            return;
        }
        const delay = Proto.backoff(this.retryattempt);
        this.retryattempt++;
        if (this.retrytimer) {
            clearTimeout(this.retrytimer);
        }
        this.retrytimer = setTimeout(() => {
            this.retrytimer = null;
            this.reconnectAttempt();
        }, delay);
    }

    /**
     * One reconnect attempt: refresh the token when needed, open the socket, take over the welcome.
     */
    reconnectAttempt() {
        if (this.state !== 'reconnecting') {
            return;
        }
        const needtoken = this.refreshfirst || this.tokenStale();
        const token = needtoken ? this.fetchJoin(true).then((result) => {
            if (this.state !== 'reconnecting') {
                throw joinError('closed');
            }
            this.applyResult(result, true);
            this.refreshfirst = false;
            return undefined;
        }, (error) => {
            if (isNetworkError(error)) {
                // Moodle not reachable: count it as a failed attempt.
                throw closeFailure(1006, false);
            }
            throw joinError('closed', error);
        }) : Promise.resolve();
        token.then(() => this.connectOnce()).then((welcome) => {
            if (this.state !== 'reconnecting') {
                this.closeSocket(Proto.CLOSE.NORMAL);
                return;
            }
            this.applyWelcome(welcome);
            this.afterWelcome();
            this.setState('joined', '');
            if (!this.lkroom && this.result.voice.available) {
                this.scheduleVoiceRetry();
            }
            return;
        }).catch((failure) => {
            if (this.state !== 'reconnecting' || (failure && failure.aborted)) {
                return;
            }
            if (!failure || !failure.closefailure) {
                // Moodle refused a new token: access has ended (or the Moodle session has).
                const reason = reasonFor(failure ? failure.cause : null);
                Log.debug(LOGPREFIX + 'access ended (' + reason + ')');
                this.shutdown('left', reason === 'sessionexpired' ? 'sessionexpired' : 'closed');
                return;
            }
            const code = failure.code ? failure.code : 1006;
            Log.debug(LOGPREFIX + 'reconnect failed (' + code + ')');
            this.onLost(code);
            return;
        });
    }

    /**
     * Stop the socket, timers, waits and voice.
     */
    stopEverything() {
        this.cancelWaits();
        this.closeSocket(Proto.CLOSE.NORMAL);
        [this.refreshtimer, this.retrytimer].forEach((timer) => {
            if (timer) {
                clearTimeout(timer);
            }
        });
        this.refreshtimer = null;
        this.retrytimer = null;
        this.retrying = false;
        this.refreshing = false;
        this.stopVoice();
    }

    /**
     * End the session locally.
     *
     * @param {string} state 'left' or 'failed'.
     * @param {string} reason State reason.
     */
    shutdown(state, reason) {
        this.stopEverything();
        this.removeAllPeers('left');
        this.self = null;
        this.setState(state, reason);
    }

    // Voice (LiveKit).

    /**
     * Connect the voice room in the background. A failure never affects the room itself.
     *
     * @param {Object} voice Voice block of the join result {available, url, token}.
     */
    startVoice(voice) {
        if (!voice || !voice.available || !voice.url || !voice.token || !this.RoomClass || !this.isActive()) {
            return;
        }
        this.lastvoiceattempt = Date.now();
        let room;
        try {
            room = new this.RoomClass({
                adaptiveStream: false,
                dynacast: false,
                disconnectOnPageLeave: false,
                // The voice chat owns the microphone track: LiveKit must never stop it.
                stopLocalTrackOnUnpublish: false,
            });
        } catch (error) {
            Log.debug(error);
            return;
        }
        this.lkroom = room;
        this.voiceconnected = false;
        this.publishedtrack = null;
        room.on(RoomEvent.TrackSubscribed, (track, publication, participant) => {
            if (this.lkroom !== room) {
                return;
            }
            // In a talk circle only its members are heard (autoSubscribe takes everyone else's too).
            if (participant && !this.inTalkCircle(participant.identity)) {
                unsubscribeQuietly(publication);
                return;
            }
            this.onRemoteTrack(track, participant);
        });
        room.on(RoomEvent.TrackUnsubscribed, (track, publication, participant) => {
            if (this.lkroom === room && participant) {
                this.onRemoteTrackEnded(participant.identity, track);
            }
        });
        room.on(RoomEvent.ParticipantDisconnected, (participant) => {
            if (this.lkroom === room && participant) {
                this.onRemoteTrackEnded(participant.identity, null);
            }
        });
        room.on(RoomEvent.Disconnected, () => {
            if (this.lkroom === room) {
                Log.debug(LOGPREFIX + 'voice disconnected');
                this.forgetVoiceRoom();
                this.voiceDown();
                this.scheduleVoiceRetry();
            }
        });
        Promise.resolve().then(() => room.connect(voice.url, voice.token, {autoSubscribe: true})).then(() => {
            if (this.lkroom !== room) {
                return undefined;
            }
            this.voiceconnected = true;
            this.setVoice(true, '');
            this.applyTalkCircle();
            return this.publishLocal();
        }).catch((error) => {
            Log.debug(error);
            if (this.lkroom === room) {
                this.forgetVoiceRoom();
                disconnectQuietly(room);
                this.voiceDown();
                this.scheduleVoiceRetry();
            }
        });
    }

    /**
     * A talk circle (person menu): a one-to-one talk, or a group talk at a teacher's orb. While it lasts only its other
     * members may subscribe to this browser's voice, and this browser hears only them. The voice server enforces the
     * first (LiveKit publisher-side subscription permissions, which hold against any other client); the second is this
     * browser unsubscribing. mod_vrroom calls this with the circle's current other members (again on every join and
     * leave), and with null when it ends.
     *
     * @param {string[]|null} peerids The other members, or null.
     */
    setTalkCircle(peerids) {
        const members = Array.isArray(peerids)
            ? Array.from(new Set(peerids.filter((id) => Proto.isPeerId(id)))).sort() : [];
        const circle = Array.isArray(peerids) ? members : null;
        if (JSON.stringify(circle) === JSON.stringify(this.talkcircle)) {
            return;
        }
        this.talkcircle = circle;
        this.applyTalkCircle();
    }

    /**
     * A one-to-one talk: a circle of the partner alone.
     *
     * @param {string|null} peerid The partner's peer id, or null.
     */
    setOneToOnePartner(peerid) {
        this.setTalkCircle(peerid ? [peerid] : null);
    }

    /**
     * Whether a remote participant may be heard now: anyone without a circle, only its members within one.
     *
     * @param {string} identity The participant's identity (its peer id).
     * @returns {boolean}
     */
    inTalkCircle(identity) {
        return !this.talkcircle || this.talkcircle.includes(identity);
    }

    /**
     * Apply the talk circle to the voice room, when connected (again after a reconnect).
     */
    applyTalkCircle() {
        const room = this.lkroom;
        if (!room || !this.voiceconnected) {
            return;
        }
        const circle = this.talkcircle;
        Promise.resolve().then(() => (circle
            ? room.localParticipant.setTrackSubscriptionPermissions(false,
                circle.map((id) => ({participantIdentity: id, allowAll: true})))
            : room.localParticipant.setTrackSubscriptionPermissions(true))).catch((error) => Log.debug(error));
        room.remoteParticipants.forEach((participant) => {
            participant.trackPublications.forEach((publication) => {
                if (publication.kind !== Track.Kind.Audio) {
                    return;
                }
                if (this.inTalkCircle(participant.identity)) {
                    try {
                        publication.setSubscribed(true);
                    } catch (error) {
                        Log.debug(error);
                    }
                } else {
                    unsubscribeQuietly(publication);
                }
            });
        });
    }

    /**
     * The person menu's details of other people, as this viewer may see them (Moodle decides, the companion service
     * never sees them): whether each may moderate, whether the viewer blocked them, and whether and where the viewer
     * can message them. Peer ids Moodle does not know are left out.
     *
     * @param {string[]} peerids The people.
     * @returns {Promise<Object>} {[peerid]: {moderate, blocked, canmessage, messageurl}}
     */
    getPeerDetails(peerids) {
        const ids = Array.from(new Set((Array.isArray(peerids) ? peerids : []).filter((id) => Proto.isPeerId(id))));
        if (!ids.length) {
            return Promise.resolve({});
        }
        const cmid = Number(this.config.cmid) || 0;
        const calls = [];
        for (let i = 0; i < ids.length; i += PEERS_MAX) {
            calls.push(Promise.resolve().then(() => this.peersCall(cmid, ids.slice(i, i + PEERS_MAX))));
        }
        return Promise.all(calls).then((lists) => {
            const details = {};
            lists.forEach((list) => (Array.isArray(list) ? list : []).forEach((entry) => {
                if (entry && ids.includes(entry.peerid)) {
                    details[entry.peerid] = {
                        appearance: typeof entry.appearance === 'string' ? entry.appearance : '',
                        picture: typeof entry.picture === 'string' ? entry.picture : '',
                        assets: typeof entry.assets === 'string' ? entry.assets : '',
                        moderate: !!entry.moderate,
                        blocked: !!entry.blocked,
                        canmessage: !!entry.canmessage,
                        messageurl: entry.canmessage && typeof entry.messageurl === 'string' ? entry.messageurl : '',
                    };
                }
            }));
            return details;
        });
    }

    /**
     * Ask Moodle how people look (and the person menu's flags), gathering those who join together into one call, and
     * put it on their roster entries: the avatar layer dresses them from the peer's appearance, picture and assets,
     * as on the mesh. Without this every avatar in a companion room was a plain mannequin.
     *
     * @param {string[]} peerids
     */
    queueLooks(peerids) {
        this.lookqueue = this.lookqueue || new Set();
        peerids.forEach((id) => this.lookqueue.add(id));
        if (this.looktimer || !this.lookqueue.size) {
            return;
        }
        this.looktimer = setTimeout(() => {
            this.looktimer = null;
            const ids = Array.from(this.lookqueue).filter((id) => this.peers.has(id));
            this.lookqueue.clear();
            this.getPeerDetails(ids).then((details) => this.applyLooks(details)).catch((error) => Log.debug(error));
        }, LOOKS_DELAY);
    }

    /**
     * Put looks and flags from getPeerDetails() on the roster, telling listeners of each change.
     *
     * @param {Object<string, Object>} details Peer id → details.
     */
    applyLooks(details) {
        if (this.disposed) {
            return;
        }
        Object.keys(details).forEach((peerid) => {
            const peer = this.peers.get(peerid);
            if (!peer) {
                return;
            }
            const fields = LOOK_FIELDS.concat(PERSON_FLAGS, ['messageurl']);
            if (fields.every((field) => peer[field] === details[peerid][field])) {
                return;
            }
            fields.forEach((field) => {
                peer[field] = details[peerid][field];
            });
            this.emit('peerupdated', {peer: copyPeer(peer)});
        });
    }

    /**
     * The voice room failed: say so once this session's voice check has its answer (at most its 15 s), so the first
     * notice already gives the plainer reason when the check fails too (the room shows its first notice only once).
     */
    voiceDown() {
        Promise.resolve(this.voicechecking).catch(() => undefined).then(() => {
            if (this.isActive() && !this.voiceconnected) {
                this.setVoice(false, 'unreachable');
            }
            return undefined;
        }).catch((error) => Log.debug(error));
    }

    /**
     * The students' voice check, once per Moodle session: can this browser reach the voice server at all? Moodle hands
     * out a test token for a throwaway room of one (vrroomruntime_companion_voicecheck, rate limited), and the browser
     * joins it as the administrators' test page does. When it cannot, the room says plainly that voice will not reach
     * this person here, unless the real voice room has connected meanwhile. The result is kept in session storage, so
     * other rooms in the same session ask no more.
     *
     * @returns {Promise<string|null>} 'ok', 'mixed', 'timeout', 'failed', or null when there was nothing to check.
     */
    checkVoiceOnce() {
        const voice = this.result && this.result.voice;
        if (this.voicechecking || !voice || !voice.available) {
            return this.voicechecking || Promise.resolve(null);
        }
        const key = VOICECHECK_KEY + this.sesskey;
        let stored = null;
        try {
            stored = this.store ? this.store.getItem(key) : null;
        } catch (error) {
            stored = null;
        }
        const checked = stored ? Promise.resolve(stored) : Promise.resolve()
            .then(() => this.voicecheck(Number(this.config.cmid) || 0))
            .then((answer) => (answer && answer.status === 'ok' && answer.url && answer.token
                ? checkVoice(answer.url, answer.token, this.RoomClass) : null))
            .then((result) => {
                if (result && this.store) {
                    try {
                        this.store.setItem(key, result);
                    } catch (error) {
                        // Storage full or refused: the next room checks again (the server still limits it).
                    }
                }
                return result;
            });
        this.voicechecking = checked.then((result) => {
            Log.debug(LOGPREFIX + 'voice check: ' + result);
            if (result && result !== 'ok' && this.isActive() && !this.voiceconnected) {
                this.voicecheckfailed = true;
                this.setVoice(false, 'checkfailed');
            }
            return result;
        }).catch((error) => {
            Log.debug(error);
            return null;
        });
        return this.voicechecking;
    }

    /**
     * Forget the voice room: remote streams end, nothing is published any more.
     */
    forgetVoiceRoom() {
        this.lkroom = null;
        this.voiceconnected = false;
        this.publishedtrack = null;
        this.remote.clear();
        Array.from(this.emitted).forEach((peerid) => {
            this.emitted.delete(peerid);
            this.emit('trackended', {peerid: peerid});
        });
    }

    /**
     * Disconnect the voice room on purpose.
     */
    stopVoice() {
        if (this.voicetimer) {
            clearTimeout(this.voicetimer);
            this.voicetimer = null;
        }
        const room = this.lkroom;
        this.forgetVoiceRoom();
        // Unknown again until the next session's voice room connects or fails (no event: the
        // session has ended).
        this.voiceok = null;
        this.voicereason = '';
        if (room) {
            // Not stopping the tracks: the voice chat owns the microphone.
            Promise.resolve().then(() => room.disconnect(false)).catch((error) => Log.debug(error));
        }
    }

    /**
     * Reconnect the voice room later with a fresh voice token (at most once per 30 s).
     */
    scheduleVoiceRetry() {
        if (this.voicetimer || this.disposed || !this.isActive() || !this.result || !this.result.voice.available) {
            return;
        }
        const delay = Math.max(VOICE_RETRY_DELAY, this.lastvoiceattempt + VOICE_RETRY_INTERVAL - Date.now());
        this.voicetimer = setTimeout(() => {
            this.voicetimer = null;
            if (!this.isActive() || this.lkroom) {
                return;
            }
            this.lastvoiceattempt = Date.now();
            this.fetchJoin(false).then((result) => {
                if (!this.isActive() || this.lkroom) {
                    return;
                }
                if (this.result) {
                    this.result.voice = result.voice;
                }
                if (result.voice.available && result.voice.token) {
                    this.startVoice(result.voice);
                }
                return;
            }, (error) => {
                Log.debug(LOGPREFIX + 'voice token not renewed (' + reasonFor(error) + ')');
                if (isNetworkError(error)) {
                    this.scheduleVoiceRetry();
                }
            }).catch((error) => Log.debug(error));
        }, delay);
    }

    /**
     * A remote LiveKit track was subscribed.
     *
     * @param {Object} track LiveKit RemoteTrack.
     * @param {Object} participant LiveKit RemoteParticipant.
     */
    onRemoteTrack(track, participant) {
        if (!track || track.kind !== Track.Kind.Audio || !track.mediaStreamTrack || !participant) {
            return;
        }
        const peerid = participant.identity;
        if (!Proto.isPeerId(peerid) || (this.self && peerid === this.self.peerid)) {
            return;
        }
        const current = this.remote.get(peerid);
        if (current && current.mst === track.mediaStreamTrack) {
            return;
        }
        let stream;
        try {
            stream = new MediaStream([track.mediaStreamTrack]);
        } catch (error) {
            Log.debug(error);
            return;
        }
        this.remote.set(peerid, {stream: stream, mst: track.mediaStreamTrack});
        if (this.peers.has(peerid)) {
            this.emitTrack(peerid);
        }
    }

    /**
     * A remote LiveKit track (or all of a participant's, when track is null) ended.
     *
     * @param {string} peerid Participant identity.
     * @param {Object|null} track LiveKit RemoteTrack.
     */
    onRemoteTrackEnded(peerid, track) {
        const current = this.remote.get(peerid);
        if (!current) {
            return;
        }
        if (track && track.mediaStreamTrack && track.mediaStreamTrack !== current.mst) {
            return;
        }
        this.remote.delete(peerid);
        if (this.emitted.delete(peerid)) {
            this.emit('trackended', {peerid: peerid});
        }
    }

    /**
     * Tell listeners about a peer's voice stream.
     *
     * @param {string} peerid
     */
    emitTrack(peerid) {
        const current = this.remote.get(peerid);
        if (!current) {
            return;
        }
        this.emitted.add(peerid);
        this.emit('track', {peerid: peerid, stream: current.stream});
    }

    /**
     * Bring the published microphone track in line with the local track (in order).
     *
     * @returns {Promise<void>} Never rejects.
     */
    publishLocal() {
        this.publishqueue = this.publishqueue.then(() => this.syncPublication()).catch((error) => {
            Log.debug(error);
        });
        return this.publishqueue;
    }

    /**
     * Publish, replace or unpublish the microphone track.
     *
     * @returns {Promise<void>}
     */
    syncPublication() {
        const room = this.lkroom;
        if (!room || !this.voiceconnected || this.publishedtrack === this.localtrack) {
            return Promise.resolve();
        }
        const want = this.localtrack;
        const old = this.publishedtrack;
        let chain = Promise.resolve();
        if (old) {
            // The voice chat owns the track: unpublish without stopping it.
            chain = chain.then(() => room.localParticipant.unpublishTrack(old, false)).then(() => {
                if (this.lkroom === room && this.publishedtrack === old) {
                    this.publishedtrack = null;
                }
                return undefined;
            });
        }
        if (want) {
            chain = chain.then(() => {
                if (this.lkroom !== room || this.localtrack !== want) {
                    return undefined;
                }
                return this.publishMicrophone(room, want);
            });
        }
        return chain.then(() => {
            // The local track may have changed meanwhile.
            if (this.lkroom === room && this.voiceconnected && this.publishedtrack !== this.localtrack) {
                return this.syncPublication();
            }
            return undefined;
        });
    }

    /**
     * Publish the microphone track to the voice room.
     *
     * @param {Object} room The LiveKit room.
     * @param {MediaStreamTrack} want The local track.
     * @returns {Promise<void>}
     */
    publishMicrophone(room, want) {
        return room.localParticipant.publishTrack(want, {source: Track.Source.Microphone, name: 'microphone'})
            .then(() => {
                if (this.lkroom === room) {
                    this.publishedtrack = want;
                }
                return undefined;
            });
    }

    // The transport interface.

    /**
     * Leave the room. Idempotent; never rejects.
     *
     * @returns {Promise<void>}
     */
    leave() {
        if (this.state === 'idle' || this.state === 'left' || this.state === 'failed') {
            this.stopEverything();
            return Promise.resolve();
        }
        if (this.welcomed) {
            this.sendFrame(Proto.leave());
        }
        this.stopEverything();
        this.removeAllPeers('left');
        this.self = null;
        this.setState('left', '');
        return Promise.resolve();
    }

    /**
     * Best-effort synchronous leave (pagehide).
     */
    leaveOnUnload() {
        if (this.state === 'idle' || this.state === 'left' || this.state === 'failed') {
            return;
        }
        if (this.welcomed) {
            this.sendFrame(Proto.leave());
        }
        this.stopEverything();
        this.removeAllPeers('left');
        this.self = null;
        this.setState('left', '');
    }

    /**
     * The local peer while joined.
     *
     * @returns {Object|null}
     */
    getSelf() {
        return this.self ? copyPeer(this.self) : null;
    }

    /**
     * The other peers.
     *
     * @returns {Object[]}
     */
    getPeers() {
        return Array.from(this.peers.values()).map(copyPeer);
    }

    /**
     * Send to everybody in the room through vrroom-sync.
     *
     * @param {string} channel 'pose' or 'state'.
     * @param {Object} message
     */
    broadcast(channel, message) {
        if (this.state !== 'joined' || !this.welcomed || !this.ws) {
            return;
        }
        if (channel !== 'pose' && channel !== 'state') {
            return;
        }
        const data = encode(channel, message);
        if (data === null) {
            return;
        }
        if (channel === 'pose') {
            if (this.ws.bufferedAmount > POSE_BUFFER_LIMIT) {
                return;
            }
            this.sendFrame(Proto.pose(data));
        } else {
            this.sendFrame(Proto.state(data));
        }
    }

    /**
     * Send to one peer through vrroom-sync (states only; poses always go to everybody).
     *
     * @param {string} peerid
     * @param {string} channel 'pose' or 'state'.
     * @param {Object} message
     */
    send(peerid, channel, message) {
        if (channel !== 'state' || this.state !== 'joined' || !this.welcomed || !this.peers.has(peerid)) {
            return;
        }
        const data = encode('state', message);
        if (data !== null) {
            this.sendFrame(Proto.state(data, peerid));
        }
    }

    /**
     * Set (or clear) the microphone track sent to everybody. Published when the voice room is
     * connected (again after a voice reconnect).
     *
     * @param {MediaStreamTrack|null} track
     * @returns {Promise<void>} Never rejects.
     */
    setLocalAudio(track) {
        this.localtrack = track || null;
        return this.publishLocal();
    }

    /**
     * A peer's remote audio stream.
     *
     * @param {string} peerid
     * @returns {MediaStream|null}
     */
    getRemoteStream(peerid) {
        const current = this.remote.get(peerid);
        return current && this.emitted.has(peerid) ? current.stream : null;
    }

    /**
     * Leave (best effort) and release everything, listeners included.
     */
    dispose() {
        if (this.disposed) {
            return;
        }
        Promise.resolve(this.leave()).catch((error) => Log.debug(error));
        this.disposed = true;
        this.localtrack = null;
        if (this.looktimer) {
            clearTimeout(this.looktimer);
            this.looktimer = null;
        }
        this.clear();
    }
}

/**
 * Create a companion transport (the factory the live controller loads by module name).
 *
 * @param {Object} liveconfig The launch config live block.
 * @param {Object} [options] {WebSocket?, Room?, call?} for tests.
 * @returns {CompanionTransport}
 */
export const createTransport = (liveconfig, options) => new CompanionTransport(liveconfig, options || {});

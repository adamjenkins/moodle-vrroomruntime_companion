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

namespace vrroomruntime_companion\admin;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

use vrroomruntime_companion\local\config;

/**
 * A secret setting (unmaskable password): empty, or at least 32 characters without spaces.
 *
 * Stored encrypted with the site's key (\core\encryption), so a database dump or backup does not give the secret
 * away; shown decrypted to administrators, who may unmask it to copy it into the companion stack. A stored value that
 * cannot be decrypted (the key file in the data directory is missing or was replaced) is shown empty, with a warning.
 * The config log masks the value (admin_setting_configpasswordunmask::add_to_config_log()).
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_secret extends \admin_setting_configpasswordunmask {
    /**
     * Constructor.
     *
     * @param string $name Setting name, 'vrroomruntime_companion/<name>'.
     * @param \lang_string|string $visiblename Label.
     * @param \lang_string|string $description Description.
     */
    public function __construct(string $name, $visiblename, $description) {
        parent::__construct($name, $visiblename, $description, '');
    }

    /**
     * Store the secret trimmed.
     *
     * @param mixed $data The submitted value.
     * @return string '' when saved, else the error message.
     */
    public function write_setting($data) {
        $data = trim((string)$data);
        $validated = $this->validate($data);
        if ($validated !== true) {
            return $validated;
        }
        return $this->config_write($this->name, \core\encryption::encrypt($data)) ? '' : get_string('errorsetting', 'admin');
    }

    /**
     * The secret, decrypted.
     *
     * @return string|null null when never saved, '' when empty or unreadable.
     */
    public function get_setting() {
        $stored = $this->config_read($this->name);
        if ($stored === null) {
            return null;
        }
        $stored = trim((string)$stored);
        if (!config::is_encrypted($stored)) {
            return $stored;
        }
        try {
            return trim(\core\encryption::decrypt($stored));
        } catch (\moodle_exception $e) {
            return '';
        }
    }

    /**
     * The field, with a warning above the description when the stored secret cannot be decrypted.
     *
     * @param mixed $data The value.
     * @param string $query Admin search query.
     * @return string
     */
    public function output_html($data, $query = '') {
        global $OUTPUT;
        if (in_array($this->name, config::unreadable_secrets(), true)) {
            $warning = $OUTPUT->render_from_template('vrroomruntime_companion/unreadablesecret', [
                'message' => get_string('errorsecretunreadable', config::COMPONENT),
            ]);
            $this->description = $warning . $this->description;
        }
        return parent::output_html($data, $query);
    }

    /**
     * Check the secret.
     *
     * @param mixed $data The submitted value.
     * @return bool|string true, or the error message.
     */
    public function validate($data) {
        $data = trim((string)$data);
        if ($data === '') {
            return true;
        }
        if (strlen($data) < config::MIN_SECRET_LENGTH || preg_match('/\s/', $data)) {
            return get_string('errorinvalidsecret', config::COMPONENT);
        }
        return true;
    }
}

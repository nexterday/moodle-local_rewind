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
 * Slider through the versions of an activity. Without this script the list of versions does the same.
 *
 * @module     local_rewind/timeline
 * @copyright  2026 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';

const DELAY = 200;

/**
 * Shows a version without loading the page again.
 *
 * @param {HTMLElement} root
 * @param {number} id
 * @param {object} state holds the number of the newest request
 */
const show = async(root, id, state) => {
    const request = ++state.request;
    const pending = new Pending('local_rewind/timeline:show');
    const region = root.querySelector('[data-rwd-region="version"]');
    region.classList.add('rwd-loading');
    try {
        const {html} = await Promise.resolve(Ajax.call([{
            methodname: 'local_rewind_get_version',
            args: {id, 'with': Number(root.dataset.rwdWith)},
        }])[0]);
        if (request === state.request) {
            Templates.replaceNodeContents(region, html, '');
            const url = new URL(window.location.href);
            url.searchParams.set('id', id);
            window.history.replaceState(null, '', url);
            root.querySelectorAll('[data-rwd-version]').forEach(link => {
                const chosen = Number(link.dataset.rwdVersion) === id;
                link.classList.toggle('active', chosen);
                if (chosen) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        }
    } catch (error) {
        Notification.exception(error);
    }
    if (request === state.request) {
        region.classList.remove('rwd-loading');
    }
    pending.resolve();
};

/**
 * Keeps the box of a whole text and the boxes of its places in line.
 *
 * @param {HTMLInputElement} box
 */
const choose = box => {
    const item = box.closest('[data-rwd-bundle]');
    const whole = item?.querySelector('[name="bundles[]"]');
    const places = [...(item?.querySelectorAll('[name="places[]"]') ?? [])];
    if (!whole || !places.length) {
        return;
    }
    if (box === whole) {
        places.forEach(place => {
            place.checked = whole.checked;
        });
        return;
    }
    const checked = places.filter(place => place.checked).length;
    whole.checked = checked === places.length;
    whole.indeterminate = checked > 0 && checked < places.length;
};

/**
 * Starts the slider.
 */
export const init = () => {
    const root = document.querySelector('[data-rwd-region="history"]');
    if (!root) {
        return;
    }
    root.addEventListener('change', event => {
        if (event.target.matches('[name="bundles[]"], [name="places[]"]')) {
            choose(event.target);
        }
    });
    root.addEventListener('click', event => {
        const button = event.target.closest('[data-rwd-action="all"], [data-rwd-action="none"]');
        if (button) {
            root.querySelectorAll('[name="bundles[]"], [name="places[]"]').forEach(box => {
                box.checked = button.dataset.rwdAction === 'all';
                box.indeterminate = false;
            });
        }
    });
    const slider = root.querySelector('[data-rwd-region="slider"]');
    if (!slider) {
        return;
    }
    const versions = JSON.parse(root.dataset.rwdVersions);
    const label = root.querySelector('[data-rwd-region="position"]');
    const state = {request: 0};
    let timer = null;
    let waiting = null;
    slider.addEventListener('input', () => {
        const version = versions[Number(slider.value)];
        slider.setAttribute('aria-valuetext', version.text);
        label.textContent = version.text;
        waiting = waiting ?? new Pending('local_rewind/timeline:wait');
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            show(root, version.id, state);
            waiting.resolve();
            waiting = null;
        }, DELAY);
    });
};

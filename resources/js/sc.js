import './local-time.js';
import './sc/tip.js';
import './sc/gear.js';
import { controls } from './sc/controls.js';
import { replay } from './sc/replay.js';
import { route } from './sc/route.js';
import { area, cols, days, line } from './sc/series.js';
import { strip } from './sc/strip.js';

const DRAWN = [['[data-days]', days], ['[data-area]', area], ['[data-line]', line], ['[data-cols]', cols], ['[data-strip]', strip], ['[data-route]', route]];
const WIDTH_BOUND = DRAWN.map(([selector]) => selector).join(',');

function draw(root = document) {
    for (const [selector, make] of DRAWN) {
        root.querySelectorAll(selector).forEach((element) => {
            try {
                make(element);
            } catch (error) {
                console.error(selector, error);
            }
        });
    }
}

window.SC = { draw };

import './site/tally.js';
import './site/floors.js';
import './site/dungeon-replay.js';
import './site/dungeon-page.js';
import './site/search.js';
import './site/copy.js';
import './site/pulse.js';
import './site/dialog.js';
import './site/account-anchors.js';
if (document.querySelector('[data-chart]')) {
    import('./charts.js');
}
if (document.querySelector('canvas[data-world-map]')) {
    import('./pages/maps.js');
}

const start = () => {
    controls();
    draw();
    document.querySelectorAll('[data-replay]').forEach(replay);
};

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
else start();

let pending;
addEventListener('resize', () => {
    clearTimeout(pending);
    pending = setTimeout(() => {
        document.querySelectorAll(WIDTH_BOUND).forEach((element) => element.replaceChildren());
        draw();
    }, 120);
});

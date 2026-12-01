// The traffic timelapse of the world map: the play of the last 24 whole hours (`/map/traffic`), one hour at a time, as
// zone rectangles that glow in proportion to the seconds played there that hour. The glow is capped at the 98th
// percentile of every zone-hour so one busy city does not turn the rest dark. It never starts by itself.
//
//   bindTimelapse(map, { url, zones, toggle, panel })
// url      where the traffic is read, `{ hours: [epoch seconds], zones: [{ id, seconds: [...] }] }`
// zones    the map's zone rectangles, [{ id, u0, v0, u1, v1 }]
// toggle   the button that opens and closes the panel; panel holds [data-lapse-play], [data-lapse-hour] (a range) and [data-lapse-label]

const STEP_MS = 700;
const PERCENTILE = 0.98;

const clock = new Intl.DateTimeFormat(undefined, { weekday: 'short', hour: 'numeric', minute: '2-digit' });

export function capOf(zones) {
    const values = zones.flatMap((zone) => zone.seconds.filter((seconds) => seconds > 0)).sort((a, b) => a - b);
    return values.length === 0 ? 1 : values[Math.floor((values.length - 1) * PERCENTILE)];
}

export function bindTimelapse(map, { url, zones, toggle, panel }) {
    const play = panel.querySelector('[data-lapse-play]');
    const scrub = panel.querySelector('[data-lapse-hour]');
    const label = panel.querySelector('[data-lapse-label]');
    const rects = new Map(zones.map((zone) => [zone.id, zone]));
    let traffic = null;
    let cap = 1;
    let timer = 0;
    let loading = false;

    const show = (index) => {
        scrub.value = String(index);
        label.textContent = clock.format(new Date(traffic.hours[index] * 1000));
        const lit = [];
        for (const zone of traffic.zones) {
            const rect = rects.get(zone.id);
            const seconds = zone.seconds[index];
            if (rect && seconds > 0) {
                lit.push({ u0: rect.u0, v0: rect.v0, u1: rect.u1, v1: rect.v1, level: Math.min(1, seconds / cap) });
            }
        }
        map.setGlow(lit);
    };

    const pause = () => {
        clearInterval(timer);
        timer = 0;
        play.setAttribute('aria-pressed', 'false');
        play.textContent = 'Play';
    };

    const start = () => {
        if (!traffic) {
            return;
        }
        play.setAttribute('aria-pressed', 'true');
        play.textContent = 'Pause';
        timer = setInterval(() => show((Number(scrub.value) + 1) % traffic.hours.length), STEP_MS);
    };

    const load = () => {
        if (traffic || loading) {
            return;
        }
        loading = true;
        label.textContent = 'Loading';
        fetch(url, { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(`traffic ${response.status}`))))
            .then(({ data }) => {
                traffic = data;
                cap = capOf(data.zones);
                scrub.max = String(data.hours.length - 1);
                scrub.disabled = data.zones.length === 0;
                play.disabled = data.zones.length === 0;
                if (data.zones.length === 0) {
                    label.textContent = 'No zone has enough play in the last 24 hours.';
                    return;
                }
                show(data.hours.length - 1);
            })
            .catch((error) => {
                label.textContent = 'The timelapse did not load.';
                console.error(error);
            })
            .finally(() => {
                loading = false;
            });
    };

    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-pressed') !== 'true';
        toggle.setAttribute('aria-pressed', String(open));
        panel.hidden = !open;
        if (open) {
            traffic ? show(Number(scrub.value)) : load();
            return;
        }
        pause();
        map.setGlow([]);
    });

    play.addEventListener('click', () => (timer ? pause() : start()));
    scrub.addEventListener('input', () => {
        pause();
        show(Number(scrub.value));
    });
}

const GROUPS = 8;
const NEAR = 85;

export const clock = (seconds) => {
    const whole = Math.max(0, Math.floor(seconds));
    const hours = Math.floor(whole / 3600);
    const minutes = String(Math.floor((whole % 3600) / 60)).padStart(2, '0');
    const rest = String(whole % 60).padStart(2, '0');
    return hours > 0 ? `${hours}:${minutes}:${rest}` : `${minutes}:${rest}`;
};

export const offset = (seconds) => (seconds === null ? '–' : seconds < 90 ? `+${seconds}s` : `+${Math.round(seconds / 60)}m`);

export const fight = (seconds) => (seconds === null ? '–' : seconds < 60 ? `${seconds}s` : `${Math.floor(seconds / 60)}m ${String(seconds % 60).padStart(2, '0')}s`);

const byTime = (a, b) => (a.t ?? Infinity) - (b.t ?? Infinity);

export const orderOf = (bosses) => bosses.map((boss, i) => i).sort((a, b) => byTime(bosses[a], bosses[b]) || a - b);

/** The spine of a floor: its bosses in time order, or, with none, up to eight clusters of its timed kills. */
export const routeFor = (floor, bosses, cells) => {
    const spine = bosses.filter((boss) => boss.floor === floor).sort(byTime).map(({ x, y, t }) => ({ x, y, t }));
    if (spine.length > 0) {
        return spine;
    }
    const timed = cells.filter((cell) => cell[4] !== null && cell[4] !== undefined).sort((a, b) => a[4] - b[4]);
    if (timed.length < 2) {
        return [];
    }
    const size = Math.ceil(timed.length / GROUPS);
    const route = [];
    for (let i = 0; i < timed.length; i += size) {
        const group = timed.slice(i, i + size);
        const mean = (at) => group.reduce((sum, cell) => sum + cell[at], 0) / group.length;
        route.push({ x: mean(1), y: mean(2), t: mean(4) });
    }
    return route;
};

/** Where the party is on a route at `t` thousandths of the run, or null when no point of it has a time. */
export const along = (route, t) => {
    const timed = route.filter((point) => point.t !== null);
    if (timed.length === 0) {
        return null;
    }
    if (t <= timed[0].t) {
        return [timed[0].x / 1000, timed[0].y / 1000];
    }
    for (let i = 1; i < timed.length; i++) {
        if (t <= timed[i].t) {
            const [a, b] = [timed[i - 1], timed[i]];
            const f = b.t === a.t ? 1 : (t - a.t) / (b.t - a.t);
            return [(a.x + (b.x - a.x) * f) / 1000, (a.y + (b.y - a.y) * f) / 1000];
        }
    }
    const last = timed[timed.length - 1];
    return [last.x / 1000, last.y / 1000];
};

export const reached = (bosses, order, t) => order.filter((i) => bosses[i].t !== null && bosses[i].t <= t);

export const recent = (bosses, t) => {
    const edge = t * 1000;
    let best = -1;
    let bestGap = NEAR;
    bosses.forEach((boss, i) => {
        if (boss.t !== null && edge - boss.t >= 0 && edge - boss.t < bestGap) {
            best = i;
            bestGap = edge - boss.t;
        }
    });
    return best;
};

export const statusOf = (dungeon, bosses, order, wipes, t) => {
    const edge = t * 1000;
    if (t >= 1) {
        return 'Run complete';
    }
    const doneIdx = recent(bosses, t);
    if (doneIdx >= 0) {
        return `Defeated ${bosses[doneIdx].name}`;
    }
    const wipe = wipes.find((w) => w.t !== null && edge - w.t >= 0 && edge - w.t < NEAR);
    if (wipe) {
        return `Wipe: ${wipe.name}`;
    }
    const next = order.map((i) => bosses[i]).find((boss) => boss.t !== null && boss.t > edge);
    if (t === 0) {
        return `Entering ${dungeon}`;
    }
    return next ? `Pushing to ${next.name}` : 'Clearing up';
};

// A dungeon's map draws where creatures died: dots on each floor picture that has yards, and one plot of yards for kill
// places that lie on no picture. The places come from the page's data-places address as cells already placed by the server.
const fit = (canvas) => {
    const ratio = window.devicePixelRatio || 1;
    const width = Math.round(canvas.clientWidth * ratio);
    const height = Math.round(canvas.clientHeight * ratio);
    if (canvas.width !== width || canvas.height !== height) {
        canvas.width = width;
        canvas.height = height;
    }
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, width, height);
    return { ctx, width, height, ratio };
};

const tint = (canvas, alpha) => getComputedStyle(canvas).color.replace('rgb(', 'rgba(').replace(')', `, ${alpha})`);

const dot = (ctx, canvas, x, y, radius, weight) => {
    const gradient = ctx.createRadialGradient(x, y, 0, x, y, radius);
    gradient.addColorStop(0, tint(canvas, 0.25 + 0.65 * weight));
    gradient.addColorStop(1, tint(canvas, 0));
    ctx.fillStyle = gradient;
    ctx.beginPath();
    ctx.arc(x, y, radius, 0, Math.PI * 2);
    ctx.fill();
};

const drawFloor = (canvas, points) => {
    const { ctx, width, height, ratio } = fit(canvas);
    if (points.length === 0 || width === 0) {
        return;
    }
    const top = Math.max(1, ...points.map((point) => point[3]));
    const radius = Math.max(5 * ratio, (5 * width) / Number(canvas.dataset.across));
    for (const [, px, py, n] of points) {
        dot(ctx, canvas, (px / 1000) * width, (py / 1000) * height, radius, Math.sqrt(n / top));
    }
};

const drawPlot = (canvas, points, cell) => {
    const { ctx, width, height, ratio } = fit(canvas);
    if (points.length === 0 || width === 0) {
        return;
    }
    const east = points.map((point) => point[1]);
    const south = points.map((point) => point[2]);
    const [west, far, north, near] = [Math.min(...east), Math.max(...east), Math.min(...south), Math.max(...south)];
    const margin = 28 * ratio;
    const span = Math.max(far - west, near - north, cell / 10);
    const scale = (Math.min(width, height) - 2 * margin) / span;
    const left = (width - (far - west) * scale) / 2;
    const above = (height - (near - north) * scale) / 2;
    const top = Math.max(1, ...points.map((point) => point[3]));
    for (const [, x, y, n] of points) {
        dot(ctx, canvas, left + (x - west) * scale, above + (y - north) * scale, Math.max(5 * ratio, (cell / 10) * scale * 0.7), Math.sqrt(n / top));
    }
    const bar = Math.max(10, 10 ** Math.floor(Math.log10(span / 3)));
    ctx.strokeStyle = ctx.fillStyle = getComputedStyle(canvas).getPropertyValue('--muted') || '#8a8a93';
    ctx.lineWidth = ratio;
    ctx.beginPath();
    ctx.moveTo(margin, height - margin / 2);
    ctx.lineTo(margin + bar * scale, height - margin / 2);
    ctx.stroke();
    ctx.font = `${11 * ratio}px sans-serif`;
    ctx.fillText(`${bar} yards`, margin, height - margin / 2 - 6 * ratio);
};

const setup = async (map) => {
    const toggle = map.querySelector('[data-places-toggle]');
    if (!toggle) {
        return;
    }
    const pick = map.querySelector('[data-places-creature]');
    const status = map.querySelector('[data-places-status]');
    const plot = map.querySelector('.floor-plot');
    const floors = [...map.querySelectorAll('.floor-dots')];
    let data;
    try {
        const response = await fetch(map.dataset.places, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error(String(response.status));
        }
        data = await response.json();
    } catch {
        status.textContent = 'Kill places did not load.';
        return;
    }
    const chosen = (points) => points.filter((point) => pick.value === '' || String(point[0]) === pick.value);
    const draw = () => {
        const shown = toggle.checked;
        let kills = 0;
        for (const canvas of floors) {
            const points = shown ? chosen(data.floors[Number(canvas.dataset.floor)] ?? []) : [];
            if (!canvas.closest('.floor').hidden) {
                kills += points.reduce((sum, point) => sum + point[3], 0);
            }
            drawFloor(canvas, points);
        }
        const loose = shown ? chosen(data.plot) : [];
        plot.hidden = loose.length === 0;
        drawPlot(plot.querySelector('canvas'), loose, data.cell);
        kills += loose.reduce((sum, point) => sum + point[3], 0);
        const showing = map.querySelector('.floor:not([hidden])');
        const unscaled = showing !== null && showing.querySelector('.floor-dots') === null && data.plot.length === 0;
        status.textContent = shown ? (unscaled ? 'This picture has no scale, so no kill places are drawn on it.' : `${kills.toLocaleString('en-US')} kills drawn`) : '';
    };
    toggle.addEventListener('change', draw);
    pick.addEventListener('change', draw);
    const watcher = new ResizeObserver(draw);
    [...floors, plot.querySelector('canvas')].forEach((canvas) => watcher.observe(canvas));
    draw();
};

document.querySelectorAll('.floors[data-places]').forEach(setup);

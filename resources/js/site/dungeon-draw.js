export const MAX_ZOOM = 3.5;

export const project = (vw, vh, imgW, imgH, cam) => {
    const scale = Math.min(vw / imgW, vh / imgH) * cam.zoom;
    return { scale, tx: vw / 2 - cam.cx * imgW * scale, ty: vh / 2 - cam.cy * imgH * scale, imgW, imgH };
};

export const toScreen = (view, px, py) => [view.tx + px * view.imgW * view.scale, view.ty + py * view.imgH * view.scale];

export const toImage = (view, sx, sy) => [(sx - view.tx) / (view.imgW * view.scale), (sy - view.ty) / (view.imgH * view.scale)];

export const clampCam = (cam) => {
    const zoom = Math.min(MAX_ZOOM, Math.max(1, cam.zoom));
    const reach = 0.5 / zoom;
    return { cx: Math.min(1 - reach, Math.max(reach, cam.cx)), cy: Math.min(1 - reach, Math.max(reach, cam.cy)), zoom };
};

export const fit = (canvas) => {
    const ratio = window.devicePixelRatio || 1;
    const width = Math.round(canvas.clientWidth * ratio);
    const height = Math.round(canvas.clientHeight * ratio);
    if (canvas.width !== width || canvas.height !== height) {
        canvas.width = width;
        canvas.height = height;
    }
    const ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);
    return { ctx, width: canvas.clientWidth, height: canvas.clientHeight, ratio };
};

export const sprite = (color) => {
    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = size;
    const ctx = canvas.getContext('2d');
    const gradient = ctx.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
    gradient.addColorStop(0, 'rgba(255,255,255,1)');
    gradient.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = gradient;
    ctx.fillRect(0, 0, size, size);
    ctx.globalCompositeOperation = 'source-in';
    ctx.fillStyle = color;
    ctx.fillRect(0, 0, size, size);
    return canvas;
};

const stamp = (ctx, image, x, y, radius, alpha) => {
    ctx.globalAlpha = alpha;
    ctx.drawImage(image, x - radius, y - radius, radius * 2, radius * 2);
    ctx.globalAlpha = 1;
};

/**
 * Draws one floor into the viewport canvas: settled kill heat, pulsing ripples where kills fall now, the route
 * ribbon (dashed ahead, solid behind), wipe marks and the leading beacon, all through the same `toScreen`.
 */
export const drawScene = (canvas, scene) => {
    const { ctx, width, height } = fit(canvas);
    const { view, kills, route, wipes, t, now, colors, radius, layers, beacon } = scene;
    const point = (x, y) => toScreen(view, x / 1000, y / 1000);
    if (layers.kills && kills.length > 0) {
        const top = Math.max(1, ...kills.map((cell) => cell[3]));
        const edge = t * 1000;
        for (const [, x, y, n, kt] of kills) {
            if (kt !== null && kt > edge) {
                continue;
            }
            const [sx, sy] = point(x, y);
            if (sx < -radius || sy < -radius || sx > width + radius || sy > height + radius) {
                continue;
            }
            const weight = Math.sqrt(n / top);
            stamp(ctx, colors.heat, sx, sy, radius, 0.28 + 0.5 * weight);
            const age = kt === null ? Infinity : edge - kt;
            if (scene.playing && age >= 0 && age < 45) {
                const pulse = ((now / 700) + kt) % 1;
                ctx.strokeStyle = colors.accent;
                ctx.globalAlpha = (1 - pulse) * (1 - age / 45);
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.arc(sx, sy, radius * (0.6 + pulse * 1.4), 0, Math.PI * 2);
                ctx.stroke();
                ctx.globalAlpha = 1;
                stamp(ctx, colors.heat, sx, sy, radius * 1.3, 0.9);
            }
        }
    }
    if (layers.route && route.length > 1) {
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        for (let i = 1; i < route.length; i++) {
            if (route[i - 1].t === null || route[i].t === null) {
                continue;
            }
            const [ax, ay] = point(route[i - 1].x, route[i - 1].y);
            const [bx, by] = point(route[i].x, route[i].y);
            const done = route[i].t <= t * 1000;
            ctx.strokeStyle = done ? colors.route : colors.ahead;
            ctx.setLineDash(done ? [] : [6, 7]);
            ctx.beginPath();
            ctx.moveTo(ax, ay);
            ctx.lineTo(bx, by);
            ctx.stroke();
        }
        ctx.setLineDash([]);
    }
    if (layers.wipes) {
        ctx.strokeStyle = colors.wipe;
        ctx.lineWidth = 2.5;
        for (const wipe of wipes) {
            if (wipe.t !== null && wipe.t > t * 1000) {
                continue;
            }
            const [sx, sy] = point(wipe.x, wipe.y);
            ctx.beginPath();
            ctx.moveTo(sx - 6, sy - 6);
            ctx.lineTo(sx + 6, sy + 6);
            ctx.moveTo(sx + 6, sy - 6);
            ctx.lineTo(sx - 6, sy + 6);
            ctx.stroke();
        }
    }
    if (beacon) {
        const [sx, sy] = toScreen(view, beacon[0], beacon[1]);
        stamp(ctx, colors.beacon, sx, sy, 16 + 3 * Math.sin(now / 240), 0.95);
        ctx.fillStyle = colors.fg;
        ctx.beginPath();
        ctx.arc(sx, sy, 3.5, 0, Math.PI * 2);
        ctx.fill();
    }
};

export const drawPlot = (canvas, points, cell, color) => {
    const { ctx, width, height } = fit(canvas);
    if (points.length === 0 || width === 0) {
        return;
    }
    const heat = sprite(color);
    const east = points.map((point) => point[1]);
    const south = points.map((point) => point[2]);
    const [west, far, north, near] = [Math.min(...east), Math.max(...east), Math.min(...south), Math.max(...south)];
    const margin = 28;
    const span = Math.max(far - west, near - north, cell / 10);
    const scale = (Math.min(width, height) - 2 * margin) / span;
    const left = (width - (far - west) * scale) / 2;
    const above = (height - (near - north) * scale) / 2;
    const top = Math.max(1, ...points.map((point) => point[3]));
    for (const [, x, y, n] of points) {
        stamp(ctx, heat, left + (x - west) * scale, above + (y - north) * scale, Math.max(5, (cell / 10) * scale * 0.7), 0.3 + 0.6 * Math.sqrt(n / top));
    }
    const bar = Math.max(10, 10 ** Math.floor(Math.log10(span / 3)));
    ctx.strokeStyle = ctx.fillStyle = getComputedStyle(canvas).getPropertyValue('--muted') || '#8a8a93';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(margin, height - margin / 2);
    ctx.lineTo(margin + bar * scale, height - margin / 2);
    ctx.stroke();
    ctx.font = '11px sans-serif';
    ctx.fillText(`${bar} yards`, margin, height - margin / 2 - 6);
};

import { routeArt } from './sc/route-art.js';

const WORLD_FRAME = [0.04, 0.06, 0.96, 0.94];
const WORLD_TRAILS = [
    [[0.22, 0.25], [0.24, 0.36], [0.25, 0.48], [0.23, 0.59], [0.26, 0.72]],
    [[0.18, 0.38], [0.22, 0.44], [0.28, 0.49], [0.3, 0.56]],
    [[0.16, 0.58], [0.2, 0.64], [0.24, 0.68], [0.27, 0.78]],
    [[0.75, 0.24], [0.73, 0.34], [0.78, 0.44], [0.76, 0.54], [0.74, 0.66], [0.73, 0.8]],
    [[0.71, 0.62], [0.74, 0.65], [0.78, 0.64], [0.8, 0.7]],
    [[0.72, 0.27], [0.79, 0.26], [0.82, 0.33], [0.79, 0.4]],
];
const WORLD_SPOTS = [
    [0.25, 0.51, 1.0], [0.29, 0.47, 0.85], [0.2, 0.4, 0.75], [0.27, 0.74, 0.8],
    [0.19, 0.63, 0.7], [0.24, 0.31, 0.65], [0.73, 0.64, 1.0], [0.7, 0.68, 0.85],
    [0.75, 0.51, 0.9], [0.72, 0.26, 0.8], [0.79, 0.26, 0.75], [0.73, 0.78, 0.85],
    [0.78, 0.37, 0.7], [0.77, 0.58, 0.75],
];

export function resizeCanvas(canvas) {
    const ratio = window.devicePixelRatio || 1;
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    canvas.width = Math.max(1, Math.round(width * ratio));
    canvas.height = Math.max(1, Math.round(height * ratio));
    const context = canvas.getContext('2d');
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    return { context, width, height };
}

export function paintArt(layer, art) {
    const width = layer.clientWidth || 600;
    const height = layer.clientHeight || 400;
    layer.setAttribute('viewBox', `0 0 ${width} ${height}`);
    routeArt(layer, art, { left: 0, top: 0, w: width, h: height }, { w: width, h: height }).catch(() => {});
}

function drawLayer(state, layer) {
    const { context, width, height } = state;
    context.clearRect(0, 0, width, height);
    if (layer === 'trails') {
        context.lineCap = 'round';
        context.lineJoin = 'round';
        for (const route of WORLD_TRAILS) {
            context.beginPath();
            route.forEach(([x, y], index) => {
                if (index === 0) context.moveTo(x * width, y * height);
                else context.lineTo(x * width, y * height);
            });
            context.strokeStyle = 'rgba(255,45,85,0.85)';
            context.lineWidth = 2.2;
            context.stroke();
        }
        context.setLineDash([6, 5]);
        context.beginPath();
        context.moveTo(0.28 * width, 0.53 * height);
        context.quadraticCurveTo(0.5 * width, 0.66 * height, 0.72 * width, 0.81 * height);
        context.strokeStyle = 'rgba(255,107,142,0.7)';
        context.lineWidth = 1.6;
        context.stroke();
        context.setLineDash([]);
        return;
    }
    const baseColor = layer === 'deaths' ? '255,45,85' : '47,158,196';
    for (const [x, y, weight] of WORLD_SPOTS) {
        const px = x * width;
        const py = y * height;
        const radius = (layer === 'deaths' ? 28 : 34) * weight;
        const glow = context.createRadialGradient(px, py, 0, px, py, radius);
        glow.addColorStop(0, `rgba(${baseColor},${layer === 'deaths' ? 0.78 : 0.65})`);
        glow.addColorStop(0.5, `rgba(${baseColor},${layer === 'deaths' ? 0.34 : 0.28})`);
        glow.addColorStop(1, `rgba(${baseColor},0)`);
        context.fillStyle = glow;
        context.beginPath();
        context.arc(px, py, radius, 0, Math.PI * 2);
        context.fill();
    }
}

export function world(root) {
    const layer = root.querySelector('[data-lp-world-art]');
    const canvas = root.querySelector('[data-lp-world-canvas]');
    const buttons = [...root.querySelectorAll('[data-lp-layer]')];
    if (!canvas) return;
    let current = 'trails';
    let sized = 0;
    let state = resizeCanvas(canvas);
    const redraw = () => {
        if (layer) paintArt(layer, { frame: WORLD_FRAME });
        state = resizeCanvas(canvas);
        drawLayer(state, current);
    };
    for (const button of buttons) {
        button.addEventListener('click', () => {
            current = button.dataset.lpLayer;
            for (const other of buttons) {
                other.classList.toggle('on', other === button);
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            }
            drawLayer(state, current);
        });
    }
    new ResizeObserver(() => {
        const width = canvas.clientWidth;
        if (width === sized) return;
        sized = width;
        redraw();
    }).observe(canvas);
    redraw();
}

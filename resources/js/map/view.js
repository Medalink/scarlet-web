// The camera: which part of the world the canvas shows. The world is the stitched Azeroth of docs/DESIGN.md, Maps:
// a point is u, v from 0 to 1 across and down, over `world.width` x `world.height` world units (1002 x 668), and the
// camera is a centre in world units and a scale in CSS px per world unit.

export const TILE = 256;

// The most the art is magnified past its own pixels (16 px per world unit at the top zoom): twice, in device px.
const MAX_DEVICE_PX_PER_UNIT = 32;

export class View {
    constructor(world) {
        this.W = world.width;
        this.H = world.height;
        this.width = 1;
        this.height = 1;
        this.dpr = 1;
        this.cx = this.W / 2;
        this.cy = this.H / 2;
        this.s = 1;
        this.maxDevicePx = MAX_DEVICE_PX_PER_UNIT;
    }

    setWorld(world) {
        this.W = world.width;
        this.H = world.height;
    }

    resize(width, height, dpr) {
        this.width = Math.max(1, width);
        this.height = Math.max(1, height);
        this.dpr = dpr;
        this.clamp();
    }

    get fitScale() {
        return Math.min(this.width / this.W, this.height / this.H);
    }

    get minScale() {
        return this.fitScale * 0.9;
    }

    get maxScale() {
        return this.maxDevicePx / this.dpr;
    }

    /** Sets the most device px per world unit the camera may show (the default without an argument) and holds the scale to it. */
    setLimit(devicePx = MAX_DEVICE_PX_PER_UNIT) {
        if (devicePx !== this.maxDevicePx) {
            this.maxDevicePx = devicePx;
            this.clamp();
        }
    }

    clamp() {
        this.s = Math.min(this.maxScale, Math.max(this.minScale, this.s));
        this.cx = Math.min(this.W, Math.max(0, this.cx));
        this.cy = Math.min(this.H, Math.max(0, this.cy));
    }

    toScreen(u, v) {
        return [(u * this.W - this.cx) * this.s + this.width / 2, (v * this.H - this.cy) * this.s + this.height / 2];
    }

    toWorld(x, y) {
        return [((x - this.width / 2) / this.s + this.cx) / this.W, ((y - this.height / 2) / this.s + this.cy) / this.H];
    }

    // The world rectangle in view, as u0, v0, u1, v1.
    bounds() {
        const [u0, v0] = this.toWorld(0, 0);
        const [u1, v1] = this.toWorld(this.width, this.height);
        return { u0, v0, u1, v1 };
    }

    panBy(dx, dy) {
        this.cx -= dx / this.s;
        this.cy -= dy / this.s;
        this.clamp();
    }

    /** Put the world point (u, v) under screen (x, y), as far as the world's edge allows. */
    anchor(u, v, x, y) {
        this.cx = u * this.W - (x - this.width / 2) / this.s;
        this.cy = v * this.H - (y - this.height / 2) / this.s;
        this.clamp();
    }

    // Zoom by `factor`, keeping the world point under screen (x, y) where it is.
    zoomAt(factor, x, y) {
        const [u, v] = this.toWorld(x, y);
        this.s *= factor;
        this.s = Math.min(this.maxScale, Math.max(this.minScale, this.s));
        this.anchor(u, v, x, y);
    }

    // The camera that shows a rectangle of the world, with `padding` of its size around it.
    framing({ u0, v0, u1, v1 }, padding = 0.08) {
        const w = (u1 - u0) * this.W * (1 + padding * 2);
        const h = (v1 - v0) * this.H * (1 + padding * 2);
        const s = Math.min(this.maxScale, Math.max(this.minScale, Math.min(this.width / w, this.height / h)));
        return { cx: ((u0 + u1) / 2) * this.W, cy: ((v0 + v1) / 2) * this.H, s };
    }

    worldFraming() {
        return { cx: this.W / 2, cy: this.H / 2, s: this.fitScale };
    }

    // The tile zoom to draw at: the coarsest level whose pixels are not magnified much, within the manifest's range.
    // Level z has 2^(z - 2) px per world unit (16 at z 6).
    level(minZoom, maxZoom, pxPerUnitAtTop) {
        return Math.min(maxZoom, Math.max(minZoom, Math.ceil(this.levelWanted(maxZoom, pxPerUnitAtTop))));
    }

    /** The tile zoom the scale asks for, as a fraction: `level` is this rounded up. */
    levelWanted(maxZoom, pxPerUnitAtTop) {
        return Math.log2((this.s * this.dpr) / pxPerUnitAtTop) + maxZoom - 0.3;
    }
}

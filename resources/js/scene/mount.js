import * as THREE from 'three';
import { EffectComposer } from 'three/addons/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/addons/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/addons/postprocessing/UnrealBloomPass.js';
import { Emitter } from './emitter.js';
import { mulberry } from './math.js';
import { buildModel, loadTextures } from './model.js';
import { camp } from './settings/camp.js';
import { ground } from './settings/ground.js';
import { water } from './settings/water.js';

const SHEET = 0x141416;
const SETTINGS = { water, ground, camp };
const SHADOWS = { plain: THREE.PCFShadowMap };
const WIDE = 820;
const FLAT = 0.25;
const ADDITIVE_FROM = 3;
const MAX_PIXEL_RATIO = 2;

function standingCloud(model) {
    const collect = (keep) => {
        const found = [];
        model.traverse((mesh) => {
            if (mesh.isMesh && keep(mesh)) found.push(mesh);
        });
        return found;
    };
    let meshes = collect((mesh) => !mesh.userData.billboard && mesh.userData.blend < ADDITIVE_FROM);
    if (meshes.length === 0) meshes = collect(() => true);
    const cloud = new Float32Array(meshes.reduce((sum, mesh) => sum + mesh.geometry.attributes.position.array.length, 0));
    let at = 0;
    for (const mesh of meshes) {
        const array = mesh.geometry.attributes.position.array;
        for (let i = 0; i < array.length; i += 3) {
            cloud[at + i] = array[i] + mesh.position.x;
            cloud[at + i + 1] = array[i + 1] + mesh.position.y;
            cloud[at + i + 2] = array[i + 2] + mesh.position.z;
        }
        at += array.length;
    }
    const low = [Infinity, Infinity, Infinity], high = [-Infinity, -Infinity, -Infinity];
    for (let i = 0; i < cloud.length; i++) {
        low[i % 3] = Math.min(low[i % 3], cloud[i]);
        high[i % 3] = Math.max(high[i % 3], cloud[i]);
    }
    const flat = high[2] - low[2] < Math.max(high[0] - low[0], high[1] - low[1]) * FLAT;
    return cloud.length === 0 || flat ? null : cloud;
}

/**
 * Draws one scene of the game's own models into `stage` and returns its handle. `data` is the art tool's output
 * (`models` by key, `tex` as `{ file id: url }`); `spec` is a file of resources/js/scene/scenes.
 *
 * `spec.props[]` is `{ key, model, at: [across, away], on, lift, turn, tilt, scale, emit, bob, anchor }`: `at` is where
 * the prop stands in the opening view, `emit` tunes each of the model's emitters by index (or `all`; `order` sets its
 * render order), `bob` floats it and lets a bite duck it under, `anchor` is the point a callout stands on. `spec.setting`
 * names what the page draws itself (resources/js/scene/settings) and carries its configuration. A setting is
 * `{ lift(point), step(clock, eye, ripple, { camera, dt }), attach?(placed), warm?(dt) }`: `attach` gets the placed props
 * by key as `{ holder, def }` once, and `warm` runs with each step of the warm-up.
 *
 * `opts`: `still`, `offset(width)`, `onFrame(points, stageW, solids)` for the callouts, `onLost()` when the browser takes the
 * context. `points` are the anchors on the screen, `{ key, x, y, shown }`, and `solids` the screen rectangles of the props
 * that stand up from the ground, `{ key, left, top, right, bottom }` (a flat prop such as a circle on the ground is not one).
 * Both arrays and their objects are the same ones on every frame, rewritten in place: a caller that keeps one copies it.
 */
export async function mountScene(stage, data, spec, opts = {}) {
    const still = opts.still ?? matchMedia('(prefers-reduced-motion: reduce)').matches;
    const rand = mulberry(11);
    const tex = await loadTextures(data.tex);
    const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(devicePixelRatio || 1, MAX_PIXEL_RATIO));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = SHADOWS[spec.look.shadow];
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.15;
    stage.append(renderer.domElement);
    try {
        return assemble(stage, data, spec, opts, { renderer, tex, still, rand });
    } catch (error) {
        renderer.dispose();
        renderer.forceContextLoss();
        throw error;
    }
}

function assemble(stage, data, spec, opts, { renderer, tex, still, rand }) {
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(SHEET);
    scene.fog = new THREE.Fog(SHEET, ...spec.look.fog);
    const camera = new THREE.PerspectiveCamera(30, 2, 0.1, spec.look.far);
    const world = new THREE.Group();
    world.rotation.x = -Math.PI / 2;
    scene.add(world);

    const composer = new EffectComposer(renderer);
    composer.addPass(new RenderPass(scene, camera));
    const [strength, radius, threshold] = spec.look.bloom;
    const bloom = new UnrealBloomPass(new THREE.Vector2(1, 1), strength, radius, threshold);
    composer.addPass(bloom);

    const yaw0 = spec.view.yaw;
    const spot = ([across, away]) => ({ x: Math.cos(yaw0) * across - Math.sin(yaw0) * away, z: -Math.sin(yaw0) * across - Math.cos(yaw0) * away });
    const setting = SETTINGS[spec.setting.name](spec.setting, { scene, rand, spot, sheet: SHEET, bloom });

    const emitters = [], anchors = [], bobbers = [], solids = [], placed = {};
    for (const p of spec.props) {
        const def = data.models[p.model];
        const at = spot(p.at);
        const lift = setting.lift({ on: p.on, x: at.x, z: at.z }) + (p.lift ?? 0);
        const holder = new THREE.Group();
        holder.position.set(at.x, -at.z, lift);
        holder.rotation.z = (p.turn ?? 0) + yaw0;
        if (p.tilt) holder.rotation.y = p.tilt;
        holder.scale.setScalar(p.scale ?? 1);
        const built = buildModel(def, tex);
        const standing = standingCloud(built);
        if (standing) solids.push({ key: p.key, holder, cloud: standing });
        holder.add(built);
        world.add(holder);
        placed[p.key] = { holder, def };
        const mine = [];
        if (p.emit) def.particles.forEach((e, i) => {
            const o = p.emit[i] ?? p.emit.all;
            if (!o) return;
            const em = new Emitter(e, tex[def.textures[e.textures[0]].fdid], def.globalLoops[0], rand, o);
            em.mesh.position.fromArray(def.bones[e.bone]?.pivot ?? e.position);
            em.mesh.position.z += o.lift ?? 0;
            em.mesh.renderOrder = o.order ?? (e.position[2] < -0.5 ? 0 : 2);
            holder.add(em.mesh);
            emitters.push(em);
            mine.push(em);
        });
        if (p.bob) bobbers.push({ holder, base: lift, at, emit: mine, next: 4 + rand() * 3, dip: 0, now: false });
        if (p.anchor) anchors.push({ key: p.key, at: new THREE.Vector3(at.x + (p.anchor[0] ?? 0), lift + p.anchor[1], at.z + (p.anchor[2] ?? 0)) });
    }
    setting.attach?.(placed);

    let redraw = () => {};
    let stageW = 0, stageH = 0;
    const offset = opts.offset ?? ((width) => (width > WIDE ? spec.view.offset.wide : spec.view.offset.narrow));
    const view = { yaw: yaw0, turned: 0, pitch: spec.view.pitch, dist: spec.view.dist, shift: 0, target: new THREE.Vector3(), drag: null };
    const size = () => {
        const w = stage.clientWidth, h = stage.clientHeight;
        if (w <= 0 || h <= 0) return;
        stageW = w;
        stageH = h;
        renderer.setSize(w, h, false);
        composer.setSize(w, h);
        camera.aspect = w / h;
        view.dist = spec.view.dist * Math.max(1, 1.28 / camera.aspect);
        const half = Math.tan(THREE.MathUtils.degToRad(camera.fov / 2)) * view.dist * camera.aspect;
        view.shift = offset(w) * half;
        camera.updateProjectionMatrix();
        redraw();
    };
    new ResizeObserver(size).observe(stage);
    size();

    const el = renderer.domElement;
    el.style.touchAction = 'pan-y';
    el.addEventListener('pointerdown', (e) => { view.drag = { x: e.clientX, turned: view.turned }; el.setPointerCapture(e.pointerId); });
    el.addEventListener('pointermove', (e) => { if (view.drag) { view.turned = view.drag.turned - (e.clientX - view.drag.x) * 0.006; redraw(); } });
    for (const end of ['pointerup', 'pointercancel']) el.addEventListener(end, () => { view.drag = null; });

    const projected = new THREE.Vector3();
    const clip = new THREE.Matrix4();
    const points = anchors.map((a) => ({ key: a.key, x: 0, y: 0, shown: false }));
    const rects = solids.map((solid) => ({ key: solid.key, left: 0, top: 0, right: 0, bottom: 0 }));
    const inView = [];
    const screenRect = (solid, rect) => {
        const { holder, cloud } = solid;
        clip.multiplyMatrices(camera.projectionMatrix, camera.matrixWorldInverse).multiply(holder.matrixWorld);
        const e = clip.elements;
        let left = Infinity, top = Infinity, right = -Infinity, bottom = -Infinity;
        for (let i = 0; i < cloud.length; i += 3) {
            const x = cloud[i], y = cloud[i + 1], z = cloud[i + 2];
            const w = e[3] * x + e[7] * y + e[11] * z + e[15];
            if (w <= 0) continue;
            const px = ((e[0] * x + e[4] * y + e[8] * z + e[12]) / w * 0.5 + 0.5) * stageW;
            const py = (0.5 - (e[1] * x + e[5] * y + e[9] * z + e[13]) / w * 0.5) * stageH;
            if (px < left) left = px;
            if (px > right) right = px;
            if (py < top) top = py;
            if (py > bottom) bottom = py;
        }
        if (left === Infinity) return false;
        rect.left = left;
        rect.top = top;
        rect.right = right;
        rect.bottom = bottom;
        return true;
    };
    let visible = true, running = false, lost = false, last = performance.now(), clock = 0;

    const splash = { x: 0, z: 0, strength: 0 };
    const tick = (dt) => {
        clock += dt;
        let rippling = false;
        for (const b of bobbers) {
            b.next -= dt;
            if (b.next <= 0 || b.now) {
                b.now = false;
                b.next = 7 + rand() * 5;
                b.dip = 1;
                for (const e of b.emit) if (!e.def.rate.v.length) e.burst(e.flat ? 3 : 26);
            }
            b.dip = Math.max(0, b.dip - dt * 1.6);
            const duck = Math.sin(Math.min(1, b.dip) * Math.PI) * 0.16;
            b.holder.position.z = b.base + Math.sin(clock * 2.1) * 0.022 + Math.sin(clock * 3.4) * 0.01 - duck;
            b.holder.rotation.x = Math.sin(clock * 1.3) * 0.07 + b.dip * 0.25;
            b.holder.rotation.y = Math.sin(clock * 1.7 + 1) * 0.06;
            splash.x = b.at.x;
            splash.z = b.at.z;
            splash.strength = 0.35 + b.dip * 2.2;
            rippling = true;
        }
        for (const e of emitters) e.step(dt, clock);
        return rippling ? splash : null;
    };

    const shot = { camera, dt: 0 };
    const draw = (dt) => {
        const ripple = tick(dt);
        view.yaw = yaw0 + view.turned + (still ? 0 : Math.sin(clock * 0.11) * spec.view.sway);
        view.target.set(-Math.cos(view.yaw) * view.shift, spec.view.targetY, Math.sin(view.yaw) * view.shift);
        camera.position.set(view.target.x + Math.sin(view.yaw) * Math.cos(view.pitch) * view.dist, view.target.y + Math.sin(view.pitch) * view.dist, view.target.z + Math.cos(view.yaw) * Math.cos(view.pitch) * view.dist);
        camera.lookAt(view.target);
        camera.updateMatrixWorld();
        shot.dt = dt;
        setting.step(clock, camera.position, ripple, shot);
        composer.render();

        if (opts.onFrame && stageW > 0 && stageH > 0) {
            for (let i = 0; i < anchors.length; i++) {
                projected.copy(anchors[i].at).project(camera);
                const point = points[i];
                point.x = (projected.x * 0.5 + 0.5) * stageW;
                point.y = (-projected.y * 0.5 + 0.5) * stageH;
                point.shown = projected.z < 1;
            }
            inView.length = 0;
            for (let i = 0; i < solids.length; i++) {
                if (screenRect(solids[i], rects[i])) inView.push(rects[i]);
            }
            opts.onFrame(points, stageW, inView);
        }
    };
    const frame = (now) => {
        if (!visible || document.hidden) { running = false; return; }
        const dt = Math.min(0.05, (now - last) / 1000);
        last = now;
        draw(dt);
        requestAnimationFrame(frame);
    };
    const start = () => {
        if (lost || still || running || !visible || document.hidden) return;
        running = true;
        last = performance.now();
        requestAnimationFrame(frame);
    };
    new IntersectionObserver(([e]) => { visible = e.isIntersecting; start(); }).observe(stage);
    document.addEventListener('visibilitychange', start);
    el.addEventListener('webglcontextlost', () => { lost = true; running = false; opts.onLost?.(); });
    redraw = () => { if (still) draw(0); };

    for (let i = 0; i < spec.warmup; i++) {
        tick(1 / 30);
        setting.warm?.(1 / 30);
    }
    if (still) draw(0); else start();
    return { scene, camera, renderer, view, bite: () => bobbers.forEach((b) => { b.now = true; }) };
}

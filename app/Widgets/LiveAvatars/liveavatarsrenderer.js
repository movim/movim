import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { VRMLoaderPlugin, VRMUtils } from '@pixiv/three-vrm';

/**
 * Render the Live Avatars, the 3D management part was written assisted using a LLM model
 * but is containerized to this file
 */

// Load the scene

const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(28, 0.5, 0.05, 20);
const sun = new THREE.DirectionalLight(0xffffff, Math.PI);
sun.position.set(0.7, 1, 1.3);
scene.add(sun, new THREE.AmbientLight(0xffffff, 0.35));

const loader = new GLTFLoader();
loader.register((parser) => new VRMLoaderPlugin(parser));

const HEAD_FOLLOW = { yaw: 0.4, pitch: 0.18 }; // how far the head turns towards the pointer
const LOOK_GAIN = 2; // with two avatars, sideways: an avatar looks fully towards the mouse when it is 1 / LOOK_GAIN of the canvas width away
const FOCUSED = { label: 'typing', mix: { angry: 0.15, blink: 0.25 }, eyes: [0, -0.8], head: [0, -1] };

// The emoji to show, as sent by emojiToVRM():
// { label: 'stressed', mix: { sad: 0.5, blink: 0.7 }, mouth: { aa: 0.3 }, eyes: [0, -1], head: [0, -0.5], hold: 1200 }
//   mix    face expressions (happy angry sad relaxed surprised blink blinkLeft blinkRight), weights from 0 to 1
//   mouth  mouth shapes (aa ih ou ee oh), weights from 0 to 1
//   eyes   [x, y] from -1 to 1 (right, up): where the eyes look. null follows the pointer.
//   head   [yaw, pitch] from -1 to 1 (right, up): where the head turns. null follows the pointer.
//   hold   ms before going back to neutral. 0 or missing keeps it until the next one.
// Every key is optional.
function normalize(choice) {
    const c = choice ?? {};
    return {
        label: c.label ?? '',
        weights: { ...c.mix, ...c.mouth },
        eyes: c.eyes ?? null,
        head: c.head ?? null,
        hold: c.hold ?? 0,
    };
}

const pointer = { clientX: null, clientY: null }; // where the mouse is, in window pixels (null until it first moves)

// ---- The two avatars. Slot 0 is the left half of the canvas, slot 1 the right half. ----------
function makeAvatar(slot, firstBlink) {
    return {
        slot,
        vrm: null,
        loadId: 0,                          // changes when cleared, so a load that finishes late is dropped
        names: [],                          // every expression the model has
        forward: 1,                         // +1 or -1: which way this model's bones turn to tilt forward
        face: { x: 0, y: 1.4, z: 0 },       // where the head is, in the model's own space
        frameHeight: 0.6,                   // head-to-chest height of the model, used to scale it
        choice: normalize(null),            // what to show
        holdTimer: 0,
        shown: { weights: {}, head: { x: 0, y: 0 }, eyes: { x: 0, y: 0 } },   // what is on screen right now
        blink: { wait: firstBlink, age: -1, value: 0 },
        lookTarget: new THREE.Object3D(),
    };
}
const avatars = [makeAvatar(0, 1.5), makeAvatar(1, 2.7)];
avatars.forEach((a) => scene.add(a.lookTarget));

let els = {};
let renderer;
let observer;       // watches the size of the stage
let ticking = false;

// Every avatar is scaled so that its head-to-chest frame is this tall, and its head is put at the
// middle of its half of the canvas. That way two avatars of different sizes look equally big.
const FRAME_HEIGHT = 0.6;
const SLOT_WIDTH = FRAME_HEIGHT * 0.95;
let count = 1; // how many avatars are shown: one stands in the middle, two share the canvas
// With two avatars, the left half is centred at -SLOT_WIDTH / 2 and the right half at +SLOT_WIDTH / 2
const slotX = (a) => (count === 1 ? 0 : (a.slot - 0.5) * SLOT_WIDTH);

function layout() {
    for (const a of avatars) {
        if (!a.vrm) continue;
        const s = FRAME_HEIGHT / a.frameHeight;
        a.vrm.scene.scale.setScalar(s);
        a.vrm.scene.position.set(slotX(a) - a.face.x * s, -a.face.y * s, -a.face.z * s); // the head ends up at (slotX, 0, 0)
    }
}

function frameCamera() {
    const half = Math.tan(THREE.MathUtils.degToRad(camera.fov / 2));
    const dist = Math.max((FRAME_HEIGHT / 2) / half, (count * SLOT_WIDTH / 2) / (half * camera.aspect)); // every avatar must fit
    camera.position.set(0, 0, dist);
    camera.lookAt(0, 0, 0);
}

function resize() {
    const w = els.stage.clientWidth, h = els.stage.clientHeight;
    if (!w || !h) return;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    frameCamera();
}

// The main loop

const ease = (dt, rate) => 1 - Math.exp(-dt * rate);
const clock = new THREE.Clock();

const clamp = THREE.MathUtils.clamp;
const finite = (v) => (Number.isFinite(v) ? v : 0); // one NaN in an eased value would stay there for good, and hide the head
const headPoint = new THREE.Vector3();

function pointerFrom(a, mouse) {
    headPoint.set(slotX(a), 0, 0).project(camera);
    const gain = count === 1 ? 1 : LOOK_GAIN;
    return [clamp((mouse.x - headPoint.x) * gain, -1, 1), clamp(mouse.y - headPoint.y, -1, 1)];
}

function updateAvatar(a, dt, t, mouse) {
    const { vrm, shown, blink } = a;

    // Blinking now and then
    if (blink.age >= 0) { blink.age += dt; if (blink.age > 0.12) { blink.value = 0; blink.age = -1; blink.wait = 2 + Math.random() * 3.5; } }
    else if ((blink.wait -= dt) <= 0) { blink.value = 1; blink.age = 0; }

    // Expressions
    const { weights, eyes, head } = a.choice;
    for (const n of a.names) {
        if (n.startsWith('look')) continue; // eye direction is left to the model's own eye tracking
        const goal = finite(n === 'blink' ? Math.max(weights[n] ?? 0, blink.value) : weights[n] ?? 0);
        const now = finite(shown.weights[n] ?? 0);
        shown.weights[n] = now + (goal - now) * ease(dt, n.startsWith('blink') ? 40 : 12);
        vrm.expressionManager.setValue(n, shown.weights[n]);
    }

    // The expression can place the head and the eyes; otherwise they follow the pointer
    const towardsMouse = pointerFrom(a, mouse);
    const [headX, headY] = (head ?? towardsMouse).map(finite);
    const [eyesX, eyesY] = (eyes ?? towardsMouse).map(finite);
    shown.head.x = finite(shown.head.x) + (headX - finite(shown.head.x)) * ease(dt, 5);
    shown.head.y = finite(shown.head.y) + (headY - finite(shown.head.y)) * ease(dt, 5);
    shown.eyes.x = finite(shown.eyes.x) + (eyesX - finite(shown.eyes.x)) * ease(dt, 12);
    shown.eyes.y = finite(shown.eyes.y) + (eyesY - finite(shown.eyes.y)) * ease(dt, 12);

    // Body and head: a slow sway (out of step between the two avatars), and the head turns to where the expression says
    const bone = (n) => vrm.humanoid.getNormalizedBoneNode(n);
    bone('spine').rotation.x = Math.sin(t * 1.6 + a.slot * 2) * 0.012;
    bone('head').rotation.y = Math.sin(t * 0.5 + a.slot * 2) * 0.04 + shown.head.x * HEAD_FOLLOW.yaw;
    bone('head').rotation.x = -a.forward * shown.head.y * HEAD_FOLLOW.pitch;

    // Eyes (the head is at (slotX, 0, 0))
    a.lookTarget.position.set(slotX(a) + shown.eyes.x * 0.9, shown.eyes.y * 0.5, 1.2);
    if (vrm.lookAt) vrm.lookAt.target = a.lookTarget;

    vrm.update(dt);
}

function tick() {
    requestAnimationFrame(tick);
    const dt = Math.min(clock.getDelta(), 0.05), t = clock.elapsedTime;

    // The mouse on the canvas, -1 to 1 on each axis (it can be outside, when the mouse is outside the canvas)
    const rect = els.canvas.getBoundingClientRect();
    const mouse = pointer.clientX === null || !rect.width || !rect.height ? { x: 0, y: 0 } : { // no size: the canvas is hidden or gone
        x: ((pointer.clientX - rect.left) / rect.width) * 2 - 1,
        y: -(((pointer.clientY - rect.top) / rect.height) * 2 - 1),
    };
    camera.updateMatrixWorld();
    for (const a of avatars) if (a.vrm) updateAvatar(a, dt, t, mouse);
    renderer.render(scene, camera);
}

// Init

let currentInit = 0; // changes on every init() and clearScene(), so an init that was overtaken stops

export async function init(source, source2) {
    els = {
        stage: document.getElementById('stage'),
        canvas: document.getElementById('view')
    };

    count = source2 ? 2 : 1;

    // The page may have drawn a new stage and canvas since last time: a renderer only draws on the canvas it was made for
    if (renderer?.domElement !== els.canvas) {
        if (renderer) {
            observer.disconnect();
            renderer.dispose();
            renderer.forceContextLoss();
        }
        renderer = new THREE.WebGLRenderer({ canvas: els.canvas, antialias: true, alpha: true });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        observer = new ResizeObserver(resize);
        observer.observe(els.stage);
    }
    if (!ticking) { ticking = true; tick(); }
    resize(); // frames the camera for this number of avatars

    clearScene();
    const thisInit = currentInit;
    // One after the other, and the first one goes first: the layout already makes room for the second
    await loadSource(source, avatars[0]);
    if (thisInit !== currentInit) return;
    if (source2) await loadSource(source2, avatars[1]);
    if (thisInit !== currentInit) return;

    // If one of them could not be loaded, do not leave a gap
    const loaded = avatars.filter((a) => a.vrm).length;
    if (loaded && loaded < count) {
        count = loaded;
        layout();
        frameCamera();
    }
}

export function typing(isTyping, who = 0) {
    const a = avatars[who];
    if (!a) return;
    if (isTyping) chooseExpression(FOCUSED, who);
    else if (a.choice.label === FOCUSED.label) chooseExpression(null, who); // an emoji shown meanwhile stays
}

export function chooseExpression(choice, who = 0) {
    const a = avatars[who];
    if (!a) return;
    clearTimeout(a.holdTimer);
    a.choice = normalize(choice);
    if (a.choice.hold) a.holdTimer = setTimeout(() => chooseExpression(null, who), a.choice.hold);
}

// Some small animations to make it look more natural

addEventListener('pointermove', (e) => {
    pointer.clientX = e.clientX;
    pointer.clientY = e.clientY;
});

function clearAvatar(a) {
    a.loadId++;
    clearTimeout(a.holdTimer);
    a.choice = normalize(null);
    a.shown = { weights: {}, head: { x: 0, y: 0 }, eyes: { x: 0, y: 0 } }; // start from a neutral pose with the next model
    if (!a.vrm) return;
    scene.remove(a.vrm.scene);
    VRMUtils.deepDispose(a.vrm.scene);
    a.vrm = null;
}

export function clearScene() {
    currentInit++;
    avatars.forEach(clearAvatar);
}

// Frames the head and chest.
function frameHead(a) {
    const bone = (n) => a.vrm.humanoid.getNormalizedBoneNode(n);
    a.vrm.scene.updateMatrixWorld(true);
    const head = bone('head').getWorldPosition(new THREE.Vector3());
    const hips = bone('hips').getWorldPosition(new THREE.Vector3());
    const torso = head.y - hips.y;
    a.frameHeight = 1.1 * torso;
    a.face = { x: head.x, y: head.y, z: head.z };
}

// Lowers the arms from the T pose. The arm points along +X or -X depending on the model,
// so the direction is read from the rest pose.
function lowerArms(a) {
    const dirs = {};
    for (const side of ['left', 'right']) {
        const upper = a.vrm.humanoid.getNormalizedBoneNode(side + 'UpperArm');
        const lower = a.vrm.humanoid.getNormalizedBoneNode(side + 'LowerArm');
        if (!upper || !lower) continue;
        const down = Math.atan2(-lower.position.y, Math.abs(lower.position.x)); // angle below horizontal
        dirs[side] = lower.position.x >= 0 ? 1 : -1;
        upper.rotation.z = -dirs[side] * Math.max(0, 1.2 - down);
    }
    // The left arm points to +X when the model faces +Z, so this tells which way is forward.
    a.forward = dirs.left ?? (dirs.right ? -dirs.right : 1);
}

// Reading a model swaps a browser function for a moment, so two reads must not overlap
const nativeCreateImageBitmap = window.createImageBitmap;
let parsing = Promise.resolve();
function parseModel(buffer) {
    const run = parsing.then(async () => {
        // Textures are decoded through <img> rather than fetch(blob:), which a locked-down page may refuse.
        window.createImageBitmap = undefined;
        try { return await loader.parseAsync(buffer, ''); }
        finally { window.createImageBitmap = nativeCreateImageBitmap; }
    });
    parsing = run.catch(() => {});
    return run;
}

// A source is a URL, or a File / Blob picked on the user's computer
async function loadSource(source, a) {
    const loadId = ++a.loadId;
    const isUrl = typeof source === 'string';
    const name = isUrl ? source : source?.name || 'file';
    try {
        let buffer;
        if (isUrl) {
            const res = await fetch(source);
            if (!res.ok) throw new Error(`Download failed: ${res.status}`);
            buffer = await res.arrayBuffer();
        } else {
            if (source.name && !/\.(vrm|glb)$/i.test(source.name)) {
                Toast.send('That file is not a .vrm. Choose a VRM avatar.');
                return;
            }
            buffer = await source.arrayBuffer();
        }

        const gltf = await parseModel(buffer);
        if (!gltf.userData.vrm) throw new Error('this file has no VRM data');

        if (a.loadId !== loadId) { VRMUtils.deepDispose(gltf.scene); return; } // cleared while loading

        a.vrm = gltf.userData.vrm;

        VRMUtils.rotateVRM0(a.vrm); // VRM 0.x models face the other way
        a.vrm.scene.traverse((o) => { o.frustumCulled = false; });
        scene.add(a.vrm.scene);

        // Load the expressions
        a.names = Object.keys(a.vrm.expressionManager?.expressionMap ?? {});

        // Cosmetic steps: a model that trips on them should still be usable
        try { lowerArms(a); frameHead(a); } catch (e) { console.warn(e); }
        layout();

        els.stage.classList.add('loaded');

        Toast.send('Character loaded');
    } catch (err) {
        console.error(err);
        Toast.send('Could not load ' + name + ': ' + (err.message || err));
    }
}
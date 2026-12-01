// How a map's detail file reaches the GPU for live-land.js: one download, checked against the detail manifest's size and
// sha256, then one module Worker (live/live-worker.js) decodes and prepares it while this thread uploads the parts to the
// renderer a few milliseconds at a time, so the page keeps drawing.

const UPLOAD_MS = 3;

/** Throws an AbortError when `signal` aborted: the map is no longer wanted. */
export function unwanted(signal) {
    if (signal?.aborted) {
        throw new DOMException('the map is no longer wanted', 'AbortError');
    }
}

const nextTask = () =>
    new Promise((resolve) => {
        const channel = new MessageChannel();
        channel.port1.onmessage = () => {
            channel.port1.close();
            resolve();
        };
        channel.port2.postMessage(null);
    });

/** The bytes of a detail manifest line's file; throws when the answer is not 200 or the bytes are not the listed ones. */
export async function download(entry, base, signal) {
    const response = await fetch(`${base}/${entry.file}`, { signal });
    if (!response.ok) {
        throw new Error(`${entry.file}: HTTP ${response.status}`);
    }
    const bytes = new Uint8Array(await response.arrayBuffer());
    if (bytes.length !== entry.bytes) {
        throw new Error(`${entry.file}: ${bytes.length} bytes, expected ${entry.bytes}`);
    }
    if (globalThis.crypto?.subtle) {
        const sum = Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)), (b) => b.toString(16).padStart(2, '0')).join('');
        if (sum !== entry.sha256) {
            throw new Error(`${entry.file}: the bytes are not the ones the manifest lists`);
        }
    }
    return bytes;
}

export class Feed {
    constructor() {
        this.worker = undefined;
        this.jobs = new Map();
        this.nextJob = 0;
    }

    /**
     * False once a module Worker could not be made, or failed before it ever answered (its script did not load): nothing
     * can be prepared on this page. A Worker that failed after answering is made again for the next file.
     */
    get usable() {
        return this.worker !== null;
    }

    workerOf() {
        if (this.worker === undefined) {
            try {
                const made = new Worker(new URL('./live/live-worker.js', import.meta.url), { type: 'module' });
                let answered = false;
                made.onmessage = ({ data }) => {
                    answered = true;
                    const job = this.jobs.get(data.id);
                    job?.queue.push(data);
                    job?.wake?.();
                };
                made.onerror = made.onmessageerror = (event) => {
                    event.preventDefault?.();
                    if (this.worker === made) {
                        this.worker = answered ? undefined : null;
                    }
                    made.terminate();
                    for (const job of this.jobs.values()) {
                        job.queue.push({ type: 'error', message: 'the live map worker failed' });
                        job.wake?.();
                    }
                };
                this.worker = made;
            } catch {
                this.worker = null;
            }
        }
        return this.worker;
    }

    /** Final: stops the Worker and makes no other. */
    terminate() {
        this.worker?.terminate();
        this.worker = null;
    }

    /**
     * Prepares `bytes` in the Worker and uploads the parts to `live`; resolves to the renderer's map. `admit(head)` sees the
     * sizes the map will take on the GPU before anything is allocated, and returning false stops the open.
     */
    async prepare(live, bytes, signal, admit) {
        const worker = this.workerOf();
        if (!worker) {
            throw new Error('no worker');
        }
        const id = ++this.nextJob;
        const job = { queue: [], wake: null };
        this.jobs.set(id, job);
        const stop = () => {
            worker.postMessage({ id, cancel: true });
            job.wake?.();
        };
        signal.addEventListener('abort', stop, { once: true });
        try {
            worker.postMessage({ id, bytes }, [bytes.buffer]);
            return await this.receive(job, live, signal, admit);
        } catch (error) {
            if (!signal.aborted) {
                worker.postMessage({ id, cancel: true });
            }
            throw error;
        } finally {
            signal.removeEventListener('abort', stop);
            this.jobs.delete(id);
        }
    }

    async receive(job, live, signal, admit) {
        let map = null;
        let slice = performance.now();
        try {
            for (;;) {
                unwanted(signal);
                while (!job.queue.length) {
                    await new Promise((resolve) => (job.wake = resolve));
                    unwanted(signal);
                    slice = performance.now();
                }
                const part = job.queue.shift();
                if (part.type === 'error') {
                    throw new Error(part.message);
                }
                if (part.type === 'done') {
                    if (!map) {
                        throw new Error('the worker finished without a map');
                    }
                    await live.settled(signal);
                    unwanted(signal);
                    return live.finish(map);
                }
                if (part.type === 'head') {
                    await live.ready;
                    await live.settled(signal);
                    unwanted(signal);
                    if (!admit(part)) {
                        throw new DOMException('the map was not admitted', 'AbortError');
                    }
                    map = live.begin(part);
                    slice = performance.now();
                    continue;
                }
                if (!map) {
                    throw new Error('a part came before the head');
                }
                for (const _ of live.upload(map, part)) {
                    if (performance.now() - slice < UPLOAD_MS) {
                        continue;
                    }
                    await nextTask();
                    unwanted(signal);
                    slice = performance.now();
                }
            }
        } catch (error) {
            if (map) {
                live.close(map);
            }
            throw error;
        }
    }
}

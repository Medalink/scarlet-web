export function mulberry(seed) {
    let s = seed >>> 0;
    return () => ((s = (Math.imul(s ^ (s >>> 15), 2246822507) + 0x9e3779b9) >>> 0) / 4294967296);
}

/** `sampleTrack` of a track of vectors, written into `out` (as long as a vector) instead of a new array. */
export function sampleVectorInto(out, times, values, t) {
    let from = 0, to = 0, k = 0;
    if (values.length > 1) {
        let i = 1;
        while (i < times.length - 1 && times[i] < t) i++;
        from = i - 1;
        to = i;
        k = times[to] > times[from] ? Math.min(1, Math.max(0, (t - times[from]) / (times[to] - times[from]))) : 0;
    }
    const va = values[from], vb = values[to];
    for (let n = 0; n < out.length; n++) out[n] = va[n] + (vb[n] - va[n]) * k;
    return out;
}

/** A model's animation track at time `t`: the value at the nearest two keys, mixed. */
export function sampleTrack(times, values, t) {
    if (values.length === 1) return values[0];
    let i = 1;
    while (i < times.length - 1 && times[i] < t) i++;
    const a = times[i - 1], b = times[i], k = b > a ? Math.min(1, Math.max(0, (t - a) / (b - a))) : 0;
    const va = values[i - 1], vb = values[i];
    return typeof va === 'number' ? va + (vb - va) * k : va.map((v, n) => v + (vb[n] - v) * k);
}

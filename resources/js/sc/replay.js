// The head of a character page plays its history back once when the page opens: the walked cells draw in the order the
// character first walked them while the counted figures and the level rule rise to their full values. The server's page
// is the finished state, so reduced motion, a hidden tab, a resize that draws the route again and a failure all end in it.
const DURATION = 2500;
const format = new Intl.NumberFormat('en-US');

const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2);

export function replay(head) {
    if (!matchMedia('(prefers-reduced-motion: no-preference)').matches || document.hidden) return;
    const cells = [...head.querySelectorAll('[data-route] [data-walk] rect')];
    const deaths = [...head.querySelectorAll('[data-route] [data-death]')];
    const figures = [...head.querySelectorAll('[data-count]')].map((node) => ({ text: node.firstChild, final: node.firstChild.nodeValue, target: Number(node.dataset.count) }));
    const rule = head.querySelector('.sc-rule60');
    const level = rule ? parseFloat(rule.style.getPropertyValue('--at')) : null;
    if (!cells.length && !figures.length) return;

    let shown = 0;
    let frame = 0;
    const draw = (progress) => {
        const eased = ease(progress);
        for (const { text, target } of figures) text.nodeValue = format.format(Math.round(target * eased));
        if (level !== null) rule.style.setProperty('--at', `${level * eased}%`);
        const until = Math.round(cells.length * eased);
        while (shown < until) cells[shown++].removeAttribute('visibility');
    };
    const finish = () => {
        cancelAnimationFrame(frame);
        for (const { text, final } of figures) text.nodeValue = final;
        if (level !== null) rule.style.setProperty('--at', `${level}%`);
        for (const node of [...cells, ...deaths]) node.removeAttribute('visibility');
    };

    for (const node of [...cells, ...deaths]) node.setAttribute('visibility', 'hidden');
    draw(0);
    const began = performance.now();
    const step = (now) => {
        if (cells.length && !cells[0].isConnected) return finish();
        const progress = Math.min(1, Math.max(0, (now - began) / DURATION));
        if (progress >= 1) return finish();
        draw(progress);
        frame = requestAnimationFrame(step);
    };
    frame = requestAnimationFrame(step);
}

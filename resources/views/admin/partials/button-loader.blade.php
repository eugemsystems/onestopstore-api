{{--
    Busy buttons: a little store cart drives round the outside of the button instead of a spinner inside it.
    It watches for the ways pages already mark a button as busy, so no page needs changing.
--}}
<style>
    /* the old inside-the-button spinners step aside (kept in the page so they can still be detected) */
    :is(button, .btn) :is(.spinner-border, .spinner-grow, .spinner, .bi-hourglass-split, .fa-spin) {
        visibility: hidden !important; display: inline-block; width: 0 !important; height: 0 !important;
        margin: 0 !important; padding: 0 !important; border: 0 !important; overflow: hidden;
    }
    :is(button, .btn) .spinner-border.d-none, :is(button, .btn) .spinner-grow.d-none { display: none !important; }
    .btn-ask.loading .spinner { display: inline-block; }
    .btn-ask.loading .btn-label { display: inline !important; }
    .cart-orbiting { min-width: 76px; min-height: 30px; cursor: progress !important; }
    /* confirm boxes keep their button on screen while they work */
    .swal2-actions .swal2-loader[data-button-to-replace] { display: none !important; }
    .swal2-actions .swal2-loader[data-button-to-replace] ~ .swal2-confirm { display: inline-block !important; }

    #cartOrbits { position: fixed; inset: 0; pointer-events: none; z-index: 20000; }
    #cartOrbits svg { position: fixed; overflow: visible; }
    @media print { #cartOrbits { display: none; } }
</style>
<script>
(function () {
    var NS = 'http://www.w3.org/2000/svg';
    var SPINNERS = '.spinner-border, .spinner-grow, .spinner, .bi-hourglass-split, .fa-spin';
    var BUSY_TEXT = /^\W*(saving|loading|processing|sending|uploading|generating|creating|deleting|updating|checking|running|starting|fetching|transferring|signing in|importing|exporting|please wait)\b/i;
    var orbits = new Map(), layer, queued = false, ticking = false;

    function shown(el) { return el.getClientRects().length > 0; }

    function busyButtons() {
        var found = new Set();
        document.querySelectorAll(SPINNERS).forEach(function (s) {
            var b = s.closest('button, .btn');
            if (b && shown(s) && !s.classList.contains('d-none')) found.add(b);
        });
        document.querySelectorAll('button:disabled, .btn.disabled').forEach(function (b) {
            if (BUSY_TEXT.test(b.textContent.trim())) found.add(b);
        });
        document.querySelectorAll('.swal2-loader[data-button-to-replace] ~ .swal2-confirm').forEach(function (b) {
            if (b.parentElement.classList.contains('swal2-loading')) found.add(b);
        });
        return found;
    }

    function node(tag, attrs, parent) {
        var el = document.createElementNS(NS, tag);
        for (var k in attrs) el.setAttribute(k, attrs[k]);
        if (parent) parent.appendChild(el);
        return el;
    }

    function make() {
        if (!layer) {
            layer = document.createElement('div');
            layer.id = 'cartOrbits';
            layer.setAttribute('aria-hidden', 'true');
            document.documentElement.appendChild(layer);
        }
        var svg = node('svg', {}, layer);
        var track = node('path', { fill: 'none', stroke: '#e53935', 'stroke-opacity': '.28', 'stroke-width': '2' }, svg);
        var trail = node('path', { fill: 'none', stroke: '#ff6b5e', 'stroke-width': '2.5', 'stroke-linecap': 'round' }, svg);
        var cart = node('g', {}, svg);
        // the favicon's cart, facing the way it travels, wheels on the track
        var shape = node('g', { transform: 'scale(1.2) translate(-11 -18)', 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, cart);
        ['#fff', '#c62828'].forEach(function (colour, i) {           // white halo first, so it reads on any button
            var g = node('g', { stroke: colour, fill: colour, 'stroke-width': i ? 1.6 : 4.4 }, shape);
            node('path', { d: 'M1 2H5L7 5' }, g).setAttribute('fill', 'none');
            node('path', { d: 'M6 5H21L18 12H9Z' }, g);
            node('circle', { cx: 10, cy: 16, r: 1.7 }, g);
            node('circle', { cx: 17, cy: 16, r: 1.7 }, g);
        });
        return { svg: svg, track: track, trail: trail, cart: cart, size: '', start: performance.now() };
    }

    function place(button, o, now) {
        var r = button.getBoundingClientRect();
        o.svg.style.display = r.width && r.bottom > 0 && r.top < innerHeight ? '' : 'none';
        var pad = 3, w = r.width + pad * 2, h = r.height + pad * 2;
        o.svg.style.left = (r.left - pad) + 'px';
        o.svg.style.top = (r.top - pad) + 'px';
        o.svg.setAttribute('width', w);
        o.svg.setAttribute('height', h);
        var size = w.toFixed(1) + 'x' + h.toFixed(1);
        if (size !== o.size) {
            o.size = size;
            var c = Math.min(h / 2, (parseFloat(getComputedStyle(button).borderTopLeftRadius) || 4) + pad);
            var d = 'M' + c + ' 0H' + (w - c) + 'A' + c + ' ' + c + ' 0 0 1 ' + w + ' ' + c + 'V' + (h - c) +
                    'A' + c + ' ' + c + ' 0 0 1 ' + (w - c) + ' ' + h + 'H' + c + 'A' + c + ' ' + c + ' 0 0 1 0 ' + (h - c) +
                    'V' + c + 'A' + c + ' ' + c + ' 0 0 1 ' + c + ' 0Z';
            o.track.setAttribute('d', d);
            o.trail.setAttribute('d', d);
            o.length = o.track.getTotalLength();
            o.trail.setAttribute('stroke-dasharray', (o.length * .28) + ' ' + (o.length * .72));
        }
        var lap = Math.max(1100, Math.min(2200, o.length * 6));
        var s = ((now - o.start) % lap) / lap * o.length;
        var p = o.track.getPointAtLength(s), q = o.track.getPointAtLength((s + 4) % o.length);
        var angle = Math.atan2(q.y - p.y, q.x - p.x) * 180 / Math.PI;
        o.cart.setAttribute('transform', 'translate(' + p.x + ' ' + p.y + ') rotate(' + angle + ')');
        o.trail.setAttribute('stroke-dashoffset', o.length * .28 - s);
    }

    function release(button, o) {
        o.svg.remove();
        button.classList.remove('cart-orbiting');
        button.removeAttribute('aria-busy');
        orbits.delete(button);
    }

    function scan() {
        queued = false;
        var busy = busyButtons();
        orbits.forEach(function (o, b) { if (!busy.has(b) || !b.isConnected || !shown(b)) release(b, o); });
        busy.forEach(function (b) {
            if (orbits.has(b) || !shown(b)) return;
            b.classList.add('cart-orbiting');
            b.setAttribute('aria-busy', 'true');
            orbits.set(b, make());
        });
        if (orbits.size && !ticking) { ticking = true; requestAnimationFrame(tick); }
    }

    function tick(now) {
        orbits.forEach(function (o, b) { if (b.isConnected && shown(b)) place(b, o, now); else release(b, o); });
        ticking = orbits.size > 0;
        if (ticking) requestAnimationFrame(tick);
    }

    new MutationObserver(function () {
        if (!queued) { queued = true; requestAnimationFrame(scan); }
    }).observe(document.body, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class', 'style', 'disabled'] });
    scan();
})();
</script>

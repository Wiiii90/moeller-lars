// Independent Layout areas retain their authored grid tracks and source order.
// A shorter area is laid out first; the next area may reclaim contiguous
// finished tracks. Native floats carry the measured exclusions, not content.
const areaSelector = ':scope > .custom-page__layout-area';
const streamSelector = ':scope > .custom-page';
const exclusionSelector = ':scope > .custom-page__flow-exclusion';
const exhibitionGallerySelector = ':scope > .custom-page__embedded--exhibitions > .exhibitions-page > .exhibition-entry > .exhibition-entry__disclosure > .exhibition-entry__body > .exhibition-entry__gallery-lane';
const geometry = node => node.getBoundingClientRect();

function reset(layout, areas) {
    delete layout.dataset.flowActive;
    for (const area of areas) {
        if ('flowExpanded' in area.dataset) {
            for (const lane of area.querySelector(streamSelector)?.querySelectorAll(exhibitionGallerySelector) ?? []) {
                lane.style.removeProperty('--exhibition-gallery-reclaim-start');
                lane.style.removeProperty('--exhibition-gallery-reclaim-end');
            }
        }
        delete area.dataset.flowExpanded;
        area.style.removeProperty('--custom-page-flow-start');
        area.style.removeProperty('--custom-page-flow-end');
        area.style.removeProperty('--custom-page-flow-row');
        area.style.removeProperty('--custom-page-flow-layer');
        area.querySelectorAll(exclusionSelector).forEach(node => node.remove());
    }
}

function signature(layout, areas) {
    return [layout, ...areas, ...areas.map(area => area.querySelector(streamSelector)).filter(Boolean)]
        .map(node => { const { width, height } = geometry(node); return width+':'+height; }).join('|');
}

function addExclusion(area, side, width, height) {
    if (height <= 0 || width <= 0) return;
    const exclusion = document.createElement('span');
    exclusion.className = 'custom-page__flow-exclusion';
    exclusion.setAttribute('aria-hidden', 'true');
    exclusion.dataset.flowSide = side;
    exclusion.style.width = width+'px';
    exclusion.style.height = height+'px';
    area.insertBefore(exclusion, area.querySelector(streamSelector));
}

// The Exhibition entry is a query container: its title and editorial body
// stay on the track where the entry starts. Give only the gallery the free
// width at its own vertical position, from the same exclusions as the list.
function fitExhibitionGalleries(area, stream) {
    const lanes = [...stream.querySelectorAll(exhibitionGallerySelector)]
        .filter(lane => lane.parentElement.parentElement.open);
    if (!lanes.length) return;

    const frame = geometry(stream);
    const exclusions = [...area.querySelectorAll(exclusionSelector)].map(node => ({
        rect: geometry(node),
        side: node.dataset.flowSide,
    }));
    const rtl = getComputedStyle(stream).direction === 'rtl';
    for (const lane of lanes) {
        const { top } = geometry(lane);
        const entry = geometry(lane.closest('.exhibition-entry'));
        let leftEdge = frame.left;
        let rightEdge = frame.right;
        for (const { rect, side } of exclusions) {
            if (rect.bottom <= top) continue;
            if (side === 'left') leftEdge = Math.max(leftEdge, rect.right);
            else rightEdge = Math.min(rightEdge, rect.left);
        }
        const left = Math.max(0, entry.left - leftEdge);
        const right = Math.max(0, rightEdge - entry.right);
        if (left > 0) lane.style.setProperty(rtl ? '--exhibition-gallery-reclaim-end' : '--exhibition-gallery-reclaim-start', left+'px');
        if (right > 0) lane.style.setProperty(rtl ? '--exhibition-gallery-reclaim-start' : '--exhibition-gallery-reclaim-end', right+'px');
    }
}

function flowRow(row, rowNumber, gap) {
    const occupied = row.map(() => 0);
    const finished = row.map(() => false);
    const order = row.map((_, index) => index).sort((a, b) => row[a].height - row[b].height || a - b);
    order.forEach((index, rank) => {
        const { area } = row[index];
        let left = index;
        let right = index;
        while (left > 0 && finished[left - 1]) left--;
        while (right + 1 < row.length && finished[right + 1]) right++;
        area.style.setProperty('--custom-page-flow-start', left + 1);
        area.style.setProperty('--custom-page-flow-end', right + 2);
        area.style.setProperty('--custom-page-flow-row', rowNumber);
        area.style.setProperty('--custom-page-flow-layer', row.length - rank);
        if (left !== right) {
            area.dataset.flowExpanded = '';
            // A farther track cannot be reached through a still occupied
            // nearer track. Use the monotone envelope of their bottom edges.
            for (let j = left; j < index; j++) {
                const height = Math.max(...occupied.slice(j, index));
                addExclusion(area, 'left', row[j + 1].left - row[j].left, height > 0 ? height + gap : 0);
            }
            for (let j = right; j > index; j--) {
                const height = Math.max(...occupied.slice(index + 1, j + 1));
                addExclusion(area, 'right', row[j].right - row[j - 1].right, height > 0 ? height + gap : 0);
            }
        }
        const stream = area.querySelector(streamSelector);
        if (stream && left !== right) fitExhibitionGalleries(area, stream);
        const height = stream && left !== right
            ? Math.max(0, geometry(stream).bottom - geometry(area).top)
            : geometry(area).height;
        // Reserve conservatively through the area's real content bottom.
        // Earlier content is never moved, duplicated or covered by later areas.
        for (let j = left; j < index; j++) {
            const obstruction = Math.max(...occupied.slice(j, index));
            if (height > obstruction + (obstruction > 0 ? gap : 0)) occupied[j] = height;
        }
        for (let j = right; j > index; j--) {
            const obstruction = Math.max(...occupied.slice(index + 1, j + 1));
            if (height > obstruction + (obstruction > 0 ? gap : 0)) occupied[j] = height;
        }
        occupied[index] = height;
        finished[index] = true;
    });
}

function apply(layout, areas) {
    reset(layout, areas);
    if (!geometry(layout).width) return;
    // Use the real grid (including its responsive folding), not a parallel
    // breakpoint or column-width model. Each responsive row flows separately.
    const rows = [];
    for (const area of areas) {
        const rect = geometry(area);
        let row = rows.at(-1);
        if (!row || Math.abs(row[0].top - rect.top) > 1 || rect.left <= row.at(-1).left + 1) rows.push(row = []);
        row.push({ area, top: rect.top, left: rect.left, right: rect.right, height: rect.height });
    }
    if (!rows.some(row => row.length > 1)) return;
    const gap = Number.parseFloat(getComputedStyle(layout).rowGap) || 0;
    // Assign every original track before expanding any of them, so automatic
    // grid placement cannot move another area into a different row.
    rows.forEach((row, rowIndex) => row.forEach(({ area }, index) => {
        area.style.setProperty('--custom-page-flow-start', index + 1);
        area.style.setProperty('--custom-page-flow-end', index + 2);
        area.style.setProperty('--custom-page-flow-row', rowIndex + 1);
        area.style.setProperty('--custom-page-flow-layer', 1);
    }));
    layout.dataset.flowActive = '';
    rows.forEach((row, index) => { if (row.length > 1) flowRow(row, index + 1, gap); });
}

export function initializeIndependentColumns(root = document) {
    if (typeof ResizeObserver === 'undefined') return () => {};
    const disposers = [...root.querySelectorAll('.custom-page__layout--mode-columns')].map(layout => {
        const areas = [...layout.querySelectorAll(areaSelector)];
        if (areas.length < 2) return () => {};
        let frame = 0;
        let last = '';
        const refresh = () => {
            frame = 0;
            if (signature(layout, areas) === last) return;
            // Measuring the original tracks temporarily tears down the flowed
            // grid. Keep its block size through that layout pass so WebKit
            // cannot clamp the viewport scroll to the collapsed geometry.
            const minHeight = layout.style.minHeight;
            layout.style.minHeight = geometry(layout).height + 'px';
            try {
                apply(layout, areas);
            } finally {
                layout.style.minHeight = minHeight;
            }
            last = signature(layout, areas);
        };
        const schedule = () => { if (!frame) frame = requestAnimationFrame(refresh); };
        const onToggle = (event) => {
            if (event.target.matches('.exhibition-entry__disclosure')) last = '';
            schedule();
        };
        const observer = new ResizeObserver(schedule);
        for (const node of [layout, ...areas, ...areas.map(area => area.querySelector(streamSelector)).filter(Boolean)]) observer.observe(node);
        layout.addEventListener('toggle', onToggle, true);
        refresh();
        return () => {
            observer.disconnect();
            cancelAnimationFrame(frame);
            layout.removeEventListener('toggle', onToggle, true);
            reset(layout, areas);
        };
    });
    return () => disposers.forEach(dispose => dispose());
}

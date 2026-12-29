// chartExport.js
// Saves a chart as a PNG image and prints a dashboard. Both work on a copy of what is on screen, with the
// page's styles written into the copy, so that it looks the same outside the page.

// The styles that matter for how a chart's HTML looks. Copying all of them would make large tables very slow.
const STYLE_PROPERTIES = [
    'display', 'position', 'top', 'right', 'bottom', 'left', 'float', 'clear', 'z-index', 'box-sizing',
    'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height', 'overflow-x', 'overflow-y',
    ...['top', 'right', 'bottom', 'left'].flatMap(side => [
        `margin-${side}`, `padding-${side}`, `border-${side}-width`, `border-${side}-style`, `border-${side}-color`]),
    'border-top-left-radius', 'border-top-right-radius', 'border-bottom-left-radius', 'border-bottom-right-radius',
    'border-collapse', 'border-spacing', 'box-shadow', 'background-color', 'background-image', 'background-clip',
    'color', 'opacity', 'visibility', 'transform', 'transform-origin',
    'font-family', 'font-size', 'font-style', 'font-weight', 'font-variant', 'line-height', 'letter-spacing',
    'text-align', 'text-decoration', 'text-transform', 'text-indent', 'vertical-align', 'white-space',
    'overflow-wrap', 'word-break',
    'flex-direction', 'flex-wrap', 'flex-grow', 'flex-shrink', 'flex-basis', 'align-items', 'align-self',
    'align-content', 'justify-content', 'row-gap', 'column-gap', 'order', 'fill',
];
const IMAGE_PADDING = 16;
const IMAGE_SCALE = 2;         // twice the size on screen, so that text stays sharp
const MAX_IMAGE_SIDE = 16000;  // browsers can't make larger images

let copy_count = 0;

// Marked as important because REDCap's print styles turn text black and remove background colours
function copyStyles(source, copy) {
    const styles = getComputedStyle(source);
    copy.style.cssText = STYLE_PROPERTIES.map(name => `${name}:${styles.getPropertyValue(name)} !important`).join(';');
    copy.style.transition = 'none';
}

// Gives the ids in a copy new names. A chart refers to its own arrowheads and clip paths by id, which would
// otherwise point at the original.
function renameIds(root) {
    const prefix = `AG-copy-${++copy_count}-`;
    const ids = new Set([...root.querySelectorAll('[id]')].map(element => element.id));
    if (!ids.size) return;
    root.querySelectorAll('*').forEach(element => {
        for (const attribute of [...element.attributes]) {
            if (attribute.name === 'id') {
                attribute.value = prefix + attribute.value;
            } else if (attribute.value.includes('#')) {
                attribute.value = attribute.value
                    .replace(/url\((["']?)#([^)"']+)\1\)/g, (match, quote, id) => ids.has(id) ? `url(#${prefix}${id})` : match)
                    .replace(/^#(.+)$/, (match, id) => /href$/.test(attribute.name) && ids.has(id) ? `#${prefix}${id}` : match);
            }
        }
    });
}

// Returns a copy of an element that keeps its look without the page's style sheets
export function copyWithStyles(source) {
    const copy = source.cloneNode(true);
    const originals = [source, ...source.querySelectorAll('*')];
    const copies = [copy, ...copy.querySelectorAll('*')];
    const unwanted = [];

    originals.forEach((original, i) => {
        // Charts carry their own styles inside the SVG, so only the SVG's outer element needs them
        if (original.ownerSVGElement) return;
        copyStyles(original, copies[i]);

        // Icons come from a web font that isn't available in the copy. Map legends use a square.
        if (original.matches('i.fa-square')) {
            copies[i].style.cssText = `display:inline-block;width:0.8em;height:0.8em;background-color:${getComputedStyle(original).color} !important`;
        }
        // Room for that square
        if (original.matches('.leaflet-control.legend')) Object.assign(copies[i].style, { width: 'auto', height: 'auto', whiteSpace: 'nowrap' });
        // The map's zoom buttons
        if (original.matches('.leaflet-control-zoom')) unwanted.push(copies[i]);
    });

    unwanted.forEach(element => element.remove());
    renameIds(copy);
    return copy;
}

// Lets a copied table show all its rows and columns instead of only what fitted in its box
function showWholeTable(copy) {
    [copy, ...copy.querySelectorAll('div')].forEach(element => {
        Object.assign(element.style, {
            width: 'max-content', height: 'auto', minWidth: '0', minHeight: '0', maxWidth: 'none', maxHeight: 'none',
            overflow: 'visible', flex: 'none',
        });
    });
    copy.style.minWidth = '320px';
    copy.querySelector('table').style.margin = '0 auto';
    // Long titles and descriptions wrap at the table's width instead of widening the image
    copy.querySelectorAll('.AG-graph-title, .AG-graph-description').forEach(element => {
        Object.assign(element.style, { width: '0', minWidth: '100%', textAlign: 'center' });
        element.querySelectorAll('*').forEach(child => { Object.assign(child.style, { width: 'auto', height: 'auto', textAlign: 'center' }); });
    });
}

function isTable(chart) {
    return !chart.querySelector('.AG-graphContainer') && !!chart.querySelector('table');
}

// Whether a table has rows or columns that can only be seen by scrolling
function isCutOff(chart) {
    for (let element = chart.querySelector('table').parentElement; element; element = element.parentElement) {
        const { overflowX, overflowY } = getComputedStyle(element);
        if (overflowY !== 'visible' && element.scrollHeight > element.clientHeight + 1) return true;
        if (overflowX !== 'visible' && element.scrollWidth > element.clientWidth + 1) return true;
        if (element.matches('.AG-grid-item-content')) return false;
    }
    return false;
}

function readAsDataUrl(blob) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });
}

// Puts the pictures (map tiles) inside the copy, as an image can't load anything. Returns whether all of them worked.
async function embedPictures(copy) {
    const results = await Promise.all([...copy.querySelectorAll('img')].map(async (img) => {
        try {
            const response = await fetch(img.src);
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            img.src = await readAsDataUrl(await response.blob());
            return true;
        } catch (error) {
            console.error(error);
            img.remove();
            return false;
        }
    }));
    return results.every(Boolean);
}

function getFileName(title) {
    // Characters that Windows, macOS or Linux don't allow in file names
    // eslint-disable-next-line no-control-regex
    const name = (title || '').replace(/[\\/:*?"<>|\x00-\x1f]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 100).replace(/[. ]+$/, '');
    return `${name || 'chart'}.png`;
}

// Draws a chart (its .AG-graph-container) as a PNG. Returns {blob, complete}; complete is false if the
// background of a map couldn't be included.
export async function getChartImage(chart) {
    const copy = copyWithStyles(chart);
    copy.style.height = 'auto';
    copy.style.margin = '0';
    if (isTable(chart)) showWholeTable(copy);

    const page = document.createElement('div');
    page.style.cssText = `box-sizing:border-box;width:max-content;padding:${IMAGE_PADDING}px;background:#fff;`;
    page.append(copy);
    const complete = await embedPictures(copy);

    // Measure it out of sight
    const holder = document.createElement('div');
    holder.style.cssText = 'position:fixed;left:-100000px;top:0;';
    holder.append(page);
    document.body.append(holder);
    const { width, height } = page.getBoundingClientRect();
    holder.remove();

    const w = Math.ceil(width), h = Math.ceil(height);
    const markup = new XMLSerializer().serializeToString(page)
        // Characters that aren't allowed in XML
        // eslint-disable-next-line no-control-regex
        .replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g, '');
    const image = new Image();
    image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
        `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><foreignObject width="100%" height="100%">${markup}</foreignObject></svg>`);
    await image.decode();

    const scale = Math.min(IMAGE_SCALE, MAX_IMAGE_SIDE / Math.max(w, h));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(w * scale);
    canvas.height = Math.round(h * scale);
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);

    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    if (!blob) throw new Error('The browser could not make the image');
    return { blob, complete };
}

// Saves a chart as a PNG file. Returns whether the image is complete (see getChartImage).
export async function downloadChart(chart, title) {
    const { blob, complete } = await getChartImage(chart);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = getFileName(title);
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
    return complete;
}

// Page size for printing, in CSS pixels (96 per inch): what fits on both Letter and A4, landscape, with half inch margins
const PRINT_WIDTH = 960;
const PRINT_HEIGHT = 680;
const PRINT_CSS = `
@page { size: landscape; margin: 0.5in; }
#AG-print { display: none; }
@media print {
    html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; height: auto !important; overflow: visible !important; }
    body > *:not(#AG-print) { display: none !important; }
    #AG-print { display: block; color: #212529; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    #AG-print h1 { font-size: 24px; margin: 0 0 12px; break-after: avoid; }
    #AG-print .AG-print-band { position: relative; break-inside: avoid; margin-bottom: 8px; }
    #AG-print .AG-print-table { margin-bottom: 16px; }
    #AG-print .AG-print-table tr { break-inside: avoid; }
}`;

// Groups grid items into bands: items that share any height on the page are in the same band
function getBands(items) {
    const bands = [];
    [...items].sort((a, b) => a.top - b.top).forEach(item => {
        const band = bands[bands.length - 1];
        if (band && item.top < band.bottom) {
            band.items.push(item);
            band.bottom = Math.max(band.bottom, item.bottom);
        } else {
            bands.push({ top: item.top, bottom: item.bottom, items: [item] });
        }
    });
    return bands;
}

// Builds the page that is printed. The charts keep their places. A band of charts is never split over two pages:
// it is made smaller if it is taller than one.
export function buildPrintPage(grid, title) {
    const print = document.createElement('div');
    print.id = 'AG-print';
    const heading = document.createElement('h1');
    heading.textContent = title || '';
    if (title) print.append(heading);

    // The grid's own positions, because what is on screen may still be moving into place
    const items = [...grid.querySelectorAll('.AG-grid-item')].map(element => {
        const { m41: left, m42: top } = new DOMMatrix(element.style.transform);
        const width = parseFloat(element.style.width), height = parseFloat(element.style.height);
        return { element, left, top, bottom: top + height, width, height };
    });

    getBands(items).forEach((band, i) => {
        const height = band.bottom - band.top;
        // Leave room for the title on the first page
        const room = i === 0 && title ? PRINT_HEIGHT - 60 : PRINT_HEIGHT;
        const scale = Math.min(PRINT_WIDTH / grid.offsetWidth, room / height, 1);
        const box = document.createElement('div');
        box.className = 'AG-print-band';
        // Zoom rather than a transform: page breaks are worked out from the size before a transform
        box.style.cssText = `width:${grid.offsetWidth}px;height:${height}px;zoom:${scale};`;
        const tables = [];

        band.items.forEach(item => {
            const chart = item.element.querySelector('.AG-graph-container');
            if (!chart) return;
            const copy = copyWithStyles(chart);

            // Paper can't scroll, so a table that doesn't fit in its box is printed in full below the band
            if (isTable(chart) && isCutOff(chart)) {
                showWholeTable(copy);
                const table = document.createElement('div');
                table.className = 'AG-print-table';
                table.append(copy);
                tables.push(table);
                return;
            }

            // Everything fits, so no scrollbars
            copy.querySelectorAll('.tableContainer').forEach(element => { element.style.overflow = 'hidden'; });
            const frame = document.createElement('div');
            frame.style.cssText = `position:absolute;box-sizing:border-box;overflow:hidden;padding:8px;background:#fff;`
                + 'border:1px solid #dee2e6;border-radius:4px;'
                + `left:${item.left}px;top:${item.top - band.top}px;width:${item.width}px;height:${item.height}px;`;
            frame.append(copy);
            box.append(frame);
        });

        if (box.children.length) print.append(box);
        print.append(...tables);
    });
    return print;
}

// Opens the browser's print window for a dashboard, where it can also be saved as a PDF
export async function printDashboard(grid, title) {
    document.getElementById('AG-print')?.remove();
    const print = buildPrintPage(grid, title);
    const style = document.createElement('style');
    style.textContent = PRINT_CSS;
    document.head.append(style);
    document.body.append(print);

    // Wide tables are made narrower to fit the page. They can only be measured while they are shown.
    const tables = [...print.querySelectorAll('.AG-print-table')];
    if (tables.length) {
        print.style.cssText = 'display:block;position:fixed;left:-100000px;top:0;';
        tables.forEach(table => {
            const width = table.firstElementChild.getBoundingClientRect().width;
            if (width > PRINT_WIDTH) table.style.zoom = PRINT_WIDTH / width;
        });
        print.style.cssText = '';
    }

    // Map tiles come from the browser's cache, but still need a moment
    await Promise.all([...print.querySelectorAll('img')].map(img => img.decode().catch(() => {})));

    window.addEventListener('afterprint', () => {
        print.remove();
        style.remove();
    }, { once: true });
    window.print();
}

// lineChartData.js
// Turns report rows into the points of a line chart. No DOM or Vue here, so it can be tested on its own.
import * as d3 from 'd3';

// Dates are handled in UTC throughout, so a chart looks the same whatever the viewer's time zone
export const TIME_INTERVALS = { day: d3.utcDay, week: d3.utcMonday, month: d3.utcMonth };

// REDCap stores dates as YYYY-MM-DD, optionally followed by HH:MM or HH:MM:SS, whatever the display format.
// Returns null for anything else (blank, missing data codes such as "UNK", impossible dates).
export function parseDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/.exec(String(value ?? '').trim());
    if (!match) return null;
    const [year, month, day, hour, minute, second] = match.slice(1).map(part => Number(part || 0));
    const date = new Date(Date.UTC(year, month - 1, day, hour, minute, second));
    return date.getUTCMonth() === month - 1 && date.getUTCDate() === day ? date : null;
}

// Returns null for blanks and non-numeric values. Report values are strings, and Number('') is 0.
export function parseNumber(value) {
    const text = String(value ?? '').trim();
    if (text === '') return null;
    const number = Number(text);
    return Number.isFinite(number) ? number : null;
}

/**
 * rows: report rows, already limited to the chart's instrument
 * x_field / is_date / time_interval ('day' | 'week' | 'month', dates only)
 * numeric_field: '' counts rows; otherwise aggregation_function is applied to this field
 * categorical_field: '' or null draws one line; otherwise one line per value ('' = missing)
 *
 * Returns [{group, x, y, n}] sorted by x, where n is the number of rows behind the point.
 */
export function getLinePoints(rows, { x_field, is_date, time_interval, numeric_field, aggregation_function, categorical_field }) {
    const is_count = !numeric_field;
    const interval = is_date ? (TIME_INTERVALS[time_interval] || TIME_INTERVALS.month) : null;

    const values = [];
    for (const row of rows) {
        const x = is_date ? parseDate(row[x_field]) : parseNumber(row[x_field]);
        const y = is_count ? 1 : parseNumber(row[numeric_field]);
        // A row without an x position or a value can't be plotted
        if (x === null || y === null) continue;
        values.push({
            group: categorical_field ? String(row[categorical_field] ?? '') : '',
            x: interval ? interval.floor(x) : x,
            y,
        });
    }
    if (!values.length) return [];

    const aggregate = is_count || aggregation_function === 'count' ? v => v.length : v => d3[aggregation_function](v, d => d.y);
    const groups = d3.group(values, d => d.group, d => +d.x);

    // A period with no rows is a real zero for counts and sums. For mean, min and max there is no
    // value, so the line joins the periods either side.
    const fill_zeros = interval && (is_count || ['count', 'sum'].includes(aggregation_function));
    const [min, max] = d3.extent(values, d => d.x);
    const all_x = fill_zeros ? interval.range(min, interval.offset(max, 1)) : null;

    const points = [];
    for (const [group, by_x] of groups) {
        const xs = all_x || [...by_x.keys()].sort(d3.ascending).map(x => is_date ? new Date(x) : x);
        for (const x of xs) {
            const v = by_x.get(+x);
            points.push({ group, x, y: v ? aggregate(v) : 0, n: v ? v.length : 0 });
        }
    }
    return points;
}

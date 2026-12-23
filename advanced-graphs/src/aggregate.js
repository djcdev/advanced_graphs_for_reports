// aggregate.js
import * as d3 from 'd3';

// Groups rows by the given keys and applies a d3 function ('count', 'sum', 'mean', 'min' or 'max') to a value.
// Report values are strings, and d3.min/d3.max compare strings as text ("9" > "10"), so they are converted
// to numbers first. Rows whose value isn't a number (blank, or a missing data code) are left out, so a group
// with no numbers is absent from the result rather than undefined.
export function rollupNumeric(rows, aggregation_function, getValue, ...keys) {
    const toNumber = row => {
        const text = String(getValue(row) ?? '').trim();
        return text === '' ? NaN : Number(text);
    };
    return d3.rollup(rows.filter(row => Number.isFinite(toNumber(row))), group => d3[aggregation_function](group, toNumber), ...keys);
}

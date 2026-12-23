// aggregate.js
import * as d3 from 'd3';
import { SOURCE_ROW } from './utils.js';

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

// Whether a table's values can be added up and shown as shares of their total. True for counts and sums, but
// not for means, minimums and maximums: the sum of two means is not a mean of anything.
export function hasSum({ is_count, numeric_field, aggregation_function }) {
    return !!is_count || !numeric_field || !['mean', 'min', 'max'].includes(aggregation_function);
}

// Shown where there are no records to work out a mean, minimum or maximum from
export const NO_VALUE = '–';

// Applies a d3 function to all the rows as one group. Returns undefined if none of them has a number.
// A record with several checkbox choices ticked has a row for each of them, but is only used once here.
export function aggregateAll(rows, aggregation_function, getValue) {
    const unique = [...new Map(rows.map(row => [row[SOURCE_ROW] || row, row])).values()];
    return rollupNumeric(unique, aggregation_function, getValue, () => '').get('');
}

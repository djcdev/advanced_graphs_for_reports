// Settings for the "Wrap" and "Truncate" choices of the bar, stacked and grouped bar graphs' labels
import { wrapString } from '@/utils.js';

const GRAPH_WIDTH = 640;
const RIGHT_MARGIN = 20;
// Average width of a character, as a share of the font size
const CHARACTER_WIDTH = 0.5;
// Shortest lengths to truncate to, including the "..."
const MIN_TRUNCATED = 12;
const MIN_TRUNCATED_FLAT = 5;

export function getPlotWidth(left_margin) {
    return GRAPH_WIDTH - left_margin - RIGHT_MARGIN;
}

// The label length starts at the longest label's length, at which nothing is cut or wrapped.
// Returns the settings that make the labels fit in bar_width, or null if the current ones already limit the length.
// margin_labels are the labels that the default bottom margin was made for.
export function getLimitSettings({ x_label_limit, x_labels: labels, x_label_size, x_title_size, x_label_length, x_rotate, x_title_offset, bottom_margin, left_margin,
    bar_width = getPlotWidth(left_margin) / labels.length, margin_labels = labels }) {
    const longest = Math.max(0, ...labels.map(label => label.length));
    if (!longest || !x_label_size || x_label_length < longest) return null;

    const longest_word = Math.max(...labels.flatMap(label => label.split(/\s+/)).map(word => word.length));
    const is_wrap = x_label_limit === 'wrap';
    // One more than the longest word, because wrapString() counts the space after it
    const min_length = is_wrap ? longest_word + 1 : MIN_TRUNCATED;
    const min_flat_length = is_wrap ? min_length : MIN_TRUNCATED_FLAT;
    const fits = Math.floor(bar_width / (x_label_size * CHARACTER_WIDTH));

    if ((x_rotate !== 0 && x_rotate !== 90) || (is_wrap ? longest_word : MIN_TRUNCATED) > fits) {
        // The angle stays as it is. Flat labels should be as narrow as possible, others are about halved.
        const length = x_rotate === 0 ? Math.max(min_flat_length, fits) : Math.max(min_length, Math.ceil(longest / 2) + 1);
        return length < longest ? { x_label_length: length } : null;
    }

    const length = Math.min(longest, Math.max(fits, min_length));
    const lines = !is_wrap ? 1 : Math.max(...labels.map(label => wrapString(label, length).split('\n').length));
    const title_offset = (lines - 1) * x_label_size + x_title_size + 20;
    const margin = title_offset + x_title_size;
    // Sideways labels get a deep margin by default, which flat ones don't need. Keep a margin the user has set.
    const sideways = Math.max(...margin_labels.map(label => label.length)) * x_label_size * 0.5;
    const is_default = Math.abs(bottom_margin - (sideways + x_title_size * 2 + 20)) < 1;
    return {
        x_label_length: length,
        x_rotate: 0,
        x_title_offset: is_default ? title_offset : Math.max(x_title_offset, title_offset),
        bottom_margin: is_default ? margin : Math.max(bottom_margin, margin),
    };
}

// For options components that have these settings and x_labels (the labels on the axis) in their data
export const labelLimitMixin = {
    data() {
        return { limit_changes: {} };
    },
    methods: {
        updateLabelLimit() {
            this.changeLimit('x_label_limit', () => getLimitSettings(this));
        },
        // limit is the name of the Truncate/Wrap/None setting. getSettings returns the settings to change, or null.
        changeLimit(limit, getSettings) {
            const change = this.limit_changes[limit];
            if (change && change.choice !== this[limit]) {
                // Undo what the previous choice did, unless the settings have been changed since
                const { before, after } = change;
                if (Object.keys(after).every(key => this[key] === after[key])) Object.assign(this, before);
                delete this.limit_changes[limit];
            }
            if (this[limit] !== 'none' && !this.limit_changes[limit]) {
                const after = getSettings();
                if (after) {
                    const before = Object.fromEntries(Object.keys(after).map(key => [key, this[key]]));
                    this.limit_changes[limit] = { choice: this[limit], before, after };
                    Object.assign(this, after);
                }
            }
            this.updateParameters();
        },
    },
};

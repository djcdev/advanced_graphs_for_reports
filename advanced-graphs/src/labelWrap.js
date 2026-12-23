// Settings for the "Wrap" choice of the bar and stacked bar graphs' x axis labels
import { wrapString } from '@/utils.js';

const GRAPH_WIDTH = 640;
const RIGHT_MARGIN = 20;
// Average width of a character, as a share of the font size
const CHARACTER_WIDTH = 0.5;

// The label length starts at the longest label's length, at which nothing wraps. Returns the settings that
// make the labels wrap under their bars, or null if the current ones already limit the length.
export function getWrapSettings({ x_labels: labels, x_label_size, x_title_size, x_label_length, x_rotate, x_title_offset, bottom_margin, left_margin }) {
    const longest = Math.max(0, ...labels.map(label => label.length));
    if (!longest || !x_label_size || x_label_length < longest) return null;

    const longest_word = Math.max(...labels.flatMap(label => label.split(/\s+/)).map(word => word.length));
    const bar_width = (GRAPH_WIDTH - left_margin - RIGHT_MARGIN) / labels.length;
    const fits = Math.floor(bar_width / (x_label_size * CHARACTER_WIDTH));

    // One more than the longest word, because wrapString() counts the space after it
    if ((x_rotate !== 0 && x_rotate !== 90) || longest_word > fits) {
        // The labels have to stay at an angle, so use about two lines
        const length = Math.max(longest_word + 1, Math.ceil(longest / 2) + 1);
        return length < longest ? { x_label_length: length } : null;
    }

    const length = Math.min(longest, Math.max(fits, longest_word + 1));
    const lines = Math.max(...labels.map(label => wrapString(label, length).split('\n').length));
    const title_offset = (lines - 1) * x_label_size + x_title_size + 20;
    const margin = title_offset + x_title_size;
    // Sideways labels get a deep margin by default, which flat ones don't need. Keep a margin the user has set.
    const sideways = longest * x_label_size * 0.5;
    const is_default = Math.abs(bottom_margin - (sideways + x_title_size * 2 + 20)) < 1;
    return {
        x_label_length: length,
        x_rotate: 0,
        x_title_offset: is_default ? title_offset : Math.max(x_title_offset, title_offset),
        bottom_margin: is_default ? margin : Math.max(bottom_margin, margin),
    };
}

// For options components that have these settings and x_labels (the labels on the axis) in their data
export const labelWrapMixin = {
    data() {
        return { wrap_change: null };
    },
    methods: {
        updateLabelWrap() {
            if (this.x_label_limit === 'wrap') {
                const after = getWrapSettings(this);
                if (after) {
                    const before = Object.fromEntries(Object.keys(after).map(key => [key, this[key]]));
                    this.wrap_change = { before, after };
                    Object.assign(this, after);
                }
            } else if (this.wrap_change) {
                // Undo what choosing "Wrap" did, unless the settings have been changed since
                const { before, after } = this.wrap_change;
                if (Object.keys(after).every(key => this[key] === after[key])) Object.assign(this, before);
                this.wrap_change = null;
            }
            this.updateParameters();
        },
    },
};

// lineChartOptions.js
// Display options for the line chart, shared by LineGraph.vue and LineGraphOptions.vue.
// Only options the user has changed are stored with the chart; the rest come from here.

// Told apart under colour blindness when used in this order
export const LINE_PALETTE = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

export function getLineOptions(parameters) {
    // Counts and sums are amounts, so they start from zero unless the user says otherwise
    const is_amount = !parameters.numeric_field || ['count', 'sum'].includes(parameters.aggregation_function);
    const defaults = {
        show_legend: true,
        y_zero: is_amount,
        bottom_margin: 70,
        x_title_offset: 50,
        x_title_size: 15,
        x_label_size: 11,
        x_rotate: 0,
        left_margin: 80,
        y_title_offset: 55,
        y_title_size: 15,
        y_label_size: 11,
    };
    const options = {};
    for (const key in defaults) {
        const value = parameters[key];
        if (typeof defaults[key] === 'boolean') {
            options[key] = value === undefined || value === null ? defaults[key] : value === true || value === 'true';
        } else {
            // A cleared number input is '', which falls back to the default
            options[key] = value === undefined || value === null || value === '' || isNaN(value) ? defaults[key] : Number(value);
        }
    }
    return options;
}

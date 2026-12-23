<!-- LineGraph.vue -->
<template>
    <div class="AG-graph-container">
        <div class="AG-graph-title">
            <h3>{{ parameters.title || "" }}</h3>
        </div>
        <div ref="graphContainer" class="AG-graphContainer"></div>
        <div class="AG-graph-description">
            <p>{{ parameters.description || ""}}</p>
        </div>
        <line-graph-options
            v-if="editorMode"
            :parameters="parameters"
            @updateParameters="updateParameters($event)"
        ></line-graph-options>
    </div>
</template>

<script>
import * as Plot from '@observablehq/plot';
import * as d3 from 'd3';
import { parseChoicesOrCalculations, isCheckboxField, isDateField, getCheckboxReport, getFieldLabel, cleanLabel } from '@/utils';
import { getLinePoints } from './lineChartData.js';
import { getLineOptions, LINE_PALETTE } from './lineChartOptions.js';
import LineGraphOptions from './LineGraphOptions.vue';

const WIDTH = 640;
const HEIGHT = 480;
// With more points than this per line, dots would merge into a thick band
const MAX_DOTS_PER_LINE = 40;

const formatNumber = d3.format(',.4~r');
const formatY = (value) => Number.isInteger(value) ? d3.format(',')(value) : formatNumber(value);

export default {
    name: 'LineGraph',
    components: {
        LineGraphOptions,
    },
    inject: ['module', 'data_dictionary', 'report'],
    props: {
        parameters: {
            type: Object,
            required: true
        },
        editorMode: {
            type: Boolean,
            required: true
        }
    },
    emits: ['updateParameters'],
    mounted() {
        this.updateGraph();
    },
    methods: {
        updateParameters(parameters) {
            this.$emit('updateParameters', parameters);
            this.$nextTick(() => {
                this.updateGraph();
            });
        },
        updateGraph() {
            this.$refs.graphContainer.replaceChildren(this.getGraph(this.parameters));
        },
        getMessage(text) {
            const message = document.createElement('p');
            message.className = 'text-muted text-center';
            message.textContent = text;
            return message;
        },
        getGraph(parameters) {
            const x_field = this.data_dictionary[parameters.x_field];
            const numeric_field = parameters.numeric_field ? this.data_dictionary[parameters.numeric_field] : null;
            const group_field = parameters.categorical_field ? this.data_dictionary[parameters.categorical_field] : null;

            // A field can be removed from the project after the chart was made
            if (!x_field || (parameters.numeric_field && !numeric_field) || (parameters.categorical_field && !group_field)) {
                return this.getMessage(this.module.tt('line_missing_field'));
            }

            const options = getLineOptions(parameters);
            const is_date = isDateField(x_field);

            let rows = this.report;
            if (group_field && isCheckboxField(group_field)) {
                rows = getCheckboxReport(rows, group_field);
            }
            rows = rows.filter(d => d['redcap_repeat_instrument'] == parameters.instrument);
            if (group_field && parameters.na_category === 'drop') {
                rows = rows.filter(d => d[parameters.categorical_field] !== '');
            }

            const points = getLinePoints(rows, { ...parameters, is_date });
            if (!points.length) {
                return this.getMessage(this.module.tt('line_no_data'));
            }

            // Groups in the order of the field's choices, then any values that aren't choices, then missing
            const choices = group_field ? parseChoicesOrCalculations(group_field) : {};
            const all_groups = Object.keys(choices);
            const used_groups = new Set(points.map(d => d.group));
            [...used_groups].sort().forEach(group => {
                if (group !== '' && !all_groups.includes(group)) all_groups.push(group);
            });
            if (used_groups.has('')) all_groups.push('');
            const groups = all_groups.filter(group => used_groups.has(group));
            const groupLabel = group => group === '' ? this.module.tt('na') : cleanLabel(choices[group] ?? group);

            // A choice's colour depends on its place in the list of choices, so it stays the same when
            // other groups have no data. Colours are only blended when there are more groups than colours.
            const palette = parameters.palette_brewer && parameters.palette_brewer.length ? parameters.palette_brewer : LINE_PALETTE;
            const blend = d3.interpolateRgbBasis(palette);
            const groupColor = group => {
                if (!group_field) return palette[0];
                const index = all_groups.indexOf(group);
                return all_groups.length <= palette.length ? palette[index] : blend(index / (all_groups.length - 1));
            };

            const x_title = getFieldLabel(x_field);
            const y_title = numeric_field
                ? `${getFieldLabel(numeric_field)} (${this.module.tt(parameters.aggregation_function)})`
                : this.module.tt('count');

            // Dots show where there is data, on every line or on none so that the lines look alike.
            // A group with a single point has no line, so it always needs one.
            const by_group = d3.group(points, d => d.group);
            const show_dots = d3.max(by_group.values(), d => d.length) <= MAX_DOTS_PER_LINE;
            const dots = points.filter(d => show_dots || by_group.get(d.group).length === 1);

            // Counts are whole numbers, so don't put ticks between them
            const y_max = d3.max(points, d => d.y);
            const is_whole = !numeric_field || parameters.aggregation_function === 'count';
            const y_ticks = is_whole ? Math.max(1, Math.min(8, y_max)) : 8;

            const channels = { x: 'x', y: 'y', stroke: d => groupColor(d.group) };
            const graph = Plot.plot({
                width: WIDTH,
                height: HEIGHT,
                marginLeft: options.left_margin,
                marginBottom: options.bottom_margin,
                marginRight: 30,
                x: { type: is_date ? 'utc' : 'linear' },
                y: { type: 'linear', nice: true, zero: options.y_zero },
                marks: [
                    Plot.gridY({ ticks: y_ticks, stroke: '#e1e4e8', strokeOpacity: 1 }),
                    // Labels and titles are separate axes so that each can have its own size
                    Plot.axisX({ label: null, tickRotate: options.x_rotate, fontSize: options.x_label_size, ticks: 8 }),
                    Plot.axisX({
                        label: x_title, labelAnchor: 'center', labelArrow: 'none', labelOffset: options.x_title_offset,
                        fontSize: options.x_title_size, tickSize: 0, tickFormat: () => '',
                    }),
                    Plot.axisY({ label: null, fontSize: options.y_label_size, ticks: y_ticks, tickSize: 0 }),
                    Plot.axisY({
                        label: y_title, labelAnchor: 'center', labelArrow: 'none', labelOffset: options.y_title_offset,
                        fontSize: options.y_title_size, tickSize: 0, tickFormat: () => '',
                    }),
                    Plot.line(points, { ...channels, z: 'group', strokeWidth: 2, strokeLinejoin: 'round', strokeLinecap: 'round' }),
                    Plot.dot(dots, { x: 'x', y: 'y', r: 4, fill: d => groupColor(d.group), stroke: '#fff', strokeWidth: 1.5 }),
                ],
                // The colours above are already final, so Plot must not map them through a scale
                color: { type: 'identity' },
            });

            const series = groups.map(group => ({
                label: group_field ? groupLabel(group) : y_title,
                color: groupColor(group),
                points: new Map(by_group.get(group).map(d => [+d.x, d])),
            }));
            this.addTooltip(graph, points, series, this.getXFormat(is_date, parameters.time_interval));

            if (!group_field || !options.show_legend) return graph;

            // A figure is what the dashboard grid expects around a chart with a legend
            const figure = document.createElement('figure');
            figure.append(this.getLegend(getFieldLabel(group_field), series), graph);
            return figure;
        },
        getXFormat(is_date, time_interval) {
            if (!is_date) return formatY;
            if (time_interval === 'day') return d3.utcFormat('%b %-d, %Y');
            if (time_interval === 'week') return date => this.module.tt('line_week_of', d3.utcFormat('%b %-d, %Y')(date));
            return d3.utcFormat('%b %Y');
        },
        getLegend(title, series) {
            const legend = document.createElement('div');
            legend.style.cssText = 'display:flex;flex-wrap:wrap;gap:4px 16px;align-items:center;font-size:13px;padding:0 0 6px 8px;color:#212529;';
            const heading = document.createElement('strong');
            heading.textContent = title;
            legend.append(heading);
            for (const { label, color } of series) {
                const item = document.createElement('span');
                item.style.cssText = 'display:inline-flex;align-items:center;gap:6px;';
                const key = document.createElement('span');
                key.style.cssText = 'width:16px;height:3px;border-radius:2px;flex:none;';
                key.style.background = color;
                item.append(key, label);
                legend.append(item);
            }
            return legend;
        },
        // Shows a vertical rule and the value of every line at the x position nearest the pointer.
        // Drawn inside the SVG so that it scales with the chart in the dashboard grid.
        addTooltip(svg, points, series, formatX) {
            const xScale = svg.scale('x');
            const yScale = svg.scale('y');
            const positions = [...new Map(points.map(d => [+d.x, d.x])).values()]
                .map(x => ({ x, px: xScale.apply(x) }))
                .sort((a, b) => a.px - b.px);
            const bisect = d3.bisector(d => d.px).center;
            const [bottom, top] = yScale.range;

            const layer = d3.select(svg).append('g').attr('pointer-events', 'none').style('display', 'none');
            const rule = layer.append('line').attr('y1', top).attr('y2', bottom).attr('stroke', '#868e96');
            const markers = layer.append('g');
            const box = layer.append('g').attr('font-size', 12).attr('fill', '#212529').attr('text-anchor', 'start');

            const show = (event) => {
                const [pointer_x] = d3.pointer(event, svg);
                const { x, px } = positions[bisect(positions, pointer_x)];
                const found = series
                    .map(s => ({ ...s, point: s.points.get(+x) }))
                    .filter(s => s.point);

                layer.style('display', null);
                rule.attr('x1', px).attr('x2', px);
                markers.selectAll('circle').data(found).join('circle')
                    .attr('cx', px).attr('cy', d => yScale.apply(d.point.y)).attr('r', 5)
                    .attr('fill', d => d.color).attr('stroke', '#fff').attr('stroke-width', 2);

                box.selectAll('*').remove();
                const background = box.append('rect').attr('rx', 4).attr('fill', '#fff').attr('stroke', '#ced4da');
                box.append('text').attr('x', 10).attr('y', 20).attr('font-weight', 600).text(formatX(x));
                found.forEach((s, i) => {
                    const y = 38 + i * 17;
                    box.append('line').attr('x1', 10).attr('x2', 22).attr('y1', y - 4).attr('y2', y - 4)
                        .attr('stroke', s.color).attr('stroke-width', 3);
                    const text = box.append('text').attr('x', 28).attr('y', y);
                    text.append('tspan').attr('font-weight', 600).text(formatY(s.point.y));
                    text.append('tspan').attr('dx', 6).text(s.label.length > 40 ? s.label.slice(0, 39) + '…' : s.label);
                });
                const width = d3.max(box.selectAll('text').nodes(), node => node.getBBox().x + node.getBBox().width) + 10;
                const height = 30 + found.length * 17;
                background.attr('width', width).attr('height', height);

                // Beside the rule, on whichever side has room
                const left = px + 12 + width <= WIDTH ? px + 12 : Math.max(0, px - 12 - width);
                box.attr('transform', `translate(${left},${top})`);
            };
            svg.addEventListener('pointermove', show);
            svg.addEventListener('pointerleave', () => layer.style('display', 'none'));
        },
    }
};
</script>

<style scoped>
    .AG-graph-container {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
    }

    .AG-graphContainer {
        min-width: 640px;
        min-height: 480px;
        width: auto;
        height: auto;
    }
</style>

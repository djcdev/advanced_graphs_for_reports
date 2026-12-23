<!-- LineGraphOptions.vue -->
<template>
    <div class="AG-line-graph-options">
        <div class="AG-line-graph-options-row">
            <div>
                <label v-if="parameters.categorical_field">
                    <input type="checkbox" :checked="options.show_legend" @change="update('show_legend', $event.target.checked)" />
                    {{ module.tt('bar_show_legend') }}
                </label>
                <label>
                    <input type="checkbox" :checked="options.y_zero" @change="update('y_zero', $event.target.checked)" />
                    {{ module.tt('line_y_zero') }}
                </label>
            </div>
        </div>
        <div class="AG-line-graph-options-row">
            <div v-for="axis in axes" :key="axis.title">
                <h3>{{ module.tt(axis.title) }}</h3>
                <label v-for="control in axis.controls" :key="control.key">
                    {{ module.tt(control.label) }}:
                    <input
                        :type="control.type"
                        :min="control.min"
                        :max="control.max"
                        :value="options[control.key]"
                        @input="update(control.key, $event.target.value === '' ? '' : Number($event.target.value))" />
                </label>
            </div>
        </div>
    </div>
</template>

<script>
import { getLineOptions } from './lineChartOptions.js';

export default {
    name: 'LineGraphOptions',
    inject: ['module'],
    props: {
        parameters: {
            type: Object,
            required: true
        },
    },
    emits: ['updateParameters'],
    computed: {
        options() {
            return getLineOptions(this.parameters);
        },
        axes() {
            const range = (key, label, max) => ({ key, label, type: 'range', min: 0, max });
            return [
                { title: 'bar_x_axis', controls: [
                    { key: 'bottom_margin', label: 'bar_bottom_margin', type: 'number', min: 0, max: 300 },
                    range('x_title_offset', 'bar_x_title_offset', this.options.bottom_margin),
                    range('x_title_size', 'bar_x_title_size', 50),
                    range('x_label_size', 'bar_x_label_size', 50),
                    range('x_rotate', 'bar_x_rotate', 90),
                ] },
                { title: 'bar_y_axis', controls: [
                    { key: 'left_margin', label: 'bar_left_margin', type: 'number', min: 0, max: 300 },
                    range('y_title_offset', 'bar_y_title_offset', this.options.left_margin),
                    range('y_title_size', 'bar_y_title_size', 50),
                    range('y_label_size', 'bar_y_label_size', 50),
                ] },
            ];
        },
    },
    methods: {
        update(key, value) {
            this.$emit('updateParameters', { ...this.parameters, [key]: value });
        },
    },
};
</script>

<style scoped>
    .AG-line-graph-options {
        width: 100%;
    }

    .AG-line-graph-options-row {
        display: flex;
        gap: 20px;
    }

    .AG-line-graph-options-row > div {
        flex: 1 1 0;
        display: flex;
        flex-direction: column;
    }

    input[type=checkbox] {
        width: 20px;
        height: 20px;
        vertical-align: middle;
    }
</style>

<!-- BarGraph.vue -->
<template>
    <div class="AG-graph-container">
        <div class="AG-graph-title">
            <h3>{{ parameters.title || "" }}</h3>
        </div>
        <div ref="graphContainer" class="AG-graphContainer"></div>
        <div class="AG-graph-description">
            <p>{{ parameters.description || ""}}</p>
        </div>
        <component
            v-if="editorMode"
            :is="moreOptionsComponent"
            :parameters="parameters"
            @updateParameters="updateParameters($event)"
        >
        </component>
    </div>
</template>

<script>
import * as L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';
import 'leaflet.markercluster';
import * as d3 from 'd3';
// import {PieChart} from "@d3/pie-chart";
import {parseChoicesOrCalculations/*, getFieldLabel, wrapString, truncateString*/} from '@/utils';
import { rollupNumeric } from '@/aggregate.js';
import MapOptions from './MapOptions.vue';
// import { map } from '@observablehq/plot/dist/options';

import { markRaw } from 'vue';

export default {
    name: 'MapsGraph',
    components: {
        MapOptions,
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
    data() {
        return {
            title: this.parameters.title || "",
            description: this.parameters.description || "",
            graph: null,
            moreOptionsComponent: null,
        };
    },
    mounted() {
        try {

            this.moreOptionsComponent = markRaw(MapOptions);

            this.$nextTick(() => {
                this.updateGraph();
            });
            this.getGraph.bind(this)();

        } catch (e) {
            console.error(e);
        }
    },
    beforeUnmount() {
        if (this.resizeObserver) this.resizeObserver.disconnect();
    },
    methods: {
        updateParameters(parameters) {
            this.$emit('updateParameters', parameters);
            this.$nextTick(() => {
                this.updateGraph();
            });
        },
        updateGraph() {
            this.$refs.graphContainer.innerHTML = '';
            this.getGraph.bind(this)();
        },
        getGraph() {
            const processedData = this.processData();

            // Create an empty div to hold the map
            var mapDiv = this.$refs.graphContainer

            if (this.graph) {
                this.graph.remove();
            }

            // Create the map
            // The following 4 lines were added with AI help!
            // Extract the minimum & max longitude & latitude from the processedData array
            const longitude_min = Math.min(...processedData.map(row => row.longitude));
            const longitude_max = Math.max(...processedData.map(row => row.longitude));
            const latitude_min = Math.min(...processedData.map(row => row.latitude));
            const latitude_max = Math.max(...processedData.map(row => row.latitude));
            
            const longitude_center = (longitude_max + longitude_min) / 2;
            const latitude_center = (latitude_max + latitude_min) / 2;

            //console.log('Minimum Longitude:', longitude_min);
            //console.log('Minimum Latitude:', latitude_min);
 
            //console.log('Centre Latitude:', latitude_center);
            //console.log('Centre Longitude:', longitude_center);

            // zoom scale: 0 is the whole globe, then each integer more zooms double than previous
            // Here, take integer of full circle divided by coordinates span in log 2 scale, plus 1
            const longitude_span = Math.floor(Math.log2(360/(longitude_max - longitude_min))) + 1;
            const latitude_span = Math.floor(Math.log2(360/(latitude_max - latitude_min))) + 1;
            const zoom_in = Math.max(longitude_span, latitude_span) - 1;
            //console.log('zoom in long:', zoom_in);
 
            this.graph = L.map(mapDiv, {
            }).setView([latitude_center, longitude_center], zoom_in);

            // Leaflet only measures its container once; redraw tiles when a dashboard grid box is resized
            if (!this.resizeObserver && typeof ResizeObserver !== 'undefined') {
                this.resizeObserver = new ResizeObserver(() => {
                    if (this.graph) this.graph.invalidateSize();
                });
                this.resizeObserver.observe(mapDiv);
            }
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
            }).addTo(this.graph);

            // Add the dots to the map
            // If cluster_dots is true, cluster the dots
            if (this.parameters.cluster_dots) {
                this.addClusteredDotsToMap(this.graph, processedData);
            } else {
                this.addDotsToMap(this.graph, processedData);
            }

            // If show legend is true, add a legend to the map
            if (this.parameters.show_legend) {
                this.addLegendToMap(this.graph, processedData);
            }
        },
        addLegendToMap(map, processedData) {
            // Get the unique location identifiers from the processed data
            const locationIdentifiers = [...new Set(processedData.map(row => row.identifier))];

            // Get the choices for the category field if it exists
            const categoryChoices = this.parameters.location_identifier ? parseChoicesOrCalculations(this.data_dictionary[this.parameters.location_identifier]) : null;

            // Create a color scale for the dots
            const colorScale = d3.scaleOrdinal()
                .domain(locationIdentifiers)
                .range(this.parameters.palette_brewer || d3.schemeCategory10);

            // Create a legend
            const legend = L.control({position: 'bottomright'});

            // Add the legend to the map
            legend.onAdd = function () {
                const div = L.DomUtil.create('div', 'info legend');
                const labels = [];

                // loop through our density intervals and generate a label with a colored square for each interval
                locationIdentifiers.forEach((identifier,) => {
                    labels.push('<i class="fas fa-square" style="color:' + colorScale(identifier) + '"></i> ' + (categoryChoices ? categoryChoices[identifier] : identifier));
                });

                div.innerHTML = labels.join('<br>');
                return div;
            };

            legend.addTo(map);
        },
        addDotsToMap(map, processedData) {
            // Get the unique location identifiers from the processed data
            const locationIdentifiers = [...new Set(processedData.map(row => row.identifier))];

            // Get the choices for the category field if it exists
            const categoryChoices = this.parameters.location_identifier ? parseChoicesOrCalculations(this.data_dictionary[this.parameters.location_identifier]) : null;

            // Create a color scale for the dots
            const colorScale = d3.scaleOrdinal()
                .domain(locationIdentifiers)
                .range(this.parameters.palette_brewer || d3.schemeCategory10);

            // Create  a function that calculates the radius of the dots
            const radiusScale = d3.scaleSqrt()
                .domain([0, d3.max(processedData, d => d.count)])
                .range([0, 15]);

            const node_scaling = this.parameters.node_scaling || 1;

            // Add the dots to the map
            processedData.forEach(row => {
                const circle = L.circleMarker([row.latitude, row.longitude], {
                    color: colorScale(row.identifier),
                    fillColor: colorScale(row.identifier),
                    fillOpacity: 1,
                    radius: radiusScale(row.count) * node_scaling
                });

                if (this.parameters.location_identifier) {
                    circle.bindPopup(categoryChoices[row.identifier] + ': ' + row.count);
                } else {
                    circle.bindPopup(row.latitude + ', ' + row.longitude + ': ' + row.count);
                }

                circle.addTo(map);
            });
        },
        addClusteredDotsToMap(map, processedData) {
            // Create a new marker group
            var markers = L.markerClusterGroup();

            // Add the circles to the marker group
            this.addDotsToMap(markers, processedData);

            // Add the marker group to the map
            map.addLayer(markers);
        },
        processData() {
            // Get a dataframe that only has entries for the instrument specified by the instrument parameter
            var filteredReport = this.report.filter(row => row['redcap_repeat_instrument'] == (this.parameters.instrument ?? ''));

            if (this.parameters.na_numeric === 'drop') {
                filteredReport = filteredReport.filter(row => row[this.parameters.numeric_field] !== '');
            }

            if (this.parameters.na_numeric === 'replace') {
                filteredReport = filteredReport.map(row => {
                    if (row[this.parameters.numeric_field] === '') {
                        row[this.parameters.numeric_field] = this.parameters.na_numeric_value;
                    }
                    return row;
                });
            }

            var groupKeys = [];

            // When we echo out the dashboard we escape it, which breaks the coordinate_select JSON. We need to globally
            // replace the &qout; character with ", the perform the JSON.parse to create the JS object.
            var coordinates = this.parameters.coordinate_selector.replace(/&quot;/g, '"');
            const coordinateFields = JSON.parse(coordinates);
            const longitude = coordinateFields.longitude.field_name;
            const latitude = coordinateFields.latitude.field_name;            

            //console.log('coordinateFields', coordinateFields);

            // Rows without coordinates can't be placed on the map (blanks would be drawn at 0, 0)
            filteredReport = filteredReport.filter(row => row[longitude] !== '' && row[latitude] !== '');

            groupKeys.push(d => d[longitude]);
            groupKeys.push(d => d[latitude]);

            if (this.parameters.location_identifier) {
                groupKeys.push(d => d[this.parameters.location_identifier]);
            }


            var aggregatedData = this.parameters.is_count || !this.parameters.numeric_field
                ? d3.rollup(filteredReport, d => d.length, ...groupKeys)
                : rollupNumeric(filteredReport, this.parameters.aggregation_function, d => d[this.parameters.numeric_field], ...groupKeys);

            // Flatten the data
            var flattenedData = [];

            aggregatedData.forEach((latitudes, longitude) => {
                latitudes.forEach((count, latitude) => {
                    var row = {
                        longitude: longitude,
                        latitude: latitude,
                     };

                    if (this.parameters.location_identifier) {
                        count.forEach((count, identifier) => {
                            row.identifier = identifier;
                            row.count = count;
                        });
                    } else {
                        row.identifier = longitude + ',' + latitude;
                        row.count = count;
                    }

                    flattenedData.push(row);
                });
            });
            return flattenedData;
        }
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
    .AG-graphContainer svg {
        max-width: unset !important;
    }
</style>
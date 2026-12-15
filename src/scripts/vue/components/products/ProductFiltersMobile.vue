<template>
    <div class="c-mobile-filters">
        <SelectPopup
            v-for="filterType in filters"
            :key="filterType.name"
            :filterData="filterType"
            @filtersChanged="filtersChanged($event)"
        />
    </div>
</template>

<script>
import SelectPopup from '../SelectPopup.vue';

export default {
    props: {
        filters: Array,
    },
    components: { SelectPopup },
    methods: {
        filtersChanged(validation) {
            this.$emit('filters-changed', validation);
        }
    }
};
</script>

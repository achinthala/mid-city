<template>
    <div class="c-select-popup">
        <button
            class="c-select-popup__btn"
            v-bind:class="{
                selected: filterData?.selected.length
            }"
            @click="open"
        >
            <span>{{ label }}</span>
            <img svg-inline src="@/images/icons/down-chevron.svg" />
        </button>
        <div
            class="c-select-popup__popup o-theme--white"
            v-bind:class="{
                active: active
            }"
        >
            <div class="o-wrapper">
                <div class="c-select-popup__content">
                    <div class="c-select-popup__headline">
                        <h4>{{ label }}</h4>
                        <button @click="close" class="o-link">Close</button>
                    </div>
                    <div class="c-select-popup__options">
                        <div v-if="filterData?.options.length" class="o-checkbox-group u-pt-xs u-pb-xs">
                            <Checkbox
                                v-for="option in filterData.options"
                                v-bind:key="`${name}_${option.name}`"
                                v-bind:class="{
                                    'u-hide': option.qty == 0 && !filterData.selected?.includes(option.name)
                                }"
                                v-model:data="filterData.selected"
                                :name="name"
                                :value="option.name"
                                :label="filterOptionLabel(option)"
                                @valueChanged="filtersChanged(option.qty != 0)"
                            />
                        </div>
                        <p v-else class="u-text-center u-py-md">
                            No filter options available
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <div
            class="c-select-popup__pageFilter"
            v-bind:class="{
                active: active
            }"
            @click="close"
        ></div>
    </div>
</template>

<script>
import Checkbox from './Checkbox.vue';
import { lockBodyScroll, unlockBodyScroll } from 'helpers/lockBodyScroll';

export default ({
    props: {
        filterData: Object,
        label: {
            type: String,
            required: false,
        },
        name: {
            type: String,
            required: false,
        },
    },
    data() {
        return {
            active: false,
        };
    },
    computed: {
        label() {
            return this.filterData?.label ?? this.label ?? "";
        },
        name() {
            return this.filterData?.name ?? this.name ?? "";
        }
    },
    created() {
    },
    beforeUnmount() {
        unlockBodyScroll();
    },
    methods: {
        open() {
            this.active = true;
            lockBodyScroll();
        },
        close() {
            this.active = false;
            unlockBodyScroll();
        },

        filterOptionLabel(option) {
            return `${option.name} (${option.qty})`;
        },

        filtersChanged(validation) {
            this.$emit('filters-changed', validation);
        }
    },
    components: { Checkbox }
})
</script>
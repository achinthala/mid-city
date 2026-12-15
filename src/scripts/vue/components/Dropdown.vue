<template>
    <div
        class="o-dropdown"
        :data-state="dataState"
    >
        <button
            class="o-dropdown__bar"
            :aria-expanded="openState"
            @click="isActive = !isActive"
        >
            <span>{{title}}</span>
            <img svg-inline src="@/images/icons/down-chevron.svg" />
        </button>
        <div class="o-dropdown__container" ref="container">
            <div class="o-dropdown__content" ref="innerContent">
                <slot></slot>
            </div>
        </div>
    </div>
</template>

<script>

import animateHeight from 'helpers/heightAnimator';

export default {
    name: "Dropdown",
    data() {
        return {
            isActive: false,
            openState: false,
        };
    },
    props: {
        title: {
            type: String,
            required: true,
        },
    },
    computed: {
        dataState() {
            return this.openState ? "open" : "closed";
        },
    },
    watch: {
        isActive: function(val) {
            //--- dropdown height animation ---//
            animateHeight(val, {
                container: this.$refs.container,
                inner: this.$refs.innerContent,
                augment: () => {
                    this.openState = val;
                },
            });
        },
    },
    methods: {
        open() {
            this.isActive = true;
        }
    }
};
</script>
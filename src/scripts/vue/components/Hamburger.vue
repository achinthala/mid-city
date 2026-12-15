<template>
    <button
        class="c-hamburger"
        v-bind:class="{
            'menu-active': active
        }"
        @click="click"
        aria-label="toggle menu"
        :aria-controls="ariaControls"
        :aria-expanded="active"
    >
        <div class="c-hamburger__top"></div>
        <div class="c-hamburger__middle"></div>
        <div class="c-hamburger__bottom"></div>
    </button>
</template>

<script>
export default {
    name: "Hamburger",
    props: {
        active: {
            type: Boolean,
            required: true,
        },
        click: {
            type: Function,
            default: () => {}
        },
        ariaControls: {
            type: String,
            default: 'menu',
        }
    },
    data() {
        return {
            
        }
    },
    created() {
    }
}
</script>
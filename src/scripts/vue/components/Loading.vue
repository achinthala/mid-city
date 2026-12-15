<template>
    <img v-if="selectedType == 'standard'" svg-inline src="@/images/icons/loading.svg" :style="`--icon-size: ${size};`" />
    <div
        v-if="selectedType == 'ellipse'"
        class="o-loading-ellipse"
        :style="`--icon-size: ${size};${color ? `color: ${color};` : ''}`"
    >
        <div></div>
        <div></div>
        <div></div>
        <div></div>
    </div>
</template>

<script>
export default {
    name: "Loading",
    data() {
        return {
            types: [
                'standard',
                'ellipse',
            ],
            selectedType: null,
        }
    },
    created() {
        if (this.types.includes(this.type)) {
            this.selectedType = this.type;
        } else {
            this.selectedType = this.types[0];
        }
    },
    props: {
        size: {
            type: String,
            required: false,
            default: "20px",
        },
        color: {
            type: String,
            required: false,
            default: null,
        },
        type: {
            type: String,
            required: false,
            default: 'standard',
        }
    }
}
</script>
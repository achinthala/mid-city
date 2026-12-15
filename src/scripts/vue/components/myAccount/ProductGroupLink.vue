<template>
    <a class="c-product-group-link" :href="link" @click="click($event)">
        <h4>{{ productGroup.name }}</h4>
        <p>{{ excerpt(productGroup.description, 200) }}</p>
    </a>
</template>

<script>
export default {
    props: {
        productGroup: {
            type: Object,
            required: true
        },
        link: {
            type: String,
            required: true
        },
    },

    data() {
        return {

        }
    },

    created() {

    },

    methods: {
        click(e) {
            this.$emit('click', e);
        },

        excerpt(text, limit) {
            if (!text) return '';
            if (text.length <= limit + 2) return text;

            return `${text.slice(0, limit)}...`;
        },
    }
}
</script>
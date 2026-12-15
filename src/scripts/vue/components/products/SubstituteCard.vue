<template>
    <div class="o-callout o-callout--border-gray o-theme--gray" :style="`--callout-padding: ${calloutPadding}`">
        <div class="c-product-substitute">
            <a class="c-product-substitute__image" :href="product.url">
                <div class="o-product-image">
                    <img
                        v-if="product.image"
                        :src="product.image.src"
                        :alt="product.image.alt"
                    >
                </div>
            </a>
            <div class="c-product-substitute__content">
                <h5 class="c-product-substitute__title">
                    <a :href="product.url">{{product.title}}</a>
                </h5>
                <div class="c-product-substitute__details">
                    <div><strong>MC#: </strong>{{product.product_id}}</div>
                </div>
                <div v-if="priceString" class="c-product-substitute__price">
                    <div><strong>{{ priceString }}</strong></div>
                </div>
                <div v-else-if="price || price === 0" class="c-product-substitute__price">
                    <div><strong>${{ price.toFixed(2) }}</strong></div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>

export default {
    props: {
        product: {
            type: Object,
            required: true,
        },
        price: {
            type: Number,
            required: false
        },
        priceString: {
            type: String,
            required: false
        },
        calloutPadding: {
            type: String,
            required: false,
            default: '15px'
        },
        shared: {
            type: Object,
            required: false,
        },
    },

    data() {
        return {

        }
    },

    created() {

    },

    methods: {

    }
}

</script>
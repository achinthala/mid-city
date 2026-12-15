<template>
    <div
        class="c-product-listing c-product-listing--no-collapse c-product-listing--price"
        :data-product-id="product.product_id"
    >
        <a
            class="c-product-listing__image"
            :href="product.url"
            :aria-label="product.title"
        >
            <div class="o-product-image">
                <img
                    :src="product.image.src"
                    :srcset="product.image.srcset"
                    :alt="product.image.alt"
                    :sizes="imageSizes"
                >
            </div>
        </a>

        <a
            class="c-product-listing__title-link"
            :href="product.url"
            :aria-label="product.title"
        >
            <h4 class="c-product-listing__title">{{ product.title }}</h4>
        </a>

        <template v-if="showPrice">
            <p
                v-if="!loggedIn"
                class="c-product-listing__loadingPrice"
            >Log in to see pricing</p>
            <div v-else-if="isLoading" style="display: flex; align-items: center;" class="c-product-listing__loadingPrice">
                <h4 class="u-mr-xxs">Loading price </h4>
                <Loading type="ellipse" size="28px" />
            </div>
            <span v-else class="c-product-listing__price">{{ displayPrice }}</span>
        </template>
    </div>
</template>

<script>
    import Loading from '../Loading';
    import {productIsRestricted} from 'helpers/products';

    export default ({
        name: "Product Listing",
        data() {
            return {
            };
        },
        computed: {
            displayPrice() {
                if ( productIsRestricted(this.product, this.shared.user?.permission_tags) ) return "Price Unavailable";

                return this.price ?? "Price Unavailable";
            }
        },
        props: {
            product: {
                type: Object,
                required: true,
            },
            showPrice: {
                type: Boolean,
                required: false,
                default: true,
            },
            price: {
                type: String,
                required: false,
                default: null,
            },
            imageSizes: {
                type: String,
                default: "300px"
            },
            loggedIn: {
                type: Boolean,
                default: false,
            },
            isLoading: {
                type: Boolean,
                default: false,
            },
            shared: Object,
        },
        watch: {
        },
        created() {
        },
        methods: {
        },
        components: {
            Loading,
        }
    })

</script>
<template>
    <div class="o-grid o-grid--collapse-tablet" :data-cols="columns" data-collapse>
        <template
            v-for="(product, index) in products"
            v-bind:key="`product_${index}`"
        >
            <ProductCard
                v-if="product.product_id && display == 'details'"
                :product="product"
                productClass="c-product-listing--details-collapse-tablet"
                :stock="productDetails[product.product_id]?.total"
                :stockDetails="productDetails[product.product_id]"
                :priceData="productDetails[product.product_id]"
                :loggedIn="loggedIn"
                :tagTheme="tagTheme"
                :shared="shared"
                @updateCart="emitter.emit('setCartQty', $event)"
                :isLoading="loadingProductData && !productDetails[product.product_id]"
            />
            <ProductLink
                v-if="product.product_id && display == 'price'"
                :product="product"
                :price="productDetails[product.product_id]?.priceString"
                :loggedIn="loggedIn"
                :shared="shared"
                :isLoading="loadingProductData && !productDetails[product.product_id]"
            />
        </template>
    </div>
</template>

<script>
import ProductCard from './ProductCard.vue';
import ProductLink from './ProductLink.vue';
import axios from 'axios';

export default {
    props: {
        maxCols: {
            type: Number,
            default: 5
        },
        gridClass: String,
        products: {
            type: Array,
            default(rawProps) {
                return [];
            }
        },
        tagTheme: {
            type: String,
            default: null,
        },
        display: {
            type: String,
            default: 'details',
        },
        shared: Object,
    },
    data() {
        return {
            apiBaseUrl: '/api/eclipse/products/price-inventories',
            loggedIn: false,
            loadingProductData: false,
            productDetails: {},
        }
    },
    computed: {
        columns() {
            return Math.max(0, Math.min(this.maxCols, this.products.length));
        },
    },
    created() {
        this.loggedIn = this.shared.signedIn;

        this.subscribeToEmitter();

        if (this.loggedIn) {
            this.getProductData();
        }
    },
    methods: {

        subscribeToEmitter() {
            this.emitter.on('logout', () => {
                this.loggedIn = false;
            });

            this.emitter.on('login', data => {
                this.loggedIn = true;
                this.getProductData();
            });
        },


        async getProductData() {
            try {
                const ids = this.products.map(prod => prod.product_id).filter(id => !this.productDetails[id]);

                if (!ids.length) return;

                this.loadingProductData = true;

                const {data} = await axios.get(`${this.apiBaseUrl}?productIds=${ids.join(",")}`, {
                    ...this.shared.csrf
                });

                if (data) {
                    data.forEach(product => {
                        this.productDetails[product.productId] = {...product};
                    });
                    this.$forceUpdate();
                } else {
                    // log message about needing to log in?
                }
            } catch(error) {

            } finally {
                this.loadingProductData = false;
            }
        },

    },
    components: {
        ProductCard,
        ProductLink,
    }
}
</script>
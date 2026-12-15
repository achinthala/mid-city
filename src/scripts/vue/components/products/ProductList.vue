<template>
    <div class="c-rte">
        <div class="c-rte__table c-rte__table-sm">
            <table style="font-size: 14px; min-width: 875px;">
                <thead>
                    <tr>
                        <th width="80px">MC #</th>
                        <th width="auto">Product</th>
                        <th width="auto">Model #</th>

                        <th v-if="!loggedIn" width="260px"></th>
                        <template v-else>
                            <th width="80px">Stock</th>
                            <th width="100px">Price</th>
                            <th width="150px"></th>
                        </template>
                    </tr>
                </thead>
                <tbody style="text-align: left">
                    <tr
                        v-for="(product, i) in products"
                        :key="`product_${product.id}`"
                        v-bind:class="{
                            'c-product-listing__oos' : productIsDisabled(product)
                        }"
                    >
                        <td style="text-align: left">{{ product.product_id }}</td>
                        <td style="text-align: left">
                            <a v-if="!productIsDisabled(product)" :href="product.url" style="color: inherit">{{ product.title }}</a>
                            <span v-else>{{ product.title }}</span>
                        </td>
                        <td style="text-align: left">{{ product.model_number }}</td>

                        <td v-if="!loggedIn">
                            <em>Log in to view price and availability</em>
                        </td>

                        <template v-else>
                            <!-- <td :style="productHasData(product) && ' text-align: right'"> -->
                            <td>
                                <span v-if="productHasData(product)"  style="text-align: right">
                                    {{ productDetails[product.product_id].total?.toLocaleString() }}
                                </span>
                                <Loading v-else-if="loadingProductData" />
                            </td>
                            <td :style="productHasData(product) && ' text-align: right'">
                                <span v-if="productHasData(product)"  style="text-align: right">
                                    {{ displayPrice(product) }}
                                </span>
                                <Loading v-else-if="loadingProductData" />
                            </td>
                            <td>
                                <div v-if="loggedIn && productHasData(product)" class="c-add-to-cart-block">
                                    <div class="c-add-to-cart-block__row">
                                        <span class="c-add-to-cart-block__qty">
                                            <input type="number" v-model="product.quantity" @input="$forceUpdate()" :disabled="productIsDisabled(product)" :aria-label="'Quantity for ' + product.title">
                                        </span>
                                        <AddToCartButton
                                            :product="product"
                                            :qty="product.quantity"
                                            :csrf="this.shared.csrf"
                                            @updateCart="emitter.emit('setCartQty', $event); product.quantity = 1; $forceUpdate()"
                                            :loggedIn="loggedIn"
                                            :userPermissionTags="shared.user?.permission_tags"
                                            :label="productIsDisabled(product) && 'Out of Stock'"
                                            :disabled="productIsDisabled(product)"
                                        />
                                    </div>
                                </div>
                            </td>
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import AddToCartButton from './AddToCartButton';
import Loading from '../Loading';
import {productIsRestricted} from 'helpers/products';

export default {
    props: {
        allowOutOfStock: Boolean,
        products: Array,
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
    components: {
        AddToCartButton,
        Loading,
    },
    created() {

        this.loggedIn = this.shared.signedIn;

        this.subscribeToEmitter();
        this.getProductData();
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
            console.log('get data');
            let runAgain = false;
            
            try {
                let ids = this.products
                    .map(prod => prod.product_id)
                    .filter(id => !this.productDetails[id]);
                

                if (!ids.length) return;

                if (ids.length > 50) {
                    ids = ids.slice(0, 50);
                    runAgain = true;
                }

                this.loadingProductData = true;

                const {data} = await axios.get(`${this.apiBaseUrl}?productIds=${ids.join(",")}`, {
                    ...this.shared.csrf
                });

                // console.log(data);

                if (data) {
                    data.forEach(product => {
                        this.productDetails[product.productId] = {...product};
                    });
                    this.$forceUpdate();
                } else {
                    // log message about needing to log in?
                }
            } catch(error) {
                console.log(error);
                runAgain = false;

            } finally {
                console.log('done');
                this.loadingProductData = false;

                if (runAgain) this.getProductData();
            }
        },

        productHasData(product) {
            return this.loggedIn && !!this.productDetails[product.product_id];
        },

        productIsDisabled(product) {
            return !this.allowOutOfStock && this.productHasData(product) && this.productDetails[product.product_id].total == 0;
        },

        displayPrice(product) {
            const defaultMessage = 'N/A';

            if ( !product.product_id || !this.productDetails[product.product_id]?.priceString ) return defaultMessage;
            if ( productIsRestricted(product, this.shared.user?.permission_tags) ) return defaultMessage;

            return this.productDetails[product.product_id].priceString;
        }
    }
}
</script>
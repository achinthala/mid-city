<template>
    <div class="o-modules o-modules--xs o-modules--withBorders">
        <div class="o-modules__block">
            <div v-if="userLastOrdered" class="u-mb-sm">
                <!-- Break out Component -->
                <div class="o-callout o-callout--sm o-callout--icon o-callout--rad o-theme--gray">
                    <img svg-inline src="@/images/icons/order-history.svg" />
                    <div class="c-rte c-rte--sm">
                        <p style="line-height: 1.75; margin-bottom: 5px">
                            <strong>Last Ordered: {{userLastOrdered}}</strong>
                        </p>
                        <a :href="`/my-account?page=order-history&order=${lastOrderId}`" class="o-link">View Order</a>
                    </div>
                </div>
            </div>
            <h2 class="u-mb-xxs">{{ product.title }}</h2>
            <p class="o-product-page__id">
                <strong>MC#:</strong>
                {{ product.product_id }}
                <a v-if="shared.user?.is_admin"
                    :href="_getAdminUrl(`entries/products/${product.id}`)"
                    class="o-btn o-btn--edit u-ml-xs"
                    target="_blank"
                    style="margin-bottom: 2px"
                >
                    <img svg-inline src="@/images/icons/edit.svg" />
                    <span>Edit Product</span>
                </a>
            </p>
            <p v-if="product.notice" class="o-message o-message--warning o-message--bubble u-mt-xs" style="line-height: 1.33; padding: 14px 20px;">{{ product.notice }}</p>

            <!-- Product Images tablet - down -->
            <div class="u-hide-tablet-up">
                <ImageSlider :images="images" />
            </div>
        </div>
        <div class="o-modules__block">
            <template v-if="isLoading" >
                <div class="u-mb-xs" style="display: flex; align-items:center;">
                    <p class="u-mr-xxs"><em>Loading price </em></p>
                    <Loading type="ellipse" size="28px" />
                </div>
            </template>
            <template v-else-if="!isNonStock">

                <template v-if="loggedIn">
                    <p class="h2 u-mb-xs">{{ displayPrice }}</p>
                    <div
                        v-if="product.uoms?.length > 1"
                        class="c-add-to-cart-block__qty u-mb-xs"
                        style="margin-top: -8px"
                    >
                        <span>Unit</span>
                        <Select
                            class="o-select--light o-select--rounded"
                            :options="product.uoms"
                            v-model:value="product.pricing_uom"
                            key-for-selected-value="um"
                            @change="_uomSelected"
                        />
                    </div>
                    <p v-if="product?.pricing_uom?.increment > 1" class="u-mb-xs">*Note: this product is only sold in multiples of {{ product.pricing_uom.increment }} {{ product.pricing_uom.um }}</p>
                </template>
                <p
                    v-else
                    class="u-mb-xs"
                ><em>Log in to view price</em></p>
            </template>
            <div class="c-add-to-cart-block__row">
                <label class="c-add-to-cart-block__qty" v-if="!isNonStock">
                    <span>Qty</span>
                    <input type="number" v-model="quantity" min="1" />
                </label>
                <AddToCartButton
                    :product="product"
                    :qty="quantity"
                    :csrf="shared.csrf"
                    @updateCart="emitter.emit('setCartQty', $event);  resetQuantity()"
                    :loggedIn="loggedIn"
                    :userPermissionTags="shared.user?.permission_tags"
                    :nonstock="isNonStock"
                    :disabled="addToCartDisabled"
                />
            </div>

            <div v-if="loggedIn && canAccess && !isNonStock" class="u-mt-sm">
                <AddToProductGroup
                    v-model:groups="userProductGroups"
                    :productId="product.id"
                    :quantity="quantity"
                    :unit="product.pricing_uom?.um ?? product.uoms[0].value.um"
                    :keepSelection="false"
                    :csrf="shared.csrf"
                />
            </div>
            <div v-else-if="loggedIn && !canAccess">
                <p class="o-message u-mt-xs"><em>You do not have access to purchase this product. Please contact Mid-City support if you require assistance.</em></p>
            </div>

        </div>
        <div class="o-modules__block">
            
            <div class="o-modules o-modules--xs">
                <div v-if="!isNonStock" class="o-modules__block">
                    <div class="o-tag-group o-tag-group--row" style="max-width: 340px">
                        <StockTag
                            :isLoading="isLoading"
                            :stock="isNonStock ? 0 : totalStock"
                            :loggedIn="loggedIn"
                        />
                        <div class="o-tag o-tag--sm o-theme--info">
                            <img svg-inline src="@/images/icons/truck-delivery-simple.svg" />
                            <strong>Free Delivery</strong>
                        </div>
                    </div>
                    <div v-if="product?.nonstock" class="u-mt-xxs c-rte c-rte--sm">
                        <p style="line-height: 1">
                            <em>{{ nonstockInStockMessage }}</em>
                        </p>
                    </div>
                </div>
                <div v-if="!isNonStock" class="o-modules__block">
                    <div class="o-callout o-callout--sm o-callout--border-gray o-theme--white">
                        <div class="c-branch-availability" >
                            <div class="c-branch-availability__headline">
                                <h5>Branch Availability</h5>
                            </div>
                            <ul v-if="loggedIn">
                                <li
                                    v-for="store, i in branches"
                                    v-bind:key="`store_${i}`"
                                >
                                    <span v-bind:class="{
                                        // 'mystore': store.warehouseId == shared.user?.my_store_id,
                                        'out-of-stock': !branchStock[store.warehouseId]
                                    }">{{ store.title }} ({{ branchStock[store.warehouseId] ?? "-" }})</span>
                                </li>
                            </ul>
                            <p v-else><em>Log in to see availability</em></p>
                        </div>

                        <div v-if="shared.user?.my_store_label && outOfStockAtMyStore" class="u-mt-xxs">
                            <div class="c-rte c-rte--sm">
                                <h5 class="u-mb-xs" style="font-size: 14px">Out of stock in {{ shared.user.my_store_label }}. Please contact your branch for assistance.</h5>
                                <p class="u-mb-none" style="line-height: 1.2">
                                    <strong>Your Store:</strong> <span data-my-store-name>{{ shared.user.my_store_label }}</span>
                                </p>
                                <p class="u-mb-none" v-if="shared.user?.my_store_manager">
                                    <strong>Manager:</strong> {{ shared.user.my_store_manager.name }} - <a :href="`mailto:${ shared.user.my_store_manager.email }`" class="o-link">{{ shared.user.my_store_manager.email }}</a>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- SUBSTITUTES -->
                <div class="o-modules__block" v-if="substitutes?.length">
                    <h3 class="u-mb-xs">Alternate Products</h3>
                    <ul class="c-product-substitute__list" v-if="substitutes?.length < 2">
                        <li
                            v-for="sub in substitutes"
                            v-bind:key="`substitute_${sub.id}`"
                        >
                            <SubstituteCard :product="sub" :priceString="getProductPriceString(sub)" />
                        </li>
                    </ul>
                    <div class="c-substitutes-slider" v-else>

                        <swiper
                            :slides-per-view="1"
                            :space-between="sliderSettings.spaceBetween"
                            @swiper="onSwiper"
                            @slideChange="onSlideChange"
                            :navigation="sliderSettings.navigation"
                            :pagination="sliderSettings.pagination"
                            :loop="true"
                        >
                            <swiper-slide
                                v-for="sub in substitutes"
                                v-bind:key="`substitute_${sub.id}`"
                            >
                                <SubstituteCard :product="sub" :priceString="getProductPriceString(sub)" />
                            </swiper-slide>
                        </swiper>


                        <div class="c-substitutes-slider__nav">
                            <!-- NAVIGATION -->
                            <div class="swiper-navigation">
                                <div class="swiper-btn-prev swiper-btn-prev--border">
                                    <img svg-inline src="@/images/icons/left-arrow.svg" />
                                </div>
                                <div class="swiper-btn-next swiper-btn-next--border">
                                    <img svg-inline src="@/images/icons/right-arrow.svg" />
                                </div>
                            </div>
                            <!-- PAGINATION -->
                            <div class="swiper-pagination"></div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    </div>
</template>

<script>
import AddToCartButton from './AddToCartButton';
import ImageSlider from '../ImageSlider';
import StockTag from './StockTag';
import Loading from '../Loading';
import AddToProductGroup from '../AddToProductGroup';
import Select from '../Select';
import axios from 'axios';
import {productIsRestricted, userCanAccessProduct} from 'helpers/products';
import { Navigation, Pagination } from 'swiper';
import { Swiper, SwiperSlide } from 'swiper/vue';
import SubstituteCard from './SubstituteCard.vue';

export default {
    props: {
        product: {
            type: Object,
        },
        substitutes: {
            type: Array,
        },
        images: {
            type: Array,
        },
        productData: {
            type: Object,
        },
        branches: {
            type: Array,
        },
        productGroups: {
            type: Array,
        },
        myStore: Object,
        lastOrdered: String,
        shared: Object,
    },

    setup() {
        const onSwiper = (swiper) => {

        };
        const onSlideChange = () => {
            
        };
        return {
            onSwiper,
            onSlideChange,
            modules: [Navigation, Pagination]
        };
    },

    data() {
        return {
            apiBaseUrl: '/api/eclipse/products',
            loggedIn: false,
            price: null,
            priceString: "$ - ",
            quantity: 1,

            totalStock: "-",
            branchStock: {},

            userProductGroups: [],
            userLastOrdered: null,
            lastOrderId: null,

            isLoading: false,


            sliderSettings: {
                navigation: {
                    nextEl: '.c-substitutes-slider .swiper-btn-next',
                    prevEl: '.c-substitutes-slider .swiper-btn-prev'
                },
                pagination: {
                    el: '.c-substitutes-slider .swiper-pagination',
                    clickable: true,
                },
                spaceBetween: 24,
            },

            // used for storing price/stock on any other related products
            loadingDetails: false,
            productDetails: {},

            // message for nonstock items with remaining inventory
            nonstockInStockMessage: "*While supplies last"
        }
    },

    computed: {
        displayPrice() {
            if (!userCanAccessProduct(this.shared?.user, this.product)) return 'Price Unavailable';
            if (productIsRestricted(this.product, this.shared.user?.permission_tags)) return 'Price Unavailable';
            return this.priceString;
        },

        outOfStockAtMyStore() {
            let myStoreId = this.shared.user?.my_store_id;
            if (!myStoreId) return false;

            return !this.branchStock[myStoreId];
        },

        canAccess() {
            if (!this.loggedIn) return false;
            return !!this.shared.user && userCanAccessProduct(this.shared.user, this.product);
        },
        
        isNonStock() {
            if (!this.product?.nonstock) return false;

            // still check if we have inventory left. If 0, it's nonstock
            return this.totalStock == 0;
        },

        addToCartDisabled() {
            if (!this.quantity || this.quantity < 0) return true;
            if (!this.canAccess) return true;
            if (typeof this.price === "string") return true;

            if (this.product?.pricing_uom?.increment && this.quantity % this.product.pricing_uom.increment > 0) return true;

            return false;
        }
    },

    created() {

        // select first uom
        if (this.product.uoms?.length) {
            this.product.pricing_uom = this.product.uoms[0].value;
            this.quantity = this.product?.pricing_uom?.increment ?? 1;
        }

        this.subscribeToEmitter();

        this.loggedIn = this.shared.signedIn;

        if (this.loggedIn) {

            // set last ordered info from props
            this._storeLastOrdered(this.lastOrdered);
            // set product groups and selection from props
            this.userProductGroups = this.productGroups ?? [];

            if (this.productData) {
                this._storeProductData(this.productData);

            } else {
                this.getProductInfo();
            }

            this.getSubstitutePrices();

        }
    },

    mounted() {
        this._makeColumnsSticky();
    },

    methods: {
        async getProductInfo() {
            this.isLoading = true;

            try {
                const {data} = await axios.get(`${this.apiBaseUrl}/price-inventory?productId=${this.product.product_id}`, {
                    ...this.shared.csrf
                });

                if (data) {
                    this._storeProductData(data);
                } else {
                    // log message about needing to log in?
                }

            } catch (err) {

            } finally {
                this.isLoading = false;
            }
        },

        async getSubstitutePrices() {
            // this.isLoading = true;

            if (!this.substitutes?.length) return;

            const ids = this.substitutes.map(s => s.product_id);

            try {
                this.loadingDetails = true;

                const {data} = await axios.get(`${this.apiBaseUrl}/price-inventories?productIds=${ids.join(",")}`, {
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

            } catch (err) {

            } finally {
                this.loadingDetails = false;
            }
        },

        subscribeToEmitter() {
            this.emitter.on('logout', () => {
                this.loggedIn = false;
                this.userLastOrdered = null;
                this.lastOrderId = null;
            });

            this.emitter.on('login', data => {

                // change logged in variable
                this.loggedIn = true;

                // get product groups
                this.getUserProductDetails();

                // get product price & qty info
                this.getProductInfo();

                // get substitute prices
                this.getSubstitutePrices();

            });
        },

        async getUserProductDetails() {
            try {
                const {data} = await axios.get(`/api/product-details/${this.product?.id}`, {
                    ...this.shared.csrf
                });

                // update last ordered
                this._storeLastOrdered(data.lastOrdered);

                // update product groups
                this.userProductGroups = data.productGroups;

                this.$forceUpdate();

            } catch(error) {
                console.error(error);
            } finally {

            }
        },

        resetQuantity() {
            this.quantity = this.product?.pricing_uom?.increment ?? 1;
        },

        getProductPriceString(product) {
            if (!this.loggedIn) return 'Log in to see price';
            if (productIsRestricted(product, this.shared.user?.permission_tags)) return 'Price Unavailable';

            if (this.loadingDetails) return "Loading Price...";

            return this.productDetails[product.product_id]?.priceString ?? "Price Unavailable"
        },

        _getAdminUrl(url) {
            // TODO - connect this to backend somehow
            const prefix = this.shared?.adminUrl ?? '/admin';
            return `${prefix}/${url}`;
        },

        _storeProductData(data) {
            // price
            this.price = data.price ?? null;
            this.priceString = data.priceString ?? "Price Unavailable";

            // branch quantities
            this.branches.forEach(branch => {
                let id = branch.warehouseId ?? 'error';
                this.branchStock[id] = data.branches?.[id]?.qty ?? 0;
            });

            // total quantity
            this.totalStock = data.total ?? 0;

            // update price string based on pricing uom -
            // data priceString ultimately comes from eclipse and has not been reliable.
            this._uomSelected(this.product.pricing_uom);
        },

        _storeLastOrdered(data) {
            this.userLastOrdered = data?.date;
            this.lastOrderId = data?.order_id;
        },

        _uomSelected() {
            // todo get pricing options from Product->getPricesForUoms(price) - expose this route?
            // should get when querying to get a product's price

            if (!this.price || isNaN(this.price) || !this.product?.pricing_uom) return;

            const unitPrice = this.price * (this.product.pricing_uom.qty ?? 1);

            const price = parseFloat(unitPrice).toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
            const unit = this.product.pricing_uom.um;

            this.priceString = price + '/' + unit;

        },

        _makeColumnsSticky() {
            if (this.isNonStock) return;
            if (!this.substitutes?.length) return;

            let columnContainer = document.querySelector('.o-product-page__images');
            columnContainer.classList.add('is-sticky');
        }
    },

    components: {
        AddToCartButton,
        AddToProductGroup,
        ImageSlider,
        Loading,
        Select,
        StockTag,
        SubstituteCard,
        Swiper,
        SwiperSlide
    }

}
</script>
<template>
    <div class="c-product-slider" :style="`--slider-cols: ${responsiveCols}; --slider-gap: ${settings.spaceBetween}px`">
        <div class="c-product-slider__slider">
            <swiper
                :slides-per-view="responsiveCols"
                :slides-per-group="responsiveCols"
                :space-between="settings.spaceBetween"
                @swiper="onSwiper"
                @slideChange="onSlideChange"
                :navigation="settings.navigation"
            >
                <swiper-slide
                    v-for="(product, i) in products"
                    v-bind:key="i"
                >
                    <ProductCard
                        v-if="product.product_id && display == 'details'"
                        :product="product"
                        :stock="productDetails[product.product_id]?.total"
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
                </swiper-slide>
                <swiper-slide
                    v-for="slide in placeholders"
                    v-bind:key="`ph_${slide}`"
                ></swiper-slide>
            </swiper>
        </div>

        <div class="c-product-slider__nav">
            <div class="swiper-navigation">
                <div class="swiper-btn-prev swiper-btn-prev--border">
                    <img svg-inline src="@/images/icons/left-arrow.svg" />
                </div>
                <div class="swiper-btn-next swiper-btn-next--border">
                    <img svg-inline src="@/images/icons/right-arrow.svg" />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import ProductCard from './ProductCard.vue';
import ProductLink from './ProductLink.vue';
import axios from 'axios';
import { Navigation } from 'swiper';
import { Swiper, SwiperSlide } from 'swiper/vue';

export default {
    props: {
        cols: {
            type: Number,
            default: 4
        },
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
            responsiveCols: 4,

            settings: {
                navigation: {
                    nextEl: '.c-product-slider .swiper-btn-next',
                    prevEl: '.c-product-slider .swiper-btn-prev'
                },
                spaceBetween: 24,
            },
        }
    },
    computed: {
        placeholders() {
            const num = (this.cols - this.products.length % this.cols) % this.cols;
            return [...Array(num).keys()];
        },
    },
    setup() {
        const onSwiper = (swiper) => {

        };
        const onSlideChange = () => {
            
        };
        return {
            onSwiper,
            onSlideChange,
            modules: [Navigation]
        };
    },
    created() {
        this._setResponsiveCols();
        this.loggedIn = this.shared.signedIn;
        this.subscribeToEmitter();
        this.getProductDataByGroup();

        window.addEventListener('resize', this._setResponsiveCols, {
            passive: true
        });
    },
    methods: {

        subscribeToEmitter() {
            this.emitter.on('logout', () => {
                this.loggedIn = false;
            });

            this.emitter.on('login', data => {
                this.loggedIn = true;
                this.getProductDataByGroup();
            });
        },

        async getAllProductData() {
            const ids = this.products.map(prod => prod.product_id).filter(id => !this.productDetails[id]);
            await this.getProductData(ids);                
        },

        async getProductDataByGroup() {
            const ids = this.products.map(prod => prod.product_id).filter(id => !this.productDetails[id]);

            while (ids.length) {
                let groupIds = ids.splice(0, this.cols);
                await this.getProductData(groupIds);                
            }
        },

        async getProductData(ids) {
            try {
                if (!ids.length) return;
                if (!this.loggedIn) return;

                this.loadingProductData = true;

                const {data} = await axios.get(`${this.apiBaseUrl}?productIds=${ids.join(",")}`, {
                    ...this.shared.csrf,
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

        _setResponsiveCols() {
            if (screen.width < 400) {
                this.responsiveCols = 1;
                return;
            }
            if (screen.width < 600) {
                this.responsiveCols = Math.min(this.cols, 2);
                return;
            }
            if (screen.width < 850) {
                this.responsiveCols = Math.min(this.cols, 3);
                return;
            }

            this.responsiveCols = this.cols;
        }

    },
    components: {
        ProductCard,
        ProductLink,
        Swiper,
        SwiperSlide
    }
}
</script>
<template>
    <div
        class="c-product-listing c-product-listing--details"
        :class="productClass"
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
                    :srcset="product.image.srcset || undefined"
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

        <div class="c-product-listing__details">
            <span class="c-product-listing__id">MC#: {{ product.product_id }}</span>
            <!-- <p class="c-product-listing__description">
                {{ truncate(product.description) }}
            </p>             -->
        </div>
        <div class="c-add-to-cart-block">
            <div v-if="!isNonStock" class="c-add-to-cart-block__row u-mb-sm">
                <label class="c-add-to-cart-block__qty">
                    <span>Qty</span>
                    <input type="number" v-model="quantity" min="1" :aria-label="'Quantity for ' + product.title" />
                </label>
                <p
                    v-if="!loggedIn"
                    class="c-add-to-cart-block__loadingPrice"
                >Log in to see pricing</p>
                <template v-else-if="isLoading" >
                    <h4 class="c-add-to-cart-block__loadingPrice u-mr-xxs">Loading price </h4>
                    <Loading type="ellipse" size="28px" />
                </template>
                <h4
                    v-else
                    class="c-add-to-cart-block__price"
                >{{ priceString }}</h4>
            </div>
            <div class="c-add-to-cart-block__row u-mb-xxs">
                <AddToCartButton
                    :product="product"
                    :qty="quantity"
                    :csrf="this.shared.csrf"
                    @updateCart="$emit('update-cart', $event); quantity = selectedUom?.increment ?? 1;"
                    :loggedIn="loggedIn"
                    :userPermissionTags="shared.user?.permission_tags"
                    :nonstock="isNonStock"
                    :disabled="addToCartDisabled"
                />
            </div>
            <div class="c-add-to-cart-block__row">
                <div class="o-tag-group o-tag-group--row">
                    <StockTag
                        v-if="!isNonStock"
                        :isLoading="isLoading"
                        :stock="stock"
                        :stockDetails="stockDetails"
                        :loggedIn="loggedIn"
                        :theme="tagTheme"
                        :shared="shared"
                    />
                    <a
                        v-else
                        :class="`o-tag o-tag--sm o-theme--info${tagTheme ? '-' + tagTheme : ''}`"
                        :href="product.url"
                    >
                        <span>View Alternates</span>
                    </a>
                    <!-- <div :class="`u-hide-mobile-down o-tag o-tag--sm o-theme--info${tagTheme ? '-' + tagTheme : ''}`">
                        <img svg-inline src="@/images/icons/truck-delivery-simple.svg" />
                        <span>Free Delivery</span>
                    </div> -->
                </div>
            </div>

        </div>
    </div>
</template>

<script>
    import sanitizeHtml from 'sanitize-html';
    import Loading from '../Loading';
    import AddToCartButton from './AddToCartButton';
    import StockTag from './StockTag';
    import {productIsRestricted} from 'helpers/products';

    export default ({
        name: "Product Listing",
        data() {
            return {
                apiBaseUrl: '/api/eclipse/products',
                quantity: 1,
                selectedUom: null,
            };
        },
        props: {
            product: {
                type: Object,
                required: true,
            },
            productClass: {
                type: String,
                required: false,
            },
            stock: {
                type: String,
                required: false,
                default: null,
            },
            stockDetails: {
                type: Object,
                required: false,
                default: () => {
                    return null;
                }
            },
            // price: {
            //     type: String,
            //     required: false,
            //     default: null,
            // },
            priceData: {
                type: Object,
                required: false,
                default: () => {
                    return {};
                },
            },
            loggedIn: {
                type: Boolean,
                default: false,
            },
            tagTheme: {
                type: String,
                default: null,
            },
            imageSizes: {
                type: String,
                default: "300px"
            },
            isLoading: {
                type: Boolean,
                default: false,
            },
            shared: Object,
        },
        computed: {
            priceString() {
                if (
                    !this.priceData?.price
                    || this.priceData.price == "N/A"
                    || productIsRestricted(this.product, this.shared.user?.permission_tags)
                ) {
                    return 'Price Unavailable';
                }

                if (typeof this.priceData?.price === "string") return this.priceData.price;

                const unitQty = this.selectedUom?.qty ?? 1;
                const pricePerUnit = this.priceData.price * unitQty;
                const formattedPrice = this.formatPrice(pricePerUnit);

                return `${formattedPrice}/${this.selectedUom?.um ?? this.priceData?.unit ?? 'ea'}`;
            },
        
            isNonStock() {
                if (!this.product?.nonstock) return false;

                // still check if we have inventory left. If 0, it's nonstock
                return this.stock == 0;
            },

            addToCartDisabled() {
                if (!this.quantity || this.quantity < 0) return true;
                if (typeof this.priceData?.price === "string") return true;

                if (this.product?.pricing_uom?.increment && this.quantity % this.product.pricing_uom.increment > 0) return true;

                return false;
            }
        },
        watch: {
            // InstantSearch hydrates uoms after mount via price-inventories; apply when they arrive.
            'product.uoms': {
                handler(uoms) {
                    this.applySelectedUom(uoms?.[0]?.value, true);
                },
                deep: true,
            },
            'product.pricing_uom'(pricingUom) {
                if (!this.product.uoms?.length) {
                    this.applySelectedUom(pricingUom, true);
                }
            },
        },
        created() {
            this.applySelectedUom(
                this.product.uoms?.[0]?.value ?? this.product.pricing_uom ?? null,
                true
            );
        },
        methods: {
            applySelectedUom(uom, resetQuantity = false) {
                if (uom && (uom.um != null || uom.unit != null)) {
                    this.selectedUom = {
                        um: String(uom.um ?? uom.unit ?? 'ea'),
                        qty: Math.max(1, Number(uom.qty) || 1),
                        increment: Math.max(1, Number(uom.increment) || 1),
                    };
                    // Keep ATC / validation in sync (ProductCard uses pricing_uom for increment checks)
                    if (this.product) {
                        this.product.pricing_uom = this.selectedUom;
                    }
                } else if (!this.selectedUom) {
                    this.selectedUom = {
                        increment: 1,
                        qty: 1,
                        um: 'ea',
                    };
                }

                if (resetQuantity) {
                    this.quantity = this.selectedUom?.increment ?? 1;
                }
            },

            truncate(str, len = 175) {
                if (!str) return str;

                let clean = sanitizeHtml(str, {
                    allowedTags: []
                });

                if (clean.length > len) {
                    clean = clean.slice(0, len) + ' [...]';
                }

                return clean;
            },

            formatPrice(price) {
                return parseFloat(price).toLocaleString("en-US", {
                    style: "currency",
                    currency: "USD"
                });
            },
        },
        components: {
            AddToCartButton,
            Loading,
            StockTag
        }
    })

</script>
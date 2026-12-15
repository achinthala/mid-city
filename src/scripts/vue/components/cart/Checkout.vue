<template>
    <div class="u-mb-md">
        <h1>Checkout</h1>
    </div>

    <form
        class="c-checkout"
        action=""
        method="POST"
        @submit.prevent="submitOrder"
        :disabled="submitDisabled"
    >
        <div style="flex: 1 3 auto">
            <ShippingInfoForm
                :formData="orderData"
                :addressOptions="userData?.shippingAddresses"
                :canEditAddress="userData?.canEditShippingInfo"
                :orderStatusOptions="orderStatusOptions"
                :shippingMethods="shippingMethods"
                @getTaxRate="recalculateTaxRate()"
            />
            <div class="c-checkout__btn-spacer"></div>
        </div>
        <div class="c-checkout__sidebar">
            
            <PriceChangeNotification
                :cart="cart"
                :shared="shared"
                class="u-mb-sm"
            />

            <div class="c-checkout__sidebar-section u-mb-sm">
                <h2 class="u-mb-sm">Order Summary</h2>
                <table class="c-checkout__summary-table">
                    <tr>
                        <td>Subtotal</td>
                        <td>{{ formatPrice(subtotal) }}</td>
                    </tr>
                    <tr>
                        <td>Shipping</td>
                        <td>FREE</td>
                    </tr>
                    <tr>
                        <td>Estimated Tax</td>
                        <td>
                            <Loading v-if="gettingTaxRate" size="14px" />
                            <template v-else>{{ formatPrice(estTax) }}</template>
                        </td>
                    </tr>
                    <tr v-if="total != subtotal" class="u-hide-tablet-up">
                        <td><strong>Total</strong></td>
                        <td>
                            <Loading v-if="gettingTaxRate" size="14px" />
                            <template v-else><strong>{{ formatPrice(total) }}</strong></template>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- MOBILE ONLY - second submit button when stacked -->
            <button
                class="o-btn u-mb-md u-w-full u-hide-tablet-up"
                style="min-width: 200px"
                v-bind:class="{
                    disabled: submitDisabledStyle
                }"
                :disabled="submitDisabled"
                type="submit"
            >
                <Loading v-if="orderSubmitLoading" type="ellipse" size="1em" />
                <template v-else>{{ submitButtonText }}</template>
            </button>

            <div class="c-checkout__sidebar-section">
                <div class="u-mb-sm u-flex u-justify-between u-items-baseline">
                    <h2 class="u-inline-block u-mr-md">{{ cart?.length }} Items</h2>
                    <strong class="u-inline-block">{{ formatPrice(total) }}</strong>
                </div>

                <div class="c-checkout__product" v-for="(item, i) in cart">
                    
                    <div class="c-checkout__product-image">
                        <a class="o-product-image" :href="item.product.url">
                            <img
                                class="o-table__productImage"
                                :src="item.product.image.src"
                                :srcset="item.product.image.srcset"
                                :alt="item.product.image.alt"
                                sizes="200px"
                            >
                        </a>
                    </div>
                    <div class="c-checkout__product-details">
                        <h4><a :href="item.product.url">{{ item.product.title }}</a></h4>
                        <p>
                            <template v-if="item.product.model_number">
                                <span style="white-space: nowrap;">
                                    <strong>Model#: </strong>
                                    <span>{{ item.product.model_number }}</span>
                                </span>
                                <span class="divider-mobile-up"> | </span>
                            </template>
                            <span style="white-space: nowrap;">
                                <strong>MC#: </strong>
                                <span>{{ item.product.product_id }}</span>
                            </span>
                        </p>
                        <p>
                            <span style="white-space: nowrap;">
                                <strong>Qty: </strong>
                                <span>{{ item.qty }}</span>
                            </span>
                            <span class="divider"> | </span>
                            <span style="white-space: nowrap;">
                                <strong>Unit: </strong>
                                <span>{{ item.pricing_uom?.um }}</span>
                            </span>
                        </p>
                        <p v-if="item.note"><strong>Note:</strong> {{item.note}}</p>
                        <p class="u-mt-xs u-text-right"><strong>{{ getTotalPriceString(item) }}</strong></p>
                    </div>
                </div>
            </div>

            <div class="c-rte c-rte--sm u-mt-xs c-shipping-info-form" v-if="requireEquipmentCompatibilityVerification">
                <div class="c-shipping-info-form__input u-mb-xxs">
                    <span class="required">Purchase Acknowledgement</span>
                    <p style="line-height: 1.25; font-size: 12px; margin-bottom: 5px;">{{ equipmentCompatibilityVerificationMessage }}</p>
                </div>
                <SingleCheckbox
                    v-model:value="acknowledgeCompatibility"
                    label="I have read and agree to theses terms"
                    name="acknowledgeCompatibility"
                    :required="true"
                    :small="true"
                />
            </div>

            <button
                class="o-btn u-mt-xs u-w-full"
                style="min-width: 200px"
                v-bind:class="{
                    disabled: submitDisabledStyle
                }"
                :disabled="submitDisabled"
                type="submit"
            >
                <template v-if="!orderSubmitLoading">{{ submitButtonText }}</template>
                <Loading v-else type="ellipse" size="1em" />
            </button>

            <div v-if="errorMessage" class="u-my-sm">
                <p class="o-message o-message--error" v-html="errorMessage"></p>
            </div>
        </div>
    </form>

</template>

<script>
import axios from 'axios';
import Loading from '../Loading';
import ShippingInfoForm from './ShippingInfoForm';
import PriceChangeNotification from './PriceChangedNotification';
import SingleCheckbox from '../SingleCheckbox';

export default {
    props: {
        initialCart: {
            type: Array,
            default() {
                return [];
            }
        },
        productErrors: Object,
        userData: Object,
        taxRate: Number,
        isTaxExempt: Boolean,
        requireEquipmentCompatibilityVerification: Boolean,
        equipmentCompatibilityVerificationMessage: String,
        orderStatusOptions: Array,
        shippingMethods: Array,
        shared: Object,
    },
    data() {
        return {
            apiBaseUrl: '/api/commerce',

            cart: [],
            cartChanged: false,
            savingChanges: false,
            orderSubmitLoading: false,
            orderWasSubmitted: false,
            gettingTaxRate: false,
            expired: false,
            orderData: {
                shipping_address: {
                    shippingName: '',
                    street1: '',
                    street2: '',
                    city: '',
                    state: '',
                    zip: '',
                    country: '',
                    shipToId: '',
                },
                phone: '',
                email: '',
                note: '',
            },
            currentTaxRate: 0,
            errorMessage: null,
            watchShippingAddress: false,

            acknowledgeCompatibility: false,
        }
    },
    computed: {
        subtotal() {
            return this.cart.reduce((sum, next) => sum + this.getTotalPrice(next), 0);
        },
        estTax() {
            return this.currentTaxRate * this.subtotal;
        },
        total() {
            return this.subtotal + this.estTax;
        },

        submitDisabled() {
            if (this.requireEquipmentCompatibilityVerification && !this.acknowledgeCompatibility) return true;
            
            return this.orderSubmitLoading || this.orderWasSubmitted || this.gettingTaxRate || this.expired;
        },

        submitDisabledStyle() {
            if (this.requireEquipmentCompatibilityVerification && !this.acknowledgeCompatibility) return true;

            return this.expired;
        },

        submitButtonText() {
            if (this.expired) return "Refresh Required";
            return this.orderWasSubmitted ? "Success!" : "Submit Order";
        },

        orderSubmitData() {
            const {shipping_address, ...data} = this.orderData;

            let supportedStatuses = ['ShipWhenSpecified', 'CallWhenSpecified'];
            if (!data.orderStatus || !supportedStatuses.includes( data.orderStatus )) {
                delete data.requiredDate;
            }

            const params = {
                ...data,
                ...shipping_address,
                acknowledgeCompatibility: this.acknowledgeCompatibility,
            };

            return params;
        },
    },
    created() {
        this.currentTaxRate = this.taxRate ?? 0;
        this.cart = [...this.initialCart];
        this.orderData = {
            ...this.orderData,
            shipping_address: {
                ...(this.userData?.shippingAddress ?? {}),
                shippingName: this.userData?.accountName
            },
            phone: this.userData?.phone,
            email: this.userData?.email,
        }
        
        this._processCartErrors();

        this.subscribeToEmitter();
    },
    mounted() {
        // set popup to happen at midnight
        this._scheduleCartExpirationMessage();
    },
    methods: {
        subscribeToEmitter() {
            this.emitter.on('logout', () => {
                // redirect to home
                window.location.href="/";
            });
        },

        formatPrice(price) {
            return parseFloat(price).toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
        },
        getUnitPrice(item) {
            return item.price_options[item.pricing_uom.um] ?? item.price;
        },
        getTotalPrice(item) {
            return this.getUnitPrice(item) * item.qty;
        },
        getTotalPriceString(item) {
            const total = this.getTotalPrice(item);
            return this.formatPrice(total);
        },

        async recalculateTaxRate() {
            if (this.isTaxExempt) return;

            this.gettingTaxRate = true;

            try {

                let queries = {};
                console.log(this.orderData?.shippingMethod);

                if (this.orderData?.shippingMethod?.toLowerCase().startsWith('will call') || this.orderData?.shippingMethod?.toLowerCase().startsWith('leave on dock')) {
                    queries.branch_id = this.userData?.store?.warehouseId ?? 1;
                } else {
                    queries = {
                        city: this.orderData.shipping_address?.city,
                        state: this.orderData.shipping_address?.state,
                        zip: this.orderData.shipping_address?.zip,
                        country: this.orderData.shipping_address?.country,
                    };
                }
                const queryString = Object
                    .keys(queries)
                    .filter(key => !!queries[key])
                    .map(key => `${key}=${queries[key]}`)
                    .join('&');
                
                const {data} = await axios.get(`${this.apiBaseUrl}/tax-rates/lookup?${queryString}`, {
                    ...this.shared.csrf,
                });

                if (data.tax_rate) {
                    this.currentTaxRate = data.tax_rate;
                }

            } catch (error) {
                console.error(error);
            } finally {
                this.gettingTaxRate = false;
            }
        },

        async submitOrder() {
            this.orderSubmitLoading = true;
            this.errorMessage = null;
            
            try {
                const {data} = await axios.post(`${this.apiBaseUrl}/orders`, {
                    ...this.shared.csrf,
                    ...this.orderSubmitData,
                });
                this.orderWasSubmitted = true;

                // Fire GA4 purchase event before redirect
                const ga4Purchase = data?.data?.ga4Purchase;
                if (ga4Purchase && typeof window.gtag === 'function') {
                    window.gtag('event', 'purchase', {
                        transaction_id: ga4Purchase.transaction_id,
                        value: ga4Purchase.value,
                        tax: ga4Purchase.tax,
                        shipping: ga4Purchase.shipping,
                        currency: ga4Purchase.currency || 'USD',
                        items: ga4Purchase.items || [],
                    });
                }

                window.location.href = '/my-account';
                
            } catch(err) {
                console.error(err);
                console.log(err.response?.data?.error ?? 'We encountered an error');
                this.errorMessage = err.response?.data?.error ?? 'We encountered an error submitting your order.';
            } finally {
                this.orderSubmitLoading = false;
            }
        },


        _processCartErrors() {
            console.log(this.productErrors);
            const products = Object.values(this.productErrors ?? {});

            // no errors
            if (!products.length) return;

            const removedItems = products.reduce((productNames, errors) => {
                errors.forEach(error => {
                    if ('product removed from cart' == error.code) {
                        productNames.push(error.message);
                    }
                });
                return productNames;
            }, []);

            // no removed item errors
            if (!removedItems.length) return;

            // product errors exist - update cart qty
            const cartSize = this.cart.reduce((qty, row) => qty + row.qty, 0);
            this.emitter.emit('setCartQty', cartSize);

            // show errors
            removedItems.unshift("");
            this.errorMessage = `The following products are have been removed from your cart: ${removedItems.join("<br>&nbsp;-&nbsp;")}`;
        },

        _scheduleCartExpirationMessage() {
            // set time constants for easy calculations
            const minute = 1000 * 60;
            const hour = 60 * minute;
            const day = 24 * hour;

            // Get current date based in Eastern timezone, where Mid-City is located
            const now = new Date();
            const easternTimeZone = 'America/New_York';
            const localNow = new Date(now.toLocaleString('en-US', { timeZone: easternTimeZone }));

            const timezoneOffset = localNow.getTimezoneOffset() * minute;
            
            // getTime gets ms since epoch - Jan 1 1970 UTC
            // divide by (ms in day), subtract from a full day to get remainder to midnight
            // add time zone offset from Mid-City location
            const timeUntilMidnight = day - ((localNow.getTime() - timezoneOffset) % day);

            const vm = this;
            setTimeout(function() {
                console.log(`cart expired ${new Date()}`);
                vm.expired = true;
                alert("Your cart has expired - a refresh is required");
            }, timeUntilMidnight);
        }
    },
    components: {
        Loading,
        ShippingInfoForm,
        SingleCheckbox,
        PriceChangeNotification,
    }
}
</script>
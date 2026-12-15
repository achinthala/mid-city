<template>
    <div class="u-mb-sm" style="display: flex; justify-content: space-between; align-items: center;">
        <h1>Cart</h1>
        <button
            v-if="cart.length"
            class="o-btn"
            @click="clearCart"
        >
            Empty Cart
        </button>
    </div>

    <div v-if="flashError" class="u-mb-sm">
        <div class="c-flash c-flash--error" v-html="flashError"></div>
    </div>

    <PriceChangeNotification
        :cart="cart"
        :shared="shared"
    />

    <div v-if="!cart.length" class="u-pt-md u-pb-lg u-px-sm">
        <p class="u-text-center">Your cart is empty.</p>
        <div v-if="errorMessage" class="u-mt-lg">
            <p class="o-message o-message--error" v-html="errorMessage"></p>
        </div>
    </div>
    <div v-else class="c-cart">

        <div class="c-cart__discardChangesContainer">
            <button
                v-if="(cartChanged && !savingChanges)"
                class="c-cart__discardChangesButton"
                @click="discardChanges"
            >
                Discard Changes
            </button>
        </div>

        <div class="c-cart__table">
            <div class="o-table">
                <div class="o-table__tHead u-hide-desktop-down">
                    <div class="o-table__col" data-col="product">Product</div>
                    <div class="o-table__col" data-col="note">Note</div>
                    <div class="o-table__col" data-col="stock">Available</div>
                    <div class="o-table__col" data-col="qty">Qty</div>
                    <div class="o-table__col" data-col="unitSelect">Unit</div>
                    <div class="o-table__col" data-col="unitPrice">Unit Price</div>
                    <div class="o-table__col" data-col="totalPrice">Total Price</div>
                    <div class="o-table__col" data-col="delete"></div>
                </div>
                <div class="o-table__tBody">
                    <div
                        v-for="(item, i) in cart"
                        v-bind:key="`cart_item_${i}`"
                        class="o-table__row"
                        v-bind:class="{
                            'o-table__row--delete': item.remove
                        }"
                    >
                        <div class="o-table__col" data-col="product">
                            <div class="u-mr-sm o-table__productImage">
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
                            <div class="o-table__productTitle">
                                <h3><a :href="item.product.url">{{ item.product.title }}</a></h3>
                                <p>
                                    <template v-if="item.product.model_number">
                                        <span style="white-space: nowrap;">
                                            <strong>Model#: </strong>
                                            <span>{{ item.product.model_number }}</span>
                                        </span>
                                        <span class="divider u-hide-mobile-lg-down"> | </span>
                                    </template>
                                    <span style="white-space: nowrap;">
                                        <strong>MC#: </strong>
                                        <span>{{ item.product.product_id }}</span>
                                    </span>
                                </p>
                                <p v-if="getQtyMessage(item)" style="font-size: 12px;">{{ getQtyMessage(item) }}</p>
                            </div>
                        </div>
                        <div class="o-table__col" data-col="note">
                            <label>
                                <strong class="u-hide-desktop-up u-mr-xxs">Note:</strong>
                                <input
                                    type="text"
                                    autocomplete="off"
                                    class="o-table__input u-px-xxs"
                                    v-model="item.note"
                                    :aria-label="'Note for ' + item.product.title"
                                    @input="cartChanged = true"
                                />
                            </label>
                        </div>
                        <div class="o-table__col" data-col="stock">
                            <strong class="u-hide-desktop-up u-mr-xxs">Available:</strong>
                            {{ item.stock ?? 10 }}
                        </div>
                        <div class="o-table__col" data-col="qty">
                            <label>
                                <strong class="u-hide-desktop-up u-mr-xxs">Qty:</strong>
                                <input
                                    class="o-table__input"
                                    type="number"
                                    min="0"
                                    step="1"
                                    v-model="item.qty"
                                    :aria-label="'Quantity for ' + item.product.title"
                                    @input="cartChanged = true"
                                    @focusout="validateQty(item)"
                                >
                            </label>
                        </div>
                        <div class="o-table__col" data-col="unitSelect">
                            <strong class="u-hide-desktop-up u-mr-xxs">Unit:</strong>
                            <Select
                                v-if="item.product.uoms?.length > 1"
                                class="o-select--sm"
                                :options="item.product.uoms"
                                v-model:value="item.pricing_uom"
                                key-for-selected-value="um"
                                @change="cartChanged = true"
                            />
                            <template v-else>{{ item.product.uoms[0]?.label }}</template>
                        </div>
                        <div class="o-table__col" data-col="unitPrice">
                            {{ getUnitPriceString(item) }}
                            <em v-if="item.priceDidChange" class="c-cart__price-changed-note">*price updated!</em>
                        </div>
                        <div class="o-table__col" data-col="totalPrice">
                            <strong class="u-hide-desktop-up u-mr-xxs">Total:</strong>
                            {{ getTotalPriceString(item) }}
                        </div>
                        <div class="o-table__col" data-col="delete">
                            <Loading v-if="item.isDeleting" size="22px" />
                            <button
                                v-else-if="!item.remove"
                                class="o-table__deleteButton"
                                :aria-label="'Remove ' + item.product.title + ' from cart'"
                                @click="removeItem(item)"
                            ></button>
                        </div>
                                                        
                    </div>   

                </div>

            </div>
        </div>

        <div v-if="errorMessage" class="u-my-sm">
            <p class="o-message o-message--error" v-html="errorMessage"></p>
        </div>
        <div class="c-cart__bottom u-mt-md">
            <div class="c-cart__buttons">
                <button
                    v-if="cartChanged"
                    class="o-btn"
                    style="min-width: 200px"
                    :disabled="savingChanges"
                    @click="saveChanges"
                >
                    <template v-if="savingChanges">Saving...</template>
                    <template v-else>Update Cart</template>
                </button>
                <a
                    v-else
                    class="o-btn"
                    v-bind:class="{
                        disabled: !userCanSubmitOrders
                    }"
                    :disabled="!userCanSubmitOrders"
                    style="min-width: 200px"
                    href="/checkout"
                >Checkout</a>
                <div>
                    <CreateGroupFromProductsButton
                        :items="cart"
                        :newGroupName="newGroupName"
                        :newGroupDescription="newGroupDescription"
                        :private="true"
                        :csrf="this.shared.csrf"
                        style="min-width: 200px"
                    />
                </div>
            </div>
            <div class="c-cart__summary">
                <h2 class="u-mb-sm">Order Summary</h2>
                <table>
                    <tr>
                        <td>Subtotal</td>
                        <td>{{ subtotalFormatted }}</td>
                    </tr>
                    <tr>
                        <td>Shipping</td>
                        <td>FREE</td>
                    </tr>
                    <!-- <tr>
                        <td>Estimated Tax</td>
                        <td>{{ estTax }}</td>
                    </tr> -->
                    <tr>
                        <td colspan="2"><em>Taxes calculated at checkout</em></td>
                    </tr>
                </table>
            </div>
        </div>

    </div>
</template>

<script>
import axios from 'axios';
import Loading from '../Loading'
import Select from '../Select.vue';
import PriceChangeNotification from './PriceChangedNotification';
import CreateGroupFromProductsButton from '../products/CreateGroupFromProductsButton';
import { qtyConstraintMessage } from 'helpers/products';

export default {
    props: {
        initialCart: {
            type: Array,
            default() {
                return [];
            }
        },
        productErrors: Object,
        taxRate: Number,
        shared: Object,
        userCanSubmitOrders: {
            type: Boolean,
            default: false,
        },
        flashError: String,
    },
    data() {
        return {
            savedCart: [],
            cart: [],
            cartChanged: false,
            savingChanges: false,
            orderSubmitLoading: false,
            note: '',
            // shipping_address: '',
            errorMessage: null,
        }
    },
    computed: {
        subtotal() {
            return this.cart.reduce((sum, next) => {
                const unitPrice = this.getUnitPrice(next);
                return sum + (unitPrice * next.qty);
            }, 0);
        },
        subtotalFormatted() {
            return this.formatPrice(this.subtotal);
        },
        // estTax() {
        //     return this.formatPrice(this.taxRate * this.subtotal);
        // },

        newGroupName() {
            const username = this.shared.user?.username;
            const now = new Date();
            const createdAt = now.toLocaleString('default', {
                dateStyle: "medium",
                timeStyle: "short"
            });

            return `Cart - ${ username } ${ createdAt }`;
        },

        newGroupDescription() {
            return `User cart for ${this.shared.user?.username}`
        }
    },
    created() {
        this.savedCart = JSON.parse( JSON.stringify(this.initialCart) );
        this.cart = [...this.initialCart];

        this.cart = this.cart.map((item, i) => ({
            ...item,
            original_unit: item.pricing_uom?.um
        }))

        console.log(this.cart);

        this._processCartErrors();
        
        this.subscribeToEmitter();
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
        getUnitPriceString(item) {
            const unitPrice = this.getUnitPrice(item);
            return `${ this.formatPrice(unitPrice) }/${ item.pricing_uom.um }`;
        },
        getTotalPriceString(item) {
            const unitPrice = this.getUnitPrice(item);
            return this.formatPrice(unitPrice * item.qty);
        },

        async removeItem(item) {
            try {
                item.isDeleting = true;
                const newCart = await this.updateCart([{
                    id: item.id,
                    unit: item.original_unit,
                    qty: 0
                }]);
                item.isDeleting = false;

                this._syncCartDisplay(newCart.items);

            } catch(error) {
                item.isDeleting = false;
            } finally {
            }
        },

        async saveChanges() {
            try {
                this.savingChanges = true;
                const newCart = await this.updateCart(this.cart.map(item => ({
                    id: item.id,
                    unit: item.original_unit,
                    qty: item.qty,
                    note: item.note,
                    pricing_uom: item.pricing_uom,
                })));
                this.cartChanged = false;

                this._syncCartDisplay(newCart.items);


            } catch (error) {
                
            } finally {
                this.savingChanges = false;
            }
        },

        discardChanges() {
            this.cart = JSON.parse( JSON.stringify(this.savedCart) );
            this.cartChanged = false;
        },

        async clearCart() {
            try {
                const {data} = await axios.post('/api/commerce/cart/delete', {
                    ...this.shared.csrf,
                });
                if (data.success) {
                    this.cart = [];
                    this.emitter.emit('setCartQty', 0);
                }
            } catch(err) {
                console.error(err);
            } finally {

            }
        },

        async updateCart(items) {
            try {
                const {data} = await axios.post('/api/commerce/cart', {
                    ...this.shared.csrf,
                    items
                });
                return data;
            } catch(err) {
                console.error(err);
            } finally {

            }
        },


        validateQty(item) {
            if (!item.qty && item.qty !== 0) {
                item.qty = 0;
            }

            const increment = item?.pricing_uom?.increment ?? 1;
            if (increment <= 1) return;

            if ((item.qty % increment) != 0) {
                item.qty += (increment - item.qty % increment);
            }
        },

        getQtyMessage(item) {
            return qtyConstraintMessage(item?.pricing_uom?.increment);
        },

        _syncCartDisplay(newCart) {
            // const idsToKeep = newCart.map(item => item.id);

            const uomsById = {};
            newCart.forEach(item => {
                uomsById[item.id] = [
                    ...(uomsById[item.id] ?? []),
                    item.pricing_uom.um
                ];
            });

            this.cart.forEach(item => {
                item.original_unit = item.pricing_uom?.um;
                if (!uomsById[item.id]?.includes(item.pricing_uom.um)) {
                    item.remove = true;
                }
            });

            this.savedCart =  JSON.parse( JSON.stringify(this.cart) );


            setTimeout(() => {
                // remove deleted items
                this.cart = this.cart.filter(item => !item.remove);
                this.emitter.emit('setCartQty', this.cart.reduce((total, item) => (total + item.qty), 0));
            }, 500);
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
            this.errorMessage = `The following products have been removed from your cart: ${removedItems.join("<br>&nbsp;-&nbsp;")}`;
        },
    },
    components: {
    Loading,
    Select,
    PriceChangeNotification,
    CreateGroupFromProductsButton
}
}
</script>
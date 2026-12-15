<template>
    <button
        ref="button"
        class="o-btn"
        @click="addToCart"
        :disabled="disabled || !loggedIn || loading"
        v-bind:class="{
            disabled: disabled || !loggedIn
        }"
    >
        <Loading v-if="loading" size="12px" />
        <template v-else-if="loggedIn">{{ label }}</template>
        <template v-else>Log in to access cart</template>
    </button>
    <p v-if="_currentMessages.success" class="o-message o-message--success">{{ _currentMessages.success }}</p>
    <p v-if="_currentMessages.error" class="o-message o-message--error">{{ _currentMessages.error }}</p>
</template>

<script>

import Loading from '../Loading';
import axios from 'axios';

export default {
    props: {
        items: {
            type: Array,
            required: true
        },
        label: {
            type: String,
            required: false,
            default: "Add to Cart",
        },
        csrf: Object,
        disabled: {
            type: Boolean,
            required: false,
            default: false,
        },
        loggedIn: {
            type: Boolean,
            required: false,
            default: true,
        },
        // which messages, if any, should display in the component?
        showMessages: {
            type: [Boolean, Array],
            required: false,
            default: false,
        },
        // optional message overrides
        messages: {
            type: Object,
            required: false,
            default: () => {
                return {};
            }
        }
    },
    data() {
        return {
            apiUrl: 'api/commerce/cart/add-multiple',
            loading: false,

            defaultMessages: {
                success: "Added to cart!",
                error: "Could not add items to cart.",
            },
            _currentMessages: {}
        }
    },
    computed: {
        formattedItems() {
            return this.items
                .map(item => ({
                    id: item.id,
                    productId: item.productId ?? item.product_id ?? null,
                    qty: item.qty ?? item.quantity,
                    note: item.note ?? null,
                    unit: item.unit,
                }))
                .filter(item => item.id);
        },
        useMessages() {
            if (this.showMessages === false) return {};
            const showAll = this.showMessages === true;
            return {
                success: showAll ?? this.showMessages.includes('success'),
                error: showAll ?? this.showMessages.includes('error'),

                successWithErrors: showAll ?? this.showMessages.includes('successWithErrors'),
            }
        },
    },
    watch: {
        loading(val, prev) {
            this.$emit('loading', val);
        }
    },
    created() {

    },
    methods: {
        async addToCart() {
            if (this.disabled || !this.loggedIn || this.loading) return;

            this.clearMessages();
            this.$refs.button.style.width = this.$refs.button.offsetWidth + 'px';
            this.loading = true;
            try {
                this.validateItems();

                const {data} = await axios.post(this.apiUrl, {
                    ...this.csrf,
                    items: this.formattedItems
                });


                if (!this.findAndProcessErrors(data)) {
                    this.setMessage('success');
                    this.$emit('update-cart', data.item_count);
                    this.$emit('success', {
                        data,
                        message: this.messages.success ?? this.defaultMessages.success
                    });
                }                
                
            } catch(error) {
                this.setMessage('error');
                console.error(error);
                this.$emit('failure', {
                    error,
                    message: this.messages.error ?? this.defaultMessages.error
                });
            } finally {
                this.$refs.button.style.removeProperty('width');
                this.loading = false;
            }
        },
        
        validateItems() {
            this.formattedItems.forEach(item => {
                if (!item.id || !item.qty || typeof item.qty != "number") throw new Error('Invalid product data');
            })
        },
        
        setMessage(key) {
            this._currentMessages[key] = this.useMessages[key] ? (this.messages[key] ?? this.defaultMessages[key]) : null;
        },
        
        findAndProcessErrors(data) {
            if (!data.product_errors) return false;

            const errors = data.product_errors;
            
            let messages = Object.keys(errors)
                .map(id => {
                    let error = errors[id];
                    let product = this.items.find(prod => prod.id == id);
                    
                    return `-${product?.title ?? 'Product ID ' + id}: ${error[0]?.message}`;
                });

            // no actual errors - success response
            if (!messages.length) { return false; }

            // found errors

            this.$emit('update-cart', data.item_count);

            let finalMessage = 'Some items could not be added to your cart:\n' + messages.join('\n');
            if (this.useMessages.error) {
                this._currentMessages.error = finalMessage;
            }

            this.$emit('failure', {
                data,
                message: finalMessage
            });
            
            return true;
        },

        clearMessages() {
            this._currentMessages = {};
        }
    },
    components: {
        Loading
    }
}
</script>
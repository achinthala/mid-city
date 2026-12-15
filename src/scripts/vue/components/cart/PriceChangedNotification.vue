<template>
    <p
        v-if="priceChangeMessages.length"
        :class="'o-message o-message--warning o-message--bubble ' + this.class"
        :style="styleObject"
    >
        <strong style="font-weight: 600; font-size: 16px;">NOTICE - the following products have been updated in your cart:</strong>
        <br><br>

        <ul>
            <template
                v-for="(message, index) in priceChangeMessages"
                v-bind:key="`message_${index}`"
            >
                <li v-html="message"></li>
            </template>
        </ul>

        <button
            tabindex="-1"
            class="o-message--closeButton"
            @click="removeNotification"
            type="button"
        ></button>
    </p>
</template>

<script>

import axios from 'axios';

export default {
    props: {
        cart: {
            type: Array,
            default() {
                return [];
            }
        },
        class: {
            type: String,
            required: false,
            default: ""
        },
        shared: Object
    },
    data() {
        const fadeDuration = 0.5;

        return {
            apiBaseUrl: 'api/commerce/cart',
            messageHasBeenCleared: false,

            styleObject: {
                transition: `opacity ${fadeDuration}s`,
                opacity: 1,
            },
            fadeDuration,
            closeButtonDisabled: false,
        }
    },

    computed: {
        priceChangeMessages() {
            if (this.messageHasBeenCleared) return [];

            return this.cart.reduce((arr, item) => {
                if (item.priceDidChange) {
                    arr.push(`${item.product.title}: price ${item.price > item.originalPrice ? 'increased' : 'decreased'} from <strong>${this.formatPrice(item.originalPrice * item.pricing_uom.qty)}</strong> to <strong>${this.formatPrice(item.price * item.pricing_uom.qty)}</strong>`)
                }
                return arr;
            }, []);
        }
    },

    created() {
    },

    methods: {

        async removeNotification() {
            if (this.closeButtonDisabled) return;

            try {
                this.closeButtonDisabled = true;
                axios.post(`${this.apiBaseUrl}/clear-price-change-notification`, {
                    ...this.shared.csrf,
                });

                this.styleObject.opacity = 0;

                // wait for message to fade, then remove
                setTimeout(() => {
                    this.messageHasBeenCleared = true;
                    this.closeButtonDisabled = false;
                }, this.fadeDuration * 1000);

            } catch (error) {
                console.error(error);
                this.closeButtonDisabled = false;
            }
        },

        formatPrice(price) {
            return parseFloat(price).toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
        },
    }
}

</script>

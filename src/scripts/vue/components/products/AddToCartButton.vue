<template>
    <button
        class="o-btn o-tooltip-container"
        @click="addToCart"
        :disabled="!buttonIsEnabled || loading"
        v-bind:class="{
            disabled: !buttonIsEnabled
        }"
    >
        <Loading v-if="loading" size="12px" />
        <template v-else-if="loggedIn">{{ buttonLabel }}</template>
        <template v-else>Log in to access cart</template>
        <span v-if="loggedIn && restricted" class="o-tooltip">{{ restrictedMessage }}</span>
    </button>
</template>

<script>

import Loading from '../Loading';
import axios from 'axios';
import {getProductRestrictionMessage} from 'helpers/products';

export default {
    props: {
        product: {
            type: Object,
            required: true
        },
        qty: {
            type: Number,
            required: true,
        },
        csrf: Object,
        loggedIn: {
            type: Boolean,
            default: true,
        },
        userPermissionTags: {
            type: Array,
            default() {
                return [];
            }
        },
        label: {
            type: String,
            required: false,
            default: ''
        },
        disabled: Boolean,
        nonstock: {
            type: Boolean,
            default: false
        }
    },
    data() {
        return {
            apiUrl: '/api/commerce/cart',
            loading: false,
        }
    },
    computed: {
        buttonIsEnabled() {
            return (this.loggedIn && !this.nonstock && !this.restricted && !this.disabled);
        },
        
        restrictedMessage() {    
            return getProductRestrictionMessage(this.product, this.userPermissionTags);
        },
        
        restricted() {
            // nonstock overrides this status
            if (this.nonstock) return false;

            return this.restrictedMessage !== false;
        },
        buttonLabel() {
            if (this.label) return this.label;
            if (this.nonstock) return 'No Longer Available';
            if (this.restricted) return 'Certification Required';

            return 'Add To Cart';
        }
    },
    created() {

    },
    methods: {
        async addToCart() {
            if (!this.buttonIsEnabled || this.loading) return;

            this.loading = true;
            try {
                const {data} = await axios.post(`${this.apiUrl}/add`, {
                    id: this.product.id,
                    qty: this.qty,
                    unit: this.product.pricing_uom?.um,
                    ...this.csrf,
                });
                this.$emit('update-cart', data.item_count);

            } catch(err) {
                console.error(err);
            } finally {
                this.loading = false;
            }
        }
    },
    components: {
        Loading
    }
}
</script>
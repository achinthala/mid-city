<template>
    <button
        ref="button"
        class="o-btn"
        @click="createGroup"
        :disabled="disabled || !loggedIn || isLoading"
        v-bind:class="{
            disabled: disabled || !loggedIn
        }"
        :style="style"
    >
        <Loading v-if="isLoading" size="12px" />
        <template v-else-if="loggedIn">{{ label }}</template>
        <template v-else>Log in to access product groups</template>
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
            default: "Save As Group",
        },
        newGroupName: {
            type: String,
            required: false,
            default: "New Group"
        },
        newGroupDescription: {
            type: String,
            required: false,
            default: null
        },
        private: {
            type: Boolean,
            required: false,
            default: false,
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
        },
        style: {
            type: String,
            required: false,
            default: null
        }
    },
    data() {
        return {
            apiBaseUrl: 'api/product-groups',
            isLoading: false,

            defaultMessages: {
                success: "Added to group!",
                error: "Could not add items to group.",
            },
            _currentMessages: {}
        }
    },
    computed: {
        formattedItems() {
            console.log(this.items);
            return this.items
                .map(item => ({
                    id: item.id,
                    qty: item.qty ?? item.quantity,
                    unit: item.unit ?? item.pricing_uom?.um,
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
        async createGroup() {
            if (this.disabled || !this.loggedIn || this.isLoading) return;

            this.clearMessages();
            
            
            try {
                this.validateItems();
                this.$refs.button.style.width = this.$refs.button.offsetWidth + 'px';
                this.isLoading = true;

                // create new group
                const {data} = await axios.post(`${this.apiBaseUrl}/new`, {
                    groupName: this.newGroupName,
                    description: this.newGroupDescription,
                    private: this.private,
                    products: this.formattedItems,
                    ...this.csrf
                });
                if (!data.created_group) { throw new Error(`An error occurred creating new product group`)}
                
                this.$emit('success', {
                    data,
                    message: this.messages.success ?? this.defaultMessages.success
                });

                // redirect to created group
                window.location.href=`/my-account?page=product-groups&group_id=${data.created_group?.id}`;


            } catch (error) {
                this.setMessage('error');
                console.error(error);
                this.$emit('failure', {
                    error,
                    message: this.messages.error ?? this.defaultMessages.error
                });
                
            } finally {
                this.isLoading = false;
                this.$refs.button.style.removeProperty('width');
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
        
        clearMessages() {
            this._currentMessages = {};
        }
    },
    components: {
        Loading
    }
}
</script>
<template>
    
    <!-- ORDERS -->
    <div class="c-order" v-if="order">
        <div class="c-order__header">
            <div class="c-order__flex-info">
                <span>{{ order.orderType }} #: {{ order.refNumber }}</span>
                <span>PO #: {{order.poNumber}}</span>
                <span>Date: {{order.orderDate}}</span>
                <span>Status: {{order.status}}</span>
            </div>
            <span class="c-order__total">{{formatPrice(order.total)}}</span>
        </div>

        <div class="c-order__lines o-theme--white">
            <div
                class="c-order-line"
                v-for="line in order.line_items"
            >
                <div class="c-order-line__row">
                    <a v-if="line.product" class="c-order-line__img" :href="line.product.url">
                        <div class="o-product-image">
                            <img
                                :src="line.product.image.src"
                                :srcset="line.product.image.srcset"
                                :alt="line.product.image.alt"
                                sizes="40px"
                            >
                        </div>
                    </a>
                    <div v-else class="c-order-line__img"></div>
                    <div class="c-order-line__content">
                        <h3 class="c-order-line__title">
                            <a v-if="line.product?.url" :href="line.product.url">{{line.description}}</a>
                            <span v-else>{{ line.description }}</span>
                        </h3>
                        <div class="c-order-line__details">
                            <div><strong>MC#: </strong>{{line.productId}}</div>
                            <div><strong>Qty: </strong>{{line.qty}}{{ !['ea', 'ft'].includes(line.unit) ? ` ${line.unit}` : "" }}</div>
                            <div><strong>Unit Price: </strong>{{formatPrice(line.price)}} / {{line.unit}}</div>
                            <div v-if="serialsForLine(line).length">
                                <strong>Serial #{{ serialsForLine(line).length > 1 ? 's' : '' }}: </strong>
                                <span
                                    v-for="(serial, i) in serialsForLine(line)"
                                    :key="`${line.lineId || line.productId}-serial-${i}`"
                                    class="c-order-line__serial"
                                >{{ serial }}<span v-if="i < serialsForLine(line).length - 1">, </span></span>
                            </div>
                        </div>
                    </div>
                </div>
                <p
                    v-if="line.note"
                    class="c-order-line__note"
                >
                    <strong>Note: </strong>
                    <em>{{line.note}}</em>
                </p>
            </div>
            <div class="c-order__details">
                <div>
                    <h4>Shipping Address:</h4>
                    <p v-if="order.shipping_address?.multiline?.length">
                        <template v-for="line in order.shipping_address.multiline">
                            {{ line }} <br />
                        </template>
                    </p>

                    <template v-if="order.shipping_instructions?.length">
                        <h4 class="u-mt-sm">Shipping Instructions:</h4>
                        <p>
                            <em v-html="order.shipping_instructions"></em>
                        </p>

                    </template>
                </div>
                <div>
                    <h4>Ship Date:</h4>
                    <p>
                        {{ displayShipDate(order.shipDate) }}
                    </p>
                </div>
            </div>
        </div>
        <div v-if="itemsForCart?.length" class="o-my-account-panel__flex-row u-mt-sm">
            <AddMultipleToCartButton
                :items="itemsForCart"
                label="Order Again"
                :showMessages="false"
                :csrf="csrf"
                @updateCart="$emit('update-cart', $event)"
                @loading="$event && clearMessages()"
                @success="setMessage($event.message, 'success')"
                @failure="setMessage($event.message, 'error')"
            />
            <div style="flex: 0 1 50%; max-width: 300px; display: flex;">
                <AddMultipleToProductGroup
                    :items="itemsForGroup"
                    :groups="productGroups"
                    :use-messages="false"
                    :force-loading="addToGroupLoading"
                    :csrf="csrf"
                    @success="addedToGroup"
                />
                <!-- <CreateGroupFromProductsButton
                    :items="itemsForGroup"
                    :newGroupName="newGroupName"
                    :newGroupDescription="newGroupDescription"
                    :private="true"
                    :csrf="csrf"
                /> -->
            </div>
            <a
                v-if="order.invoiceURL"
                :href="order.invoiceURL"
                class="o-link"
                style="margin-left: auto"
                @click="_openInNewWindow($event, order.invoiceURL)"
            >View Invoice</a>
        </div>
        <div class="u-mt-xs" v-if="messages.success || messages.error">
            <p v-if="messages.success" class="o-message o-message--success">{{messages.success}}</p>
            <p v-if="messages.error" class="o-message o-message--error">{{messages.error}}</p>
        </div>
    </div>
</template>

<script>

import AddMultipleToProductGroup from '../AddMultipleToProductGroup.vue';
import AddMultipleToCartButton from '../products/AddMultipleToCartButton';
import CreateGroupFromProductsButton from '../products/CreateGroupFromProductsButton';

export default {
    components: {
        AddMultipleToCartButton,
        AddMultipleToProductGroup,
        CreateGroupFromProductsButton,
    },
    props: {
        csrf: Object,
        order: Object,
        orderId: Number,
        productGroups: {
            type: Array,
            required: false,
            default() {
                return []
            }
        }
    },
    data() {
        return {
            messages: {},
            addToGroupLoading: false,
        }
    },
    computed: {
        itemsForCart() {
            return this.order?.line_items?.map(line => ({
                id: line.product?.id,
                title: line.product?.title ?? line.description,
                productId: line.productId,
                qty: parseInt(line.qty),
                note: line.note,
                unit: line.unit,
            }));
        },

        itemsForGroup() {
            return this.order?.line_items?.map(line => ({
                id: line.product?.id,
                qty: parseInt(line.qty),
                unit: line.unit
            }));
        },

        // newGroupName() {
        //     const now = new Date();
        //     const createdAt = now.toLocaleString('default', {
        //         dateStyle: "medium",
        //         timeStyle: "short"
        //     });

        //     return `Order #${ this.order.refNumber } - ${ createdAt }`;
        // },

        // newGroupDescription() {
        //     return `Created from ${ this.order.orderType } ${ this.order.refNumber }`;
        // }
    },
    methods: {
        formatPrice(price) {
            return parseFloat(price).toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
        },

        displayShipDate(shipDate) {
            if (!shipDate) return '';

            const shipDateValue = new Date(shipDate);
            const cutoffDate = new Date('2240-01-01T00:00:00Z');

            return shipDateValue > cutoffDate ? '' : shipDate;
        },

        clearMessages() {
            this.messages = {};
        },

        setMessage(message, type = 'success') {
            this.messages[type] = message;
        },

        serialsForLine(line) {
            const serials = Array.isArray(line?.serialNumbers) ? line.serialNumbers : [];
            const populatedSerials = serials.filter(serial => serial);

            return populatedSerials;
        },

        addedToGroup(data) {
            if (!data.product_group?.id) return;
            this.addToGroupLoading = true;
            window.location.href=`/my-account?page=product-groups&group_id=${data.product_group.id}`;
        },

        _openInNewWindow(e, url) {
            e.preventDefault();
            window.open(
                url, 
                'newwindow', 
                'width=900,height=1200'
            );
            return false;
        }
    }

}
</script>
<template>
    
    <div class="o-modules o-modules__sm">
        <!-- EVENTS -->

        <div class="o-modules__block">
            <div class="o-my-account-panel__split-view u-mb-xs">
                <h3>Upcoming Events</h3>
                <a href="/events" class="o-link">View All Events</a>
            </div>
            <div class="u-mb-xs">
                <EventList
                    v-if="events"
                    :events="events"
                />
            </div>
            <div class="o-callout o-callout--xs o-theme--gray">
                <div class="o-grid o-grid--sm" data-cols="2">
                    <a href="/events" class="o-btn">Training Calendar</a>
                    <a href="/" class="o-btn">Get Support</a>
                </div>
            </div>
        </div>

        <!-- ORDERS -->
        <div class="o-modules__block">
            <div class="o-callout o-callout--mobile-sm o-theme--gray">
                <div class="o-my-account-panel__split-view">
                    <h3>Your Recent Order</h3>
                    <a href="/my-account?page=order-history" class="o-link" @click="loadMenu($event, 'order-history')">View All Orders</a>
                </div>
                <OrderView
                    :productGroups="productGroups.filter(g => g.editable)"
                    :csrf="csrf"
                    :order="order"
                    @updateCart="$emit('update-cart', $event)"
                />
            </div>
        </div>

        <!-- PRODUCT GROUPS -->
        <div class="o-modules__block">
            <div class="o-callout o-callout--mobile-sm o-theme--gray">
                <div class="o-my-account-panel__split-view">
                    <h3>Your Product Groups</h3>
                    <a href="/my-account?page=product-groups" class="o-link" @click="loadMenu($event, 'product-groups')">View All Product Groups</a>
                </div>
                <!-- <div class="o-modules o-modules--xs u-mt-sm">
                    <div
                        v-for="group in productGroups"
                        class="o-modules__block"
                    >
                        <ProductGroupLink
                            :productGroup="group"
                            :link="`/my-account?page=product-groups&group_id=${group.id}`"
                            @click="openGroup($event, group.id)"
                        />
                    </div>
                </div> -->
                <div class="o-grid o-grid--sm u-mt-sm" data-cols="2" style="--grid-item-min-width: 200px">
                    <ProductGroupLink
                        :productGroup="group"
                        :link="`/my-account?page=product-groups&group_id=${group.id}`"
                        @click="openGroup($event, group.id)"
                        v-for="group in productGroups"
                    />
                </div>
            </div>
        </div>
    </div>

</template>

<script>

import OrderView from './OrderView';
import EventList from './EventList';
import ProductGroupLink from './ProductGroupLink';

export default {
    components: {
        OrderView,
        EventList,
        ProductGroupLink
    },
    props: {
        csrf: Object,
        order: Object,
        events: Array,
        productGroups: Array,
    },
    data() {
        return {
            loadedOrder: null,
            loadedProductGroups: null,
        }
    },
    created() {
        if (!this.order) {
            //load order
        }

        if (!this.productGroups) {
            //load product groups
        }
    },

    methods: {
        loadMenu(e, page) {
            e.preventDefault();

            this.$emit('load-settings', {page});
        },
        openGroup(e, groupId) {
            e.preventDefault();

            this.$emit('load-settings', {
                page: 'product-groups',
                query: `group_id=${groupId}`
            })
        }
    }

}
</script>
<template>
    <div class="c-order-history">
        <div class="c-order-history__header">
            <h3>{{title}}</h3>
            <button
                v-if="!orderDetailsView && !loadingOrders && orders?.length"
                class="o-link u-mr-xs u-mt-xs"
                @click="exportOrders"
                :disabled="exporting"
            >
                <span v-if="exporting" style="display: inline-block; margin-right: 4px;"><Loading size="1em"/></span>
                Export <img style="margin-left: 4px" svg-inline src="@/images/icons/download.svg"/>
            </button>
        </div>
        <div
            class="c-order-history__view"
            v-bind:class="{
                showOrder: orderDetailsView
            }"
        >
            <div
                class="c-order-history__index"
                v-bind:class="{
                    hide: orderDetailsView
                }"
            >
                <div class="c-order-history__filters">
                    <div class="c-order-history__search">
                        <h4>Order ID:</h4>
                        <input
                            class="o-input o-input--with-border"
                            type="text"
                            autocomplete="off"
                            v-model="filters.id"
                            @keyup.enter="applyFilters"
                        />
                    </div>
                    <div class="c-order-history__search">
                        <h4>Product MC#:</h4>
                        <input
                            class="o-input o-input--with-border"
                            type="text"
                            autocomplete="off"
                            v-model="filters.productId"
                            @keyup.enter="applyFilters"
                        />
                    </div>
                    <div class="c-order-history__search">
                        <h4>PO#:</h4>
                        <input
                            class="o-input o-input--with-border"
                            type="text"
                            autocomplete="off"
                            v-model="filters.poNumber"
                            @keyup.enter="applyFilters"
                        />
                    </div>
                    <div class="c-order-history__search">
                        <h4>Status:</h4>
                        <Select
                            class="o-select--input"
                            :options="orderStatusOptions"
                            v-model:value="filters.status"
                            :allowNone="true"
                            :useEmptyOption="true"
                            emptyOptionLabel="All"
                        />
                    </div>
                    <!-- <div class="c-order-history__search">
                        <h4>Total:</h4>
                        <input
                            class="o-input o-input--with-border"
                            type="number"
                            min="0"
                            max="999999"
                            step=".01"
                            v-model="filters.total"
                        />
                    </div> -->
                    <div class="c-order-history__datepicker">
                        <h4>Submitted After:</h4>
                        <Datepicker
                            v-model="filters.createdAfter"
                            :enable-time-picker="false"
                            :max-date="filters.createdBefore ?? null"
                            :model-type="filterDateFormat"
                        ></Datepicker>
                    </div>
                    <div class="c-order-history__datepicker">
                        <h4>Submitted Before:</h4>
                        <Datepicker
                            v-model="filters.createdBefore"
                            :enable-time-picker="false"
                            :min-date="filters.createdAfter ?? null"
                            :model-type="filterDateFormat"
                        ></Datepicker>
                    </div>
                    <div class="c-order-history__apply">
                        <button class="o-btn" @click="applyFilters">Search</button>
                    </div>
                </div>

                <!-- ORDERS TABLE -->
                <div class="c-order-history__table">

                    <!-- LOADING ORDERS -->
                    <div v-if="loadingOrders" class="u-py-lg u-text-center">
                        <Loading type="ellipse" size="32px" />
                    </div>

                    <!-- STANDARD ORDERS INDEX -->
                    <div class="o-table o-table--alternate" v-else-if="orders?.length">
                        <div class="o-table__tHead">
                            <div class="o-table__col o-table__col--sortable" data-col="id-long" @click="sort('eclipseOid')">
                                Order ID
                                <SortArrow :sortField="sortField" targetSortField="eclipseOid" :sortDirection="sortDirection" />
                            </div>
                            <div class="o-table__col u-hide-desktop-lg-down" data-col="mc">Product MC#s</div>
                            <div class="o-table__col u-hide-desktop-lg-up" data-col="mc">MC#s</div>
                            <div class="o-table__col o-table__col--sortable" data-col="product" @click="sort('poNumber')">
                                PO Number
                                <SortArrow :sortField="sortField" targetSortField="poNumber" :sortDirection="sortDirection" />
                            </div>
                            <div class="o-table__col o-table__col--sortable" data-col="unitPrice" @click="sort('total')">
                                Total
                                <SortArrow :sortField="sortField" targetSortField="total" :sortDirection="sortDirection" />
                            </div>
                            <div class="o-table__col" data-col="status">Status</div>
                            <div class="o-table__col o-table__col--sortable" data-col="date" @click="sort('orderDate')">
                                Submission Date
                                <SortArrow :sortField="sortField" targetSortField="orderDate" :sortDirection="sortDirection" />
                            </div>
                            <div class="o-table__col o-table__col--sortable" data-col="date" @click="sort('shipDate')">
                                Ship Date
                                <SortArrow :sortField="sortField" targetSortField="shipDate" :sortDirection="sortDirection" />
                            </div>
                            <div class="o-table__col" data-col="invoice">
                                Invoice
                            </div>
                        </div>
                        <div class="o-table__tBody">
                            <div
                                v-for="order in orders"
                                v-bind:key="`group_row_${order.id}`"
                                class="o-table__row"
                            >
                                    
                                <div class="o-table__col" data-col="id-long">
                                    <button class="o-table__link" @click="showOrder(order.id)">{{ _formatRefNumber(order.refNumber) }} <Loading v-if="gettingOrder == order.eclipseOid" size="10px"/></button>
                                </div>
                                <div class="o-table__col" data-col="mc">{{ displayProductIds(order.productIds) }}</div>
                                <div class="o-table__col" data-col="product" style="overflow: hidden">
                                    <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ order.poNumber }}</span>
                                </div>
                                <div class="o-table__col" data-col="unitPrice">{{ formatPrice(order.total) }}</div>
                                <div class="o-table__col" data-col="status">{{ order.status }}</div>
                                <div class="o-table__col" data-col="date">{{ order.orderDate }}</div>
                                <div class="o-table__col" data-col="date">{{ displayShipDate(order.shipDate) }}</div>
                                <div class="o-table__col" data-col="invoice">
                                    <a
                                        v-if="order.invoiceURL"
                                        :href="order.invoiceURL"
                                        @click="_openInNewWindow($event, order.invoiceURL)"
                                    >Invoice</a>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- NO ORDERS FOUND -->
                    <div class="u-py-lg u-text-center" v-else>
                        <p>Sorry, we could not find any orders matching your criteria.</p>
                    </div>
                </div>
                <div v-if="!loadingOrders && pagination.total > 1" class="c-order-history__pagination">
                    <Pagination
                        :pagination="pagination"
                        :range="3"
                        :hidePerPageOptions="true"
                        @selectPage="selectPage($event)"
                    />
                </div>
            </div>
            <div
                class="c-order-history__detail-view"
                v-bind:class="{
                    hide: !orderDetailsView
                }"
            >
                <button class="o-link" @click="returnToIndex">&lt; Back To Orders</button>
                <div v-if="orderDetails" class="u-mt-sm">
                    <OrderView
                        :order="orderDetails"
                        :productGroups="productGroups.filter(g => g.editable)"
                        :csrf="csrf"
                        @updateCart="$emit('update-cart', $event)"
                    />
                </div>
            </div>

        </div>
    </div>
    
</template>

<script>
import axios from 'axios';
import Datepicker from '@vuepic/vue-datepicker';
import Loading from '../Loading';
import Pagination from '../Pagination';
import Select from '../Select';
import OrderView from './OrderView';
import SortArrow from '../table/SortArrow';
import "@vuepic/vue-datepicker/dist/main.css";

export default {
    components: {
        Datepicker,
        Loading,
        OrderView,
        Pagination,
        Select,
        SortArrow,
    },
    props: {
        csrf: Object,
        user: Object,
        orderStatusOptions: Array,
        productGroups: {
            type: Array,
            required: false,
            default() {
                return [];
            }
        }
    },

    data() {
        return {
            apiBaseUrl: '/api/commerce/order-generations',
            orderDetailsView: false,

            filters: {
                id: null,
                productId: null,
                createdAfter: null,
                createdBefore: null,
                status: null,
                total: null,
                page: null,
            },
            currentSearchFilters: {},
            filterDateFormat: 'yyyy-MM-dd',

            sortField: 'orderDate',
            sortDirection: 'DESC',

            // sort: {
            //     field: 'total',
            //     direction: 'DESC',
            // },

            orders: [],
            loadingOrders: false,
            exporting: false,
            orderDetails: null,
            gettingOrder: false,
            pagination: {
                current: 1,
                total: 1,
            },
        }
    },

    computed: {
        title() {
            if (this.orderDetailsView) return `Order #${this.orderDetails.eclipseOid}`;
            
            return "Your Past Orders";            
        },
        ordersQuery() {
            const url = new URL(this.apiBaseUrl, window.location.origin);


            for(const [key, value] of Object.entries(this.currentSearchFilters)) {
                if (value) {
                    url.searchParams.append(key, value);
                }
            }
            if (this.sortField) {
                url.searchParams.append('sort', `${this.sortField} ${this.sortDirection}`);
            }

            return url.href;
        },
    },

    created() {
        const url = new URL(window.location);
        const orderId = url.searchParams.get('order');

        if (orderId) {
            // load order data, don't update URL
            this.showOrder(orderId, false);
        }

        // always get orders
        this.getOrders();
    },

    methods: {

        async getOrders() {
            try {
                this.loadingOrders = true;
                const {data} = await axios.get(this.ordersQuery, {
                    ...this.csrf
                });

                this.orders = data.items;
                this.pagination = {...data};

            } catch (error) {
                console.error(error);
            } finally {
                this.loadingOrders = false;
            }
        },

        applyFilters() {
            this.currentSearchFilters = {
                ...this.filters,
                page: null,
            };
            this.$forceUpdate();
            this.getOrders();
        },


        selectPage(page) {
            this.currentSearchFilters.page = page;
            this.getOrders();
        },

        sort(field) {
            this.currentSearchFilters.page = null;


            if (this.sortField == field) {
                // field already selected - change direction
                this.sortDirection = (this.sortDirection == 'ASC') ? 'DESC' : 'ASC';
            } else {
                // select field and reset direction
                this.sortField = field;

                if (['poNumber'].includes('field')) {
                    this.sortDirection = 'ASC';
                } else {
                    this.sortDirection = 'DESC';
                }
            }

            this.getOrders();
        },

        async showOrder(orderId, updateUrl = true) {
            if (this.gettingOrder) return;
            this.gettingOrder = orderId;

            try {
                const data = await this.getOrderDetails(orderId);
                this.orderDetails = data;
                this.orderDetailsView = true;

                // update url order id
                if (updateUrl) {
                    const url = new URL(window.location);
                    url.searchParams.set('order', orderId);
                    window.history.replaceState(null, '', url.href);
                }
            } catch (error) {
                console.error(error);
            } finally {
                this.gettingOrder = false;
            }
        },

        returnToIndex() {
            this.orderDetailsView = false;

            // update url remove order id
            const url = new URL(window.location);
            url.searchParams.delete('order');
            window.history.replaceState(null, '', url.href);

            setTimeout(() => {
                this.orderDetails = null;
            }, 300);
        },

        async getOrderDetails(id) {
            try {
                const {data} = await axios.get(`${this.apiBaseUrl}/${id}`, {
                    ...this.csrf
                });
                return data;
            } catch (error) {
                console.error(error);
            }
        },

        formatPrice(price) {
            return price.toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
        },

        displayProductIds(ids) {
            const maxLength = 3;
            let str = ids.sort().slice(0, maxLength).join(", ");
            if (ids?.length > maxLength) str += ' ...';

            return str;
        },

        displayShipDate(shipDate) {
            if (!shipDate) return '';

            const shipDateValue = new Date(shipDate);
            const cutoffDate = new Date('2240-01-01T00:00:00Z');

            return shipDateValue > cutoffDate ? '' : shipDate;
        },

        async exportOrders() {
            if (!this.orders?.length) return;
            if (this.loadingOrders || this.exporting) return;

            this.exporting = true;

            try {

                const exportUrl = new URL(this.ordersQuery);
                exportUrl.pathname += '/export';

                const res = await axios.post(
                    exportUrl.href,
                    {
                        ...this.csrf,
                    },
                    {
                        responseType: "blob",
                    }
                );

                let blob = new Blob([res.data], {
                    type: 'application/vnd.ms-excel'
                });
                let link = document.createElement("a");
                link.href = window.URL.createObjectURL(blob);

                // Create a new Date object
                const today = new Date();

                // Get the components of the date
                const year = today.getFullYear();
                const month = String(today.getMonth() + 1).padStart(2, '0');
                const day = String(today.getDate()).padStart(2, '0');

                // Create the formatted string
                const formattedDate = `${year}-${month}-${day}`;         
                
                link.download = `${this.user?.username} Orders - ${formattedDate}.xlsx`;
                link.click();

                URL.revokeObjectURL(link.href);
                
            } catch (error) {
                console.error(error);
                
            } finally {
                this.exporting = false;
            }
        },

        _openInNewWindow(e, url) {
            e.preventDefault();
            window.open(
                url, 
                'newwindow', 
                'width=900,height=1200'
            );
            return false;
        },

        _formatRefNumber(num) {

            return num;

            // if (!num.includes('-')) return num;
            // return num.replace(/\-0*/, '-');
        }

    }
    
}

</script>
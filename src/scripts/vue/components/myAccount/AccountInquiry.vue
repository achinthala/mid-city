<template>
    <div class="c-account-inquiry__header">
        <h3 class="c-account-inquiry__header-title">Monthly Account Statement<span v-if="isPrintView" class="u-print-only"> ({{ formattedSelectedDate }})</span></h3>
        <a
            v-if="!isPrintView"
            href="/my-account/inquiry-print-view"
            class="o-link c-account-inquiry__header-print u-flex"
            @click="_openInNewWindow($event, $event.target.href)"
        ><img style="margin-right: 4px" svg-inline src="@/images/icons/print.svg"/> Print Friendly</a>
    </div>
    <div v-if="isPrintView" class="u-mb-sm"></div>
    <div class="c-account-inquiry" v-bind:class="{ 'c-account-inquiry--print-friendly' : isPrintView }">
        <div
            class="c-account-inquiry__toolbar u-mb-sm"
            v-bind:class="{
                'u-hide-print' : isPrintView
            }"
        >
            <div class="c-account-inquiry__toolbar-date">
                <Datepicker
                    v-model="selectedDate"
                    format="MMMM yyyy"
                    :clearable="false"
                    :max-date="endOfMonth"
                    month-picker
                    @update:model-value="dateUpdated"
                    position="left"
                ></Datepicker>
            </div>
            <div v-if="!isPrintView && suppliSso?.enabled" class="c-account-inquiry__toolbar-actions">
                <a
                    :href="suppliSso.url"
                    class="o-btn o-btn--corners"
                    target="_blank"
                    rel="noopener noreferrer"
                >Pay Online Today With Our Suppli Payment Portal</a>
            </div>
        </div>

        <div class="c-account-inquiry__loading" v-if="loadingInquiry">
            <Loading type="ellipse" />
        </div>
        <div v-else>
            <div class="c-account-inquiry__summary o-flex-wrap">
                <div class="o-table">
                    <div class="o-table__tHead">
                        <div class="o-table__col" data-col="half">{{ inquiryDetails.customerAccount }}</div>
                    </div>
                    <div class="o-table__tBody">
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Terms</div>
                            <div class="o-table__col" data-col="half">{{ inquiryDetails.terms }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Credit Limit</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.creditLimit) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Available Credit</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.creditAvailable) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Last Purchase</div>
                            <div class="o-table__col" data-col="half"><span v-if="lastPurchase.date">({{ lastPurchase.date }})&nbsp;</span><span class="u-inline-block" style="min-width: 70px;">{{ formatCurrency(lastPurchase.amount) }}</span></div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Last Payment</div>
                            <div class="o-table__col" data-col="half"><span v-if="lastPayment.date">({{ lastPayment.date }})&nbsp;</span><span class="c-account-inquiry__currency-credit u-inline-block" style="min-width: 70px;">{{ formatCurrency(lastPayment.amount) }}</span></div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">MTD Purchases</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.totalMTD) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">YTD Purchases</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.totalYTD) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Payment Days</div>
                            <div class="o-table__col" data-col="half">{{ inquiryDetails.paymentDays }}</div>
                        </div>
                    </div>
                </div>
                <div class="o-table">
                    <div class="o-table__tHead">
                        <div class="o-table__col" data-col="half">Open Balances</div>
                    </div>
                    <div class="o-table__tBody">
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Future</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.future) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Current</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.current) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">31-60</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.balance30to61) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">61-90</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.balance61to90) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">91-120</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.balance91to120) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half">Over 120</div>
                            <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.balanceOver120) }}</div>
                        </div>
                        <div class="o-table__row">
                            <div class="o-table__col" data-col="half"><strong>Total</strong></div>
                            <div class="o-table__col" data-col="half"><strong>{{ formatCurrency(inquiryDetails.total) }}</strong></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="c-account-inquiry__divider"></div>

            <h4 class="u-mb-xs">Statement Summary</h4>
            <div class="o-table">
                <div class="o-table__tHead">
                    <div class="o-table__col" data-col="half">Account Activity</div>
                </div>
                <div class="o-table__tBody">
                    <div class="o-table__row">
                        <div class="o-table__col" data-col="half">Previous Balance</div>
                        <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.previousBalance) }}</div>
                    </div>
                    <div class="o-table__row">
                        <div class="o-table__col" data-col="half">Payments/Credits</div>
                        <div class="o-table__col c-account-inquiry__currency-credit" data-col="half">{{ formatCurrency(inquiryDetails.payments) }}</div>
                    </div>
                    <div class="o-table__row">
                        <div class="o-table__col" data-col="half">Purchases/Charges</div>
                        <div class="o-table__col" data-col="half">{{ formatCurrency(inquiryDetails.charges) }}</div>
                    </div>
                    <div class="o-table__row">
                        <div class="o-table__col" data-col="half"><strong>New Balance</strong></div>
                        <div class="o-table__col" data-col="half"><strong>{{ formatCurrency(inquiryDetails.total) }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="c-account-inquiry__divider"></div>


            <div class="c-account-inquiry__orders" >
                <div class="c-order-history">

                    <div
                        class="c-order-history__view"
                        v-bind:class="{
                            showOrder: orderDetailsView
                        }"
                    >
                        <div class="c-order-history__index">

                            <h4 class="u-mb-sm">Orders</h4>

                            <div class="c-account-inquiry__search u-mb-xs">
                                <form class="c-search-bar u-mr-xs" @submit.prevent="searchOrders">
                                    <input
                                        type="search"
                                        autocomplete="off"
                                        class="c-search-bar__input o-input"
                                        placeholder="Search..."
                                        v-model="orderSearchField"
                                    >
                                    <button
                                        type="submit"
                                        aria-label="Search"
                                        class="c-search-bar__submit"
                                    >
                                        <img svg-inline src="@/images/icons/search.svg" />
                                    </button>
                                </form>
                                <span v-if="orderQuery.search" class="u-inline-block">Results for: "{{ orderQuery.search }}"</span>
                            </div>


                            <div class="c-account-inquiry__loading" v-if="loadingInquiry">
                                <Loading type="ellipse" />
                            </div>
                            <div v-else>
                                <div v-if="inquiryOrders.length">
                                    <div style="overflow-x: scroll; overflow-y: hidden;">
                                        <div class="o-table o-table--alternate" style="min-width: 780px">
                                            <div class="o-table__tHead">
                                                <div class="o-table__col o-table__col--sortable" data-col="date" @click="sortOrders('dateTimestamp')">
                                                    Date
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="dateTimestamp" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                                <div class="o-table__col o-table__col--sortable" data-col="id-long" @click="sortOrders('eclipseOid')">
                                                    Ref/Invoice #
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="eclipseOid" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                                <div class="o-table__col o-table__col--sortable" data-col="product" @click="sortOrders('poNumber')">
                                                    PO #
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="poNumber" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                                <div class="o-table__col o-table__col--sortable" data-col="totalPrice" @click="sortOrders('amount')">
                                                    Orig. Amount
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="amount" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                                <div class="o-table__col o-table__col--sortable u-flex-no-grow" data-col="date" @click="sortOrders('paymentDate')">
                                                    Paid On
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="paymentDate" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                                <div class="o-table__col o-table__col--sortable u-flex-no-grow" data-col="unitPrice" @click="sortOrders('balance')">
                                                    Outstanding
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="balance" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                                <div class="o-table__col o-table__col--sortable" data-col="age" @click="sortOrders('age')">
                                                    Age
                                                    <SortArrow :sortField="orderQuery.sortField" targetSortField="age" :sortDirection="orderQuery.sortDirection" />
                                                </div>
                                            </div>
                                            <div class="o-table__tBody">
                                                <div
                                                    class="o-table__row"
                                                    v-for="generation in filteredOrders"
                                                >
                                                    <div class="o-table__col" data-col="date">{{ generation.date }}</div>
                                                    <div class="o-table__col" data-col="id-long">
                                                        <button
                                                            v-if="generation.id && !isPrintView"
                                                            class="o-table__link"
                                                            :href="generation.invoiceUrl"
                                                            @click="showOrder(generation.id)"
                                                        >
                                                            {{ generation.eclipseOid }}
                                                            <Loading v-if="gettingOrder == generation.id" size="10px"/>
                                                        </button>
                                                        <span v-else>{{ generation.eclipseOid }}</span>
                                                    </div>
                                                    <div class="o-table__col" data-col="product">{{ generation.poNumber }}</div>
                                                    <div
                                                        :class="`o-table__col c-account-inquiry__currency-${generation.amount < 0 ? 'credit' : 'cost'}`"
                                                        data-col="totalPrice"
                                                    >{{ formatCurrency(generation.amount) }}</div>
                                                    <div class="o-table__col u-flex-no-grow" data-col="date">{{ generation.paymentDate }}</div>
                                                    <div
                                                        :class="`o-table__col u-flex-no-grow c-account-inquiry__currency-${generation.balance < 0 ? 'credit' : 'cost'}`"
                                                        data-col="unitPrice"
                                                    >{{ formatCurrency(generation.balance) }}</div>
                                                    <div class="o-table__col" data-col="age">{{ generation.age }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        v-if="loadingPaginatedOrders"
                                        class="u-flex u-items-center u-mt-xs u-px-xxs"
                                    >
                                        <p class="u-mr-xs" style="font-size: 14px;">Loading more orders</p>
                                        <Loading type="ellipse" />
                                    </div>
                                    <div v-else-if="orderPagination.total > 1" class="u-mt-sm u-px-xxs">
                                        <Pagination
                                            :pagination="orderPagination"
                                            :range="3"
                                            :perPageOptions="perPageOptions"
                                            :lazyLoadingTotal="loadingPaginatedOrders"
                                            @selectPage="selectPage($event)"
                                            @selectPerPage="selectPerPage($event)"
                                        />
                                    </div>
                                </div>
                                <div v-else>
                                    <p class="c-account-inquiry__message u-text-center u-p-md">No Orders Found</p>
                                </div>

                            </div>

                        </div>

                        <div
                            class="c-order-history__detail-view"
                            v-bind:class="{
                                hide: !orderDetailsView
                            }"
                        >
                            <button class="o-link" @click="returnToIndex">&lt; Back To Account Inquiry</button>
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

            </div>

        </div>
    </div>
</template>

<script>

import axios from 'axios';
import Datepicker from '@vuepic/vue-datepicker';
import Loading from '../Loading';
import OrderView from './OrderView';
import Pagination from '../Pagination';
import Select from '../Select';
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
        productGroups: {
            type: Array,
            required: false,
            default() {
                return [];
            }
        },
        isPrintView: {
            type: Boolean,
            default: false
        },
        suppliSso: {
            type: Object,
            default: () => ({ enabled: false, url: '' }),
        },
    },
    data() {
        const today = new Date();
        return {
            apiBaseUrl: '/api/commerce',

            // options
            perPageOptions: [25, 50, 100],

            // filter values
            selectedDate: null,
            endOfMonth: new Date(today.getFullYear(), today.getMonth() + 1, 0),
            orderQuery: {
                search: null,
                page: 1,
                perPage: 25,
                sortField: 'dateTimestamp',
                sortDirection: 'DESC',
            },
            orderSearchField: null,
            
            // results
            inquiryDetails: {},
            inquiryOrders: [],

            // states
            loadingInquiry: false,
            loadingPaginatedOrders: false,
            orderDetailsView: false,
            gettingOrder: false,
            errors: {},
            messages: {},
            
        }
    },
    computed: {
        accountQuery() {
            const queries = [];
            if (this.selectedDate?.month != null && this.selectedDate?.year) {
                queries.push(`month=${parseInt(this.selectedDate.month) + 1}`);
                queries.push(`year=${this.selectedDate.year}`);
            }

            let queryString = `${this.apiBaseUrl}/account-inquiry?${queries.join('&')}`;
            return queryString;
        },

        orderSearchResults() {
            const searchProps = ['eclipseOid', 'poNumber', 'date', 'amount', 'balance', 'age'];

            // search filter
            const orders = this.inquiryOrders.filter(o => {
                let match = false;
                for (let i = 0; i < searchProps.length; i++) {
                    let key = searchProps[i];
                    let val = "" + o[key];
                    if (val.toLowerCase().includes(this.orderQuery.search?.toLowerCase() ?? "")) {
                        match = true;
                        break;
                    }
                }
                return match;
            });

            return orders;
        },

        filteredOrders() {
            // SORT
            const sortedOrders = this.orderSearchResults.sort((a, b) => {
                if (this.orderQuery?.sortDirection == 'DESC') {
                    return a[this.orderQuery.sortField] < b[this.orderQuery.sortField] ? 1 : -1;
                } else {
                    return a[this.orderQuery.sortField] > b[this.orderQuery.sortField] ? 1 : -1;
                }
            });

            const perPage = this.orderQuery.perPage;
            const startIndex = (this.orderQuery.page - 1) * perPage;

            const paginatedOrders = sortedOrders.slice(startIndex, startIndex + perPage);
            if (!paginatedOrders?.length) return null;

            return paginatedOrders;
        },

        orderPagination() {
            const totalOrders = this.orderSearchResults?.length ?? 0;
            const perPage = this.orderQuery.perPage;

            return {
                currentPage: this.orderQuery.page,
                perPage: perPage,
                items: this.filteredOrders,
                total: totalOrders,
                totalPages: Math.ceil(totalOrders / perPage),
            };
        },

        
        ordersByDate() {
            return this.inquiryOrders.sort((a,b) => a.date > b.date);
        },
        lastPurchase() {
            const transaction = this.ordersByDate.find(o => o.amount > 0);

            return {
                date: transaction?.date ?? '',
                amount: transaction?.amount ?? 'N/A'
            }
        },
        lastPayment() {
            const transaction = this.ordersByDate.find(o => o.amount < 0);
            
            return {
                date: transaction?.date ?? '',
                amount: transaction?.amount ?? 'N/A'
            }
        },
        formattedSelectedDate() {
            if (!this.selectedDate) return '';
            const date = new Date(this.selectedDate.year, this.selectedDate.month);
            return date.toLocaleString('en-US', {month: 'long', year: 'numeric'});
        }
    },
    created() {
        this.loadPropsFromUrl();
        this.initDate();
        this.getInquiry();
    },
    methods: {
        loadPropsFromUrl() {
            const url = new URL(window.location);
            
            this.orderQuery.page = url.searchParams.get('ordersPage') ?? 1;
            this.orderQuery.sortField = url.searchParams.get('sortBy') ?? this.orderQuery.sortField;
            this.orderQuery.sortDirection = url.searchParams.get('sortDirection') ?? this.orderQuery.sortDirection;
            this.orderQuery.search = url.searchParams.get('search');
            this.orderSearchField = this.orderQuery.search;

            const month = parseInt(url.searchParams.get('month'));
            const year = parseInt(url.searchParams.get('year'));
            if (!isNaN(month) && !isNaN(year)) {
                this.selectedDate = { month, year };
            }
        },
        initDate() {
            if (this.selectedDate) return;

            const today = new Date();
            const year = today.getFullYear();
            const month = today.getMonth();
            this.selectedDate = { month, year };
        },
        printView() {
            window.print();
        },

        async getInquiry() {

            try {
                // set loading states
                this.loadingInquiry = true;

                // get account inquiry from Craft
                const {data} = await axios.get(this.accountQuery, {
                    ...this.csrf
                });

                // pull orders out of return data and store as a separate variable
                const { orders, ...details } = data;

                this.inquiryDetails = details;
                this.inquiryOrders = orders;

                if (data.pageCount > 1) {
                    this.recursiveInquiry(2);
                }

            } catch (error) {
                console.error(error);
            } finally {
                this.loadingInquiry = false;
            }
        },

        async recursiveInquiry(page) {
            this.loadingPaginatedOrders = true;

            const queryUrl = `${this.accountQuery}&pageNum=${page}`;

            // get account inquiry from Craft
            const {data} = await axios.get(queryUrl, this.csrf);

            // add order results to inquiryOrders
            this.inquiryOrders.push(...(data.orders ?? []));

            // paginate if necessary
            if (data.pageCount > page) {
                await this.recursiveInquiry(page + 1);
            }
            this.loadingPaginatedOrders = false;
        },

        async dateUpdated() {
            // reset order search / pagination
            this.orderQuery = {
                ...this.orderQuery,
                search: null,
                page: 1,
            }
            this.orderSearchField = null;

            // update url with new values
            this.updateUrl({
                month: this.selectedDate.month,
                year: this.selectedDate.year,
                ordersPage: null,
                search: null,
            });

            // load new AR inquiry
            await this.getInquiry();
        },

        searchOrders() {
            this.orderQuery.search = this.orderSearchField;
            this.selectPage(1);
        },


        async showOrder(orderId, updateUrl = true) {
            if (this.gettingOrder) return;
            this.gettingOrder = orderId;

            try {
                const data = await this.getOrderDetails(orderId);
                this.orderDetails = data;
                this.orderDetailsView = true;

                // update url order id
                // if (updateUrl) {
                //     const url = new URL(window.location);
                //     url.searchParams.set('order', orderId);
                //     window.history.replaceState(null, '', url.href);
                // }
            } catch (error) {
                console.error(error);
            } finally {
                this.gettingOrder = false;
            }
        },

        async getOrderDetails(id) {
            try {
                const {data} = await axios.get(`${this.apiBaseUrl}/order-generations/${id}`, {
                    ...this.csrf
                });
                return data;
            } catch (error) {
                console.error(error);
            }
        },


        returnToIndex() {
            this.orderDetailsView = false;


            setTimeout(() => {
                this.orderDetails = false;
                this.$forceUpdate();
            }, 300);
        },


        selectPage(page) {
            this.orderQuery.page = page;
            this.updateUrl({ordersPage: this.orderQuery.page});
        },

        selectPerPage(qty) {
            this.orderQuery.perPage = qty;
            this.orderQuery.page = 1;
            
            this.updateUrl({ordersPage: null});
        },


        sortOrders(field) {
            this.selectPage(1);

            if (this.orderQuery.sortField == field) {
                // field already selected - change direction
                this.orderQuery.sortDirection = (this.orderQuery.sortDirection == 'ASC') ? 'DESC' : 'ASC';
            } else {
                // select field and reset direction
                this.orderQuery.sortField = field;
                this.orderQuery.sortDirection = 'DESC';
            }
            
            this.updateUrl({
                sortBy: this.orderQuery.sortField,
                sortDirection: this.orderQuery.sortDirection,
            });
        },

        updateUrl(params) {

            const url = new URL(window.location);

            Object.keys(params).forEach(key => {
                const val = params[key];
                if (val || val == 0) {
                    url.searchParams.set(key, val);
                } else {
                    url.searchParams.delete(key);
                }
            });

            window.history.replaceState(null, '', url.href);
        },

        formatCurrency(amount) {
            if (!amount && amount != 0) return amount;
            if (isNaN(parseFloat(amount))) return amount;

            return amount.toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
        },


        // loadMenu(e, page, query = null) {
        //     e.preventDefault();

        //     this.$emit('load-settings', {page, query});
        // },

        _openInNewWindow(e, url) {
            e.preventDefault();
            window.open(
                url, 
                'newwindow', 
                'width=900,height=1200'
            );
            return false;
        },

    }
}
</script>
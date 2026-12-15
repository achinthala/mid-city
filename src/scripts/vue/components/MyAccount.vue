<template>
    <div class="o-page__header">
        <h1 class="u-py-sm">Hello, {{ user.fullName }}</h1>
    </div>
    <div
        class="o-page__sidebar"
        ref="sidebar"
    >
        <div class="c-sidebar u-hide-tablet-lg-down">
            <template
                v-for="menu, i in menus"
                v-bind:key="menu.title"
            >
                <h3 class="u-mb-xs" style="font-size: 16px; font-weight: 600;">{{ menu.title }}</h3>

                <div
                    class="o-callout o-callout--xs o-callout--rad o-theme--gray"
                    v-bind:class="{
                        'u-mb-sm' : i < menus.length - 1
                    }"
                >
                    <button
                        class="o-sidebar-button"
                        v-for="(menuLink, i) in menu.children"
                        v-bind:key="`${menu.title}_link_${i}`"
                        v-bind:class="{
                            active: contentPage == menuLink.page
                        }"
                        @click="menuClick(menuLink)"
                    >
                        <Loading v-if="menuLink.isLoading" type="ellipse" size="24px" />
                        <svgIcon v-else :icon="menuLink.icon" />
                        <h4>{{menuLink.title}}</h4>
                        <p v-if="menuLink.description">{{menuLink.description}}</p>
                    </button>
                </div>
            </template>
        </div>
        <div class="c-sidebar u-hide-tablet-lg-up">
            <Select
                class="o-select--light o-select--rounded"
                :options="menuOptions"
                :value="contentPage"
                key-for-selected-value="page"
                @change="menuClick($event)"
            />
        </div>
    </div>

    <div class="o-page__main">
        <div class="h3 u-mb-xs u-hide-tablet-lg-down" style="font-size: 16px; font-weight: 600;">&nbsp;</div>
        <div
            class="o-content-controller o-my-account-panel"
            ref="mainContainer"
            v-bind:class="{
                preload: preload,
            }"
        >
            <div v-if="contentPage == 'dashboard'">
                <Dashboard
                    :csrf="shared?.csrf"
                    :order="lastOrder"
                    :events="upcomingEvents"
                    :productGroups="productGroupsForDashboard"
                    @updateCart="emitter.emit('setCartQty', $event)"
                    @loadSettings="loadSettingsPage($event.page, $event.query, true)"
                />
            </div>
            <div v-else-if="contentPage == 'order-history'">
                <div class="o-callout o-theme--gray">
                    <OrderHistory
                        :csrf="shared?.csrf"
                        :user="user"
                        :orderStatusOptions="orderStatusOptions"
                        :productGroups="productGroups"
                        @updateCart="emitter.emit('setCartQty', $event)"
                    />
                </div>
            </div>
            <div v-else-if="contentPage == 'product-groups'">
                <div class="o-callout o-theme--gray">
                    <ProductGroups
                        v-model:groups="productGroups"
                        :csrf="shared?.csrf"
                        :user="user"
                        :productData="productData"
                        @updateCart="emitter.emit('setCartQty', $event)"
                    />
                </div>
            </div>
            <!-- <div v-else-if="contentPage == 'reorder-pad'">
                <div class="o-callout o-theme--gray">
                    Reorder Pad
                </div>
            </div> -->
            <div v-else-if="contentPage == 'quick-order-pad'">
                <div class="o-callout o-theme--gray">
                    <QuickOrderPad
                        :csrf="shared?.csrf"
                        :productData="productData"
                        @updateCart="emitter.emit('setCartQty', $event)"
                    />
                </div>
            </div>
            <div v-else-if="contentPage == 'password'">
                <h2 class="h3 u-mb-sm">Update Password</h2>
                <div class="o-callout o-theme--gray" style="max-width: 600px;">
                    <PasswordReset
                        :userId="user.id"
                        :csrf="shared?.csrf"
                    />
                </div>
            </div>
            <div v-else-if="contentPage == 'account-settings'">
                <div class="o-callout o-theme--gray" style="max-width: 600px;">
                    <AccountSettings
                        :user="user"
                        :csrf="shared?.csrf"
                    />
                </div>
            </div>
            <div v-else-if="contentPage == 'account-inquiry'">
                <div class="o-callout o-theme--gray">
                    <AccountInquiry
                        :productGroups="productGroups"
                        :csrf="shared?.csrf"
                        :suppliSso="suppliSso"
                        @loadSettings="loadSettingsPage($event.page, $event.query, true)"
                    />
                </div>
            </div>
            <div v-else>
                <div class="o-callout o-theme--gray">
                    <h3>{{ contentPage }}</h3>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import Loading from './Loading';
    import Select from './Select';
    import svgIcon from './svgIcon';
    import AccountInquiry from './myAccount/AccountInquiry';
    import AccountSettings from './myAccount/AccountSettings';
    import Dashboard from './myAccount/Dashboard';
    import OrderHistory from './myAccount/OrderHistory';
    import PasswordReset from './myAccount/PasswordReset';
    import ProductGroups from './myAccount/ProductGroups';
    import QuickOrderPad from './myAccount/QuickOrderPad';

    export default({
        props: {
            _user: Object,
            orderStatusOptions: Array,
            upcomingEvents: Array,
            shared: Object,
            suppliSso: {
                type: Object,
                default: () => ({ enabled: false, url: '' }),
            },
        },
        data() {
            return {
                csrf: {
                    tokenName: null,
                    tokenValue: null,
                },
                preload: true,
                contentPage: 'dashboard',

                user: {},
                productGroups: [],
                lastOrder: null,
                productData: {},
            }
        },
        computed: {
            apiBaseURL() {
                return `/api/user/${this.user.id}`;
            },
            productGroupsForDashboard() {
                const sortedGroups = this.productGroups.sort((a, b) => a.updated?.date < b.updated?.date ? 1 : -1);
                return sortedGroups.slice(0, 4);
            },
            // calendarEvents() {
            //     return this.calendar?.events.map(e => ({
            //         ...e,
            //         calendarSettings: {
            //             color: this.calendar.color,
            //             contrastColor: this.calendar.contrastColor,
            //             lighterColor: this.calendar.lighterColor
            //         }
			// 	}));
            // }

            menus() {
                return [
                    {
                        title: "Orders",
                        children: [
                            {
                                title: "Dashboard",
                                page: "dashboard",
                                description: "",
                                icon: "dashboard"
                            },
                            // {
                            //     title: "Events",
                            //     page: "events",
                            //     description: "Your Registered Events",
                            //     icon: "calendar"
                            // },
                            {
                                title: "Order History",
                                page: "order-history",
                                description: "Track, Change, Cancel",
                                icon: "user-2",
                                hide: !this.user.canViewOrderHistory
                            },
                            {
                                title: "My Product Groups",
                                page: "product-groups",
                                description: "Update, Edit, Delete",
                                icon: "clipboard"
                            },
                            {
                                title: "Quick Order Pad",
                                page: "quick-order-pad",
                                description: "Order by MC#",
                                icon: "valve"
                            },
                            {
                                title: "Saved Cart",
                                method: "goToCart",
                                description: "Saved Products",
                                icon: "return"
                            },
                        ].filter(x => !x.hide)
                    },
                    {
                        title: "Account",
                        children: [
                            {
                                title: "Account Settings",
                                page: "account-settings",
                                description: "Addresses, Preferences",
                                icon: "user-2"
                            },
                            {
                                title: "Password",
                                page: "password",
                                description: "Update, Edit, Delete",
                                icon: "clipboard"
                            },
                            {
                                title: "Account Inquiry",
                                page: "account-inquiry",
                                description: "Monthly Statements",
                                icon: "shopping-bag",
                                hide: !this.user.canViewAccountInquiry
                            },
                            {
                                title: "Logout",
                                method: "logout",
                                description: "",
                                icon: "valve"
                            },
                        ].filter(x => !x.hide)
                    },
                ]
            },
            allowedMenus() {
                // loop through menus, and menu children
                // filter out any hidden children
                // map "page" attribute to an array of slugs
                return this.menus.reduce((slugs, menu) => {
                    return slugs.concat(menu.children.filter(c => !c.hide));
                }, []);
            },
            menuOptions() {
                return this.allowedMenus
                    .filter(menu => !menu.method)
                    .map(menu => ({
                        label: menu.title,
                        value: menu.page,
                        ...menu
                    }))
            },
            allowedMenuSlugs() {
                return this.allowedMenus.map(c => c.page);
            }
        },
        created() {

            const {productGroups, lastOrder, ...user} = this._user;

            this.productGroups = productGroups;
            this.lastOrder = lastOrder;
            this.user = user;
            
            this.subscribeToEmitter();

            this.setInitialPage();
        },
        mounted() {
            setTimeout( () => {
                this.preload = false;
            }, 500);
        },
        methods: {
            subscribeToEmitter() {
                this.emitter.on('logout', () => {
                    // redirect to home
                    window.location.href="/";
                });
            },

            menuClick(menuItem) {
                if (menuItem.method && this[menuItem.method] && typeof this[menuItem.method] == 'function') {
                    this[menuItem.method](menuItem);
                } else if (menuItem.page) {
                    this.loadSettingsPage(menuItem.page);
                }
            },

            loadSettingsPage(page, query = null, scroll = false) {
                this.contentPage = page;

                if (page == 'dashboard') {
                    window.history.replaceState(null, '', window.location.origin + window.location.pathname);
                } else {
                    window.history.replaceState(null, '', window.location.origin + window.location.pathname + `?page=${page}${query ? "&" + query : ''}`);
                }

                if ( scroll && !!this.$refs.mainContainer && 0 > this.$refs.mainContainer.getBoundingClientRect().y ) {
                    this.$refs.mainContainer.scrollIntoView({ behavior: "smooth" });
                }

            },

            logout(menuItem = null) {
                if (menuItem) menuItem.isLoading = true;

                this.emitter.emit('dispatch-logout');
            },

            goToCart() {
                window.location.href = "/cart";
            },

            setInitialPage() {
                const params = new URLSearchParams(window.location.search);
                const page = params.get('page');

                if (page && this.allowedMenuSlugs.includes(page)) {
                    this.contentPage = page;
                } else {
                    this.loadSettingsPage('dashboard');
                }
            }

        },
        components: {
            Loading,
            Select,
            svgIcon,
            Dashboard,
            OrderHistory,
            PasswordReset,
            ProductGroups,
            QuickOrderPad,
            AccountSettings,
            AccountInquiry
        }
    })
</script>
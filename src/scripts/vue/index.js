import * as Vue from 'vue';
import CartBadge from './components/cart/CartBadge';
import CartView from './components/cart/CartView';
import Checkout from './components/cart/Checkout';
import MobileNav from './components/MobileNav';
import MyAccount from './components/MyAccount';
import AccountInquiry from './components/myAccount/AccountInquiry';
import EventList from './components/myAccount/EventList';
import ProductSearch from './components/products/ProductSearch'
import ProductGrid from './components/products/ProductGrid';
import ProductRecommendations from './components/products/ProductRecommendations';
import ProductDetails from './components/products/ProductDetails';
import ProductList from './components/products/ProductList.vue';
import ProductSlider from './components/products/ProductSlider';
import SignIn from './components/SignIn';
import QuickOrderLink from './components/QuickOrderLink';
import StoreLocator from './components/StoreLocator';
import SearchBar from './components/SearchBar';
import PasswordInput from './components/PasswordInput'
import mitt from 'mitt';
import ls from 'local-storage';

const emitter = mitt();
const shared = {
    csrf: {},
    signedIn: false,
    user: {
        permission_tags: [],
        my_store_label: null,
        my_store_manager: null,
    },
};

// InstantSearch (separate bundle) must share the same mitt emitter + shared state
// so add-to-cart can refresh the header cart badge (setCartQty).
if (typeof window !== 'undefined') {
    window.__MIDCITY_VUE_EMITTER__ = emitter;
    window.__MIDCITY_VUE_SHARED__ = shared;
}

// get locations details to share with all vue apps
const locations = document.querySelector("#data-branch-names");
if (locations) {
    const storesData = JSON.parse(locations.innerText) ?? [];
    shared.branches = storesData.reduce((obj, store) => ({
        ...obj,
        [store.id]: store.title
    }), {});
}

const adminPanelData = document.querySelector("#data-admin-panel");
if (adminPanelData && adminPanelData.dataset.adminUrl) {
    shared.adminUrl = adminPanelData.dataset.adminUrl;
    // then delete the element so it's not accidentally used in other ways or contains sensitive info
    adminPanelData.remove();
}

function createVueApp(selector, component) {

    const roots = document.querySelectorAll(selector);

    roots.forEach(el => {
        const dataNodes = el.querySelectorAll("[data-vue-props]");
        const contentElements = el.querySelectorAll("[data-vue-content]");

        // support multiple vue-props elements, if present.
        // loop through and merge properties into reduced object
        const data = Array.from(dataNodes).reduce((obj, el) => ({
            ...obj,
            ...(JSON.parse(el.innerText) ?? {})
        }), {});
        data.shared = shared;

        contentElements.forEach(contentEl => {
            contentEl.removeAttribute('data-vue-content');
            let prop = contentEl.dataset.vueProp ?? 'contentElement';
            data[prop] = contentEl;
        });
        
        const app = Vue.createApp(component, data);
        app.config.globalProperties.emitter = emitter;
        app.mount(el);
    });
}

export default function () {

    // update csrf token value from other tab
    ls.on('mid-city-craft-csrf-token', value => {
        if (!value) return;
        shared.csrf = value;
    });

    //Sign In app
    createVueApp("#sign-in", SignIn);

    // Quick Order (desktop header)
    createVueApp("#header-quick-order", QuickOrderLink);

    //Cart Icon
    createVueApp('#user-cart-badge', CartBadge);

    //Mobile Nav / Hamburger
    createVueApp('#mobile-nav', MobileNav);

    //Cart View
    createVueApp('#my-cart', CartView);

    // load search bar module (header)
    createVueApp("#main-search-bar", SearchBar);

    //Checkout View
    createVueApp('#checkout-summary', Checkout);

    //load product search module (category pages)
    createVueApp("#product-search", ProductSearch);

    //load product grid modules (featured / related products - static list)
    createVueApp("[data-product-grid-vue]", ProductGrid);

    createVueApp("[data-product-list-vue]", ProductList);

    //load product slider modules
    createVueApp("[data-product-slider-vue]", ProductSlider);

    createVueApp("[data-product-recommendations-vue]", ProductRecommendations);

    createVueApp("[data-product-details-vue]", ProductDetails);

    createVueApp("#store-locator", StoreLocator);

    // load password modules
    createVueApp("[data-vue-password-input]", PasswordInput);

    // load My Account app
    createVueApp("#my-account-page", MyAccount);

    // inquiry print view
    createVueApp("#account-inquiry-app", AccountInquiry);

    createVueApp("#vue-event-list", EventList);

}
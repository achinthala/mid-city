<template>
    <div :class="`o-tag o-tag--sm o-tag--stock o-theme--${tagTheme}`" style="--tag-max-width: 100%" v-if="loggedIn">
        <template v-if="stock > 0">
            <img svg-inline src="@/images/icons/checkmark.svg" />
        </template>
        <template v-if="stock === 0">
            <img svg-inline src="@/images/icons/x-symbol.svg" />
        </template>
        <strong v-if="!isLoading">
            <em v-if="!loggedIn">Log in to see stock</em>
            <template v-else>
                <template v-if="stock == 0">Out of Stock</template>
                <template v-else>In Stock ({{ stock?.toLocaleString() }})</template>
            </template>
        </strong>
        <strong v-else style="display: flex; align-items: center;">
            Stock (<Loading size="18px" type="ellipse" />)
        </strong>
        <div class="c-branch-availability u-p-xs" v-if="sortedBranches?.length && loggedIn">
            <ul>
                <li
                    v-for="store, i in sortedBranches"
                    v-bind:key="`store_${i}`"
                >
                    <span v-bind:class="{
                        'mystore': !!shared && store.id == shared?.user?.my_store_id,
                        'out-of-stock': !store.qty
                    }">{{ store.name }} ({{ store.qty ? store.qty.toLocaleString() : "-" }})</span>
                </li>
            </ul>
        </div>
    </div>
</template>

<script>

import Loading from '../Loading';
export default {
    props: {
        isLoading: {
            type: Boolean,
            default: false,
        },
        loggedIn: {
            type: Boolean,
            default: false,
        },
        stock: Number,
        stockDetails: {
            type: Object,
            required: false,
            default: () => {
                return null;
            }
        },
        theme: {
            type: String,
            default: null,
        },
        shared: Object,
    },
    computed: {
        tagTheme() {
            const modifier = this.theme ? `-${this.theme}` : "";
            if (this.isLoading || !this.loggedIn) return 'info' + modifier;
            if (this.stock > 0) return 'success';
            return 'danger';


            // const modifier = this.theme ? `-${this.theme}` : "";

            // // default - red (error)
            // let str = 'danger';
            // // in stock - green
            // if (this.stock > 0) str = 'success';
            // // loading or not logged in override
            // if (this.isLoading || !this.loggedIn) str = 'info';

            // return str + modifier;
        },
        sortedBranches() {
            if (!this.stockDetails?.branches) return null;

            return Object.entries(this.stockDetails.branches)
                ?.map(([id, data]) => ({
                    id,
                    ...data,
                    name: this.shared?.branches?.[id] ?? data.name, //get title from shared if present
                }))
                ?.sort((a, b) => a.name > b.name ? 1 : -1);
        }
    },
    created() {

    },
    components: {
        Loading
    }
}
</script>
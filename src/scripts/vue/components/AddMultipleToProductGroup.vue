<template>

    <div class="o-flex-wrap o-flex-wrap--xs" style="flex: 1 1 auto">

        <div
            ref="container"
            class="o-select o-select--light o-select--rounded"
            tabindex="0"
            v-bind:class="{
                open,
            }"
            style="flex: 1 1 auto"
            @click="toggleSelect"
            @keyup.enter="toggleSelect"
        >
            <div class="o-select__label">
                <div v-if="isLoading || forceLoading">
                    Adding To Group... 
                    <Loading size="12px" />
                </div>
                <template v-else>
                    {{ label }}
                </template>
            </div>
            <div class="o-select__arrow">
                <img svg-inline src="@/images/icons/down-chevron.svg" tabindex="-1" />
            </div>
            <div class="o-select__options" ref="dropdown" style="min-width: unset;">
                <button
                    v-for="(group, index) in sortedGroups"
                    v-bind:key="group.value"
                    class="o-select__option"
                    :data-value="group.value ?? group.label ?? index"
                    @click.stop="selectGroup(group)"
                    @keyup.enter.stop="selectGroup(group, true)"
                >
                    {{ group.name }}
                </button>
                <div class="o-select__option-input">
                    <input
                        type="text"
                        autocomplete="off"
                        v-model="newGroupName"
                        placeholder="+ Add To New Group"
                        aria-label="Add to new group"
                        @click.stop
                        @keyup.enter.stop="addToNewGroup()"
                    />
                    <button
                        v-if="newGroupName.length"
                        @click.stop="addToNewGroup()"
                        @keyup.enter.stop="addToNewGroup()"
                    >+</button>
                </div>
            </div>
        </div>

        <span
            v-if="successMessage"
            class="o-tag o-tag--sm o-theme--success"
            style="vertical-align: middle;"
        >
            <img svg-inline src="@/images/icons/checkmark.svg" />
            <span v-html="successMessage"></span>
        </span>
    </div>

</template>

<script>
    import Loading from "./Loading"
    import axios from 'axios';

    export default {
        components: {
            Loading
        },
        props: {
            items: {
                type: Array,
                required: true
            },
            label: {
                type: String,
                required: false,
                default: "Add To Product Group",
            },
            groups: Array,
            disabled: {
                type: Boolean,
                default: false,
            },
            useMessages: {
                type: Boolean,
                required: false,
                default: true,
            },
            forceLoading: {
                type: Boolean,
                required: false,
                default: false,
            },
            csrf: Object,
        },
        data() {
            return {
                apiBaseUrl: "/api/product-groups",

                newGroupName: "",
                successMessage: null,

                open: false,
                isLoading: false,
            }
        },
        computed: {
            sortedGroups() {
                return this.groups.sort((a, b) => {
                    return a.name > b.name ? 1 : -1;
                });
            },
            productsToSubmit() {
                return this.items
                    ?.map(p => ({
                        id: p.itemId ?? p.id,
                        unit: p.unit,
                        qty: p.qty
                    }))
                    .filter(p => !!p.id);
            }
        },
        created() {
            // Click outside - close dropdown
            window.addEventListener('click', (e) => {
                if (this.open && !this.$refs.container.contains(e.target)) {
                    this.open = false;
                }
            });
        },
        methods: {
            toggleSelect() {
                this.open = !this.open;
            },

            selectGroup(group, keepFocus = false) {
                this.$emit("select", group);
                this.open = false;
                this.addToProductGroup(group);

                if (keepFocus) {
                    this.$refs.container.focus();
                }
            },

            async addToProductGroup(group, isNew = false) {

                try {
                    this.successMessage = null;
                    const {data} = await axios.post(`${this.apiBaseUrl}/${group.id}/add-multiple`, {
                        products: this.productsToSubmit,
                        return_details: true,
                        ...this.csrf
                    });

                    this.setSuccessMessage(group, isNew);

                    // update product group to include new product id
                    this.$emit("success", {
                        ...data,
                        isNew
                    });

                    // alert("SUCCESS!");
                } catch(error) {
                    console.error(error);
                } finally {

                }
            },

            async addToNewGroup(name = null) {
                if (!name) name = this.newGroupName;

                try {
                    this.isLoading = true;
                    // create new group
                    const {data} = await axios.post(`${this.apiBaseUrl}/new`, {
                        groupName: name,
                        ...this.csrf
                    });
                    if (!data.created_group) { throw new Error(`An error occurred creating new product group "${name}"`)}

                    // add to new group
                    await this.addToProductGroup(data.created_group, true);


                } catch (error) {
                    
                } finally {
                    this.isLoading = false;
                }
                

                this.open = false;
                this.newGroupName = "";

            },

            setSuccessMessage(group, isNew = false) {
                if (!this.useMessages) return;

                const url = `/my-account?page=product-groups&group_id=${group.id}`;
                this.successMessage = `Added to ${isNew ? "new group" : "group"} <a style="color: inherit;" href="${url}">${group.name}</a>`;
            },
        }
    }
</script>
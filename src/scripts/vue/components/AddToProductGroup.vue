<template>

    <div class="o-flex-wrap o-flex-wrap--xs">

        <div
            ref="container"
            class="o-select o-select--light o-select--rounded"
            tabindex="0"
            v-bind:class="{
                open,
            }"
            @click="toggleSelect"
            @keyup.enter="toggleSelect"
        >
            <div class="o-select__label">{{ label }}</div>
            <div class="o-select__arrow">
                <img svg-inline src="@/images/icons/down-chevron.svg" tabindex="-1" />
            </div>
            <div class="o-select__options" ref="dropdown">
                <button
                    v-for="(group, index) in sortedGroups"
                    v-bind:key="group.value"
                    class="o-select__option"
                    :disabled="_productIsInGroup(group)"
                    v-bind:class="{
                        disabled: _productIsInGroup(group)
                    }"
                    :data-value="group.value ?? group.label ?? index"
                    @click.stop="selectGroup(group)"
                    @keyup.enter.stop="selectGroup(group, true)"
                >
                    {{ group.name }}
                    <img
                        v-if="_productIsInGroup(group)"
                        class="u-ml-xxs"
                        svg-inline
                        src="@/images/icons/check.svg"
                    />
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
    import axios from 'axios';

    export default {
        props: {
            productId: Number,
            quantity: {
                type: Number,
                required: false,
                default: 1,
            },
            unit: {
                type: String,
                required: true,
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
            keepSelection: {
                type: Boolean,
                required: false,
                default: true,
            },
            csrf: Object,
        },
        data() {
            return {
                apiBaseUrl: "/api/product-groups",

                newGroupName: "",
                successMessage: null,

                open: false,
                isMounted: false,
                isLoading: false,
            }
        },
        computed: {
            sortedGroups() {
                return this.groups.sort((a, b) => {
                    return a.name > b.name ? 1 : -1;
                });
            }
        },
        watch: {
            groups: {
                handler(val, prev) {
                    this._setMinWidth();
                },
                deep: true,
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
        mounted() {
            this.isMounted = true;
            this._setMinWidth();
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

            async addToProductGroup(group) {

                try {
                    this.successMessage = null;
                    const {data} = await axios.post(`${this.apiBaseUrl}/${group.id}/add`, {
                        productId: this.productId,
                        quantity: this.quantity,
                        unit: this.unit,
                        ...this.csrf
                    });

                    const newGroups = this.groups.map(x => ({
                        ...x,
                        productIDs: (x.id == group.id) ? data.products : x.productIDs,
                        productsByUnit: (x.id == group.id) ? {
                            ...x.productsByUnit,
                            [this.productId]: {
                                ...(x.productsByUnit[this.productId] ?? {}),
                                [this.unit]: this.quantity
                            }
                        } : x.productsByUnit
                    }));

                    // update product group to include new product id
                    this.$emit("update:groups", [
                        ...newGroups
                    ]);

                    this.setSuccessMessage(group);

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
                    await this.addToProductGroup(data.created_group);

                    
                    // add group to new group list, with product in product IDs
                    this.$emit("update:groups", [
                        ...(this.groups ?? []),
                        {
                            ...data.created_group,
                            productIDs: [this.productId],
                            productsByUnit: {
                                [this.productId]: {
                                    [this.unit]: this.quantity
                                }
                            }
                        }
                    ]);


                } catch (error) {
                    
                } finally {
                    this.isLoading = false;
                }
                

                this.open = false;
                this.newGroupName = "";

            },

            setSuccessMessage(group) {
                const url = `/my-account?page=product-groups&group_id=${group.id}`;
                this.successMessage = `Added to group <a style="color: inherit;" href="${url}">${group.name}</a>`;
            },

            _setMinWidth() {
                if (!this.isMounted) return;

                const container = this.$refs.container;
                const dropdown = this.$refs.dropdown;

                container.style.removeProperty('min-width');
                this.$forceUpdate();
                container.style.minWidth = dropdown.offsetWidth + 'px';
            },

            _productIsInGroup(group) {
                return !!group.productsByUnit[this.productId]?.[this.unit];
                // return group.productIDs?.filter(id => id == this.productId)?.length > 0;
            }
        }
    }
</script>
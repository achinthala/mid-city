<template>
    <h3>Your Product Groups</h3>
    <div class="o-header-filters o-header-filters--product-groups">
        <Select
            ref="categorySelector"
            class="o-select--rounded o-select--light"
            v-model:value="selectedCategory"
            :options="categoryOptions"
            @change="selectCategory($event)"
            :disabled="groupChangeDisabled"
            :allowNone="true"
            noneSelectedLabel="All Categories"
            :useEmptyOption="true"
            emptyOptionLabel="All"
        />
        <Select
            ref="groupSelector"
            class="o-select--rounded o-select--light"
            :options="groupOptions"
            @change="selectGroup($event)"
            :disabled="groupChangeDisabled"
            :label="groupSelectorLabel"
        />
        <div class="o-header-filters__subgroup">
            <button
                class="o-link"
                @click="openNewGroupEditor"
                :disabled="groupChangeDisabled"
            >
                Create New Group
            </button>
            <button
                v-if="selectedGroup && !state.creatingNewGroup"
                class="o-link u-ml-xs"
                @click="duplicateSelectedGroup"
                :disabled="groupChangeDisabled"
            >
                Duplicate Group
            </button>
        </div>
    </div>
    <hr class="o-callout__divider" />
    <div v-if="state.loadingGroupData" class="u-p-md u-text-center">
        <Loading size="32px" type="ellipse" />
    </div>
    <div class="o-modules o-modules--sm o-my-account-panel__expand-on-desktop" v-else-if="selectedGroup" >

        <!-- Group Details -->
        <div class="o-modules__block">
            <div class="o-my-account-panel__split-view">
                <!-- EDITING (show inputs) -->
                <template v-if="state.editingGroup">
                    <div class="o-my-account-panel__details">
                        <!-- edit category -->
                        <div class="u-flex u-mb-xs">
                            <div>
                                <label for="category" >Category:</label>
                                <Select
                                    name="category"
                                    class="o-select o-select--sm o-select--light o-select--rounded"
                                    style="font-size: 12px"
                                    v-model:value="selectedGroupEdits.category"
                                    :options="[
                                        ...categoryOptions,
                                        {
                                            label: 'New Category',
                                            value: '__new__'
                                        }
                                    ]"
                                    :allowNone="true"
                                    noneSelectedLabel="None"
                                    :useEmptyOption="true"
                                    emptyOptionLabel="None"
                                />
                            </div>
                            <div v-if="selectedGroupEdits.category == '__new__'" class="u-ml-sm">
                                <label for="new_category">Category Name:</label>
                                <input
                                    id="new_category"
                                    type="text"
                                    class="o-input o-input--with-border"
                                    v-model="selectedGroupEdits.newCategory"
                                    :disabled="state.updating"
                                />
                            </div>
                        </div>
                        <!-- Group Title -->
                        <label for="group_name">Group Title:</label>
                        <input
                            id="group_name"
                            type="text"
                            class="o-input o-input--with-border"
                            v-model="selectedGroupEdits.name"
                            :disabled="state.updating"
                        />
                        <!-- public -->
                        <div class="u-my-xs u-inline-block">
                            <SingleCheckbox
                                v-model:value="selectedGroupEdits.private"
                                :rounded="true"
                                :small="true"
                                label="Private:"
                                :label-first="true"
                            />
                        </div>
                        <label for="group_description">Description:</label>
                        <textarea
                            class="o-input o-input--with-border"
                            rows="4"
                            v-model="selectedGroupEdits.description"
                            :disabled="state.updating"
                        ></textarea>

                        <button
                            v-if="state.creatingNewGroup"
                            class="o-link u-mt-sm"
                            @click="createNewGroup"
                            :disabled="state.updating"
                        >
                            Save Group
                        </button>
                        <button
                            v-else
                            class="o-link u-mt-sm"
                            @click="saveSelectedGroupDetails"
                            :disabled="state.updating"
                        >
                            Save Details
                        </button>

                        <div v-if="_hasMessages('details')" class="u-mt-xxs">
                            <p v-if="messages.details.success" class="o-message o-message--success">{{ messages.details.success }}</p>
                            <p v-if="messages.details.error" class="o-message o-message--error">{{ messages.details.error }}</p>
                        </div>
                    </div>
                    <div>
                        <button
                            class="o-link o-link--danger u-mr-xs u-mt-xs"
                            @click="discardSelectedGroupEdits"
                            :disabled="state.updating"
                        >
                            <template v-if="state.creatingNewGroup">Discard Group</template>
                            <template v-else>Discard Changes</template>
                        </button>
                        <button
                            v-if="!state.creatingNewGroup"
                            class="o-link u-mr-xs u-mt-xs"
                            @click="saveSelectedGroupDetails"
                            :disabled="state.updating"
                        >
                            Save Details
                        </button>
                    </div>
                </template>

                <!-- STANDARD VIEW (details in text) -->
                <template v-else-if="selectedGroup">
                    <div class="o-my-account-panel__details">
                        <label><h4>{{ selectedGroup.name }}</h4></label>
                        <p v-if="selectedGroup.category">Category: {{ selectedGroup.category }}</p>
                        <p>{{ selectedGroupOwnershipDetailsDisplay }}</p>
                        <template v-if="selectedGroup.description">
                            <label>Description:</label>
                            <p>{{ selectedGroup.description }}</p>
                        </template>
                    </div>
                    <div>
                        <button
                            class="o-link u-mr-xs u-mt-xs"
                            @click="exportSelectedGroup"
                            :disabled="state.updating"
                        >
                            <span v-if="state.exporting" style="display: inline-block; margin-right: 4px;"><Loading size="1em"/></span>
                            Export <img style="margin-left: 4px" svg-inline src="@/images/icons/download.svg"/>
                        </button>
                        <button
                            v-if="selectedGroup.editable"
                            class="o-link u-mr-xs u-mt-xs"
                            @click="editSelectedGroup"
                            :disabled="state.exporting"
                        >
                            Edit Details
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <!-- Products Table -->
        <div class="o-modules__block">
            <div id="product-group-details">
                <div class="u-mb-xs u-text-right">
                    <div class="c-table-nav">
                        <button
                            class="c-table-nav__btn"
                            :title="this.selectedGroup?.editable ? 'custom sort' : 'list'"
                            v-bind:class="{
                                selected: tableSortMethod == 'custom'
                            }"
                            @click="selectTableSortMethod('custom')"
                        >
                            <img
                                v-if="this.selectedGroup?.editable"
                                svg-inline
                                src="@/images/icons/sort-arrows.svg"
                            />
                            <img
                                v-else
                                svg-inline
                                class="svg-stroke"
                                src="@/images/icons/list.svg"
                            />
                        </button>
                        <button
                            class="c-table-nav__btn"
                            title="table sort"
                            v-bind:class="{
                                selected: tableSortMethod == 'table'
                            }"
                            @click="selectTableSortMethod('table')"
                        >
                            <img
                                svg-inline
                                src="@/images/icons/sort-down.svg"
                            />
                        </button>
                    </div>
                </div>
                <div
                    class="o-my-account-panel__table"
                    v-if="selectedGroup.products.length"
                >
                    <div class="o-table o-table--product-groups">
                        <div class="o-table__tHead u-hide-mobile-lg-down">
                            <div class="o-table__col" data-col="checkbox" title="Select/Deselect All">
                                <Checkbox
                                    v-model:data="selectedGroupLineIds"
                                    value="all"
                                    @valueChanged="_checkAllClicked"
                                    :rounded="true"
                                />
                            </div>
                            <div class="o-table__col" data-col="qty" title="Quantity">Quantity</div>
                            <div class="o-table__col" data-col="unitSelect" title="Unit">Unit</div>
                            <div class="o-table__col" v-bind:class="{'o-table__col--sortable': isTableSort}" data-col="product" @click="sort('title')" title="Product Details">
                                Product
                                <div
                                    v-if="sortField == 'title'"
                                    class="o-table__sort-arrow"
                                    v-bind:class="{
                                        up: sortDirection == 'ASC'
                                    }"
                                >
                                    <img
                                        v-if="isTableSort"
                                        svg-inline
                                        src="@/images/icons/down-chevron.svg"
                                    />
                                </div>
                            </div>
                            <div class="o-table__col" v-bind:class="{'o-table__col--sortable': isTableSort}" data-col="unit" @click="sort('product_id')" title="MC #">
                                MC #
                                <div
                                    v-if="sortField == 'product_id'"
                                    class="o-table__sort-arrow"
                                    v-bind:class="{
                                        up: sortDirection == 'ASC'
                                    }"
                                >
                                    <img
                                        v-if="isTableSort"
                                        svg-inline
                                        src="@/images/icons/down-chevron.svg"
                                    />
                                </div>
                            </div>
                            <div class="o-table__col" v-bind:class="{'o-table__col--sortable': isTableSort}" data-col="stock" @click="sort('productData.total')" title="Qty Available">
                                Available
                                <div
                                    v-if="sortField == 'productData.total'"
                                    class="o-table__sort-arrow"
                                    v-bind:class="{
                                        up: sortDirection == 'ASC'
                                    }"
                                >
                                    <img
                                        v-if="isTableSort"
                                        svg-inline
                                        src="@/images/icons/down-chevron.svg"
                                    />
                                </div>
                            </div>
                            <div class="o-table__col" v-bind:class="{'o-table__col--sortable': isTableSort}" data-col="unitPrice" @click="sort('productData.price')" title="Unit Price">
                                Unit Price
                                <div
                                    v-if="sortField == 'productData.price'"
                                    class="o-table__sort-arrow"
                                    v-bind:class="{
                                        up: sortDirection == 'ASC'
                                    }"
                                >
                                    <img
                                        v-if="isTableSort"
                                        svg-inline
                                        src="@/images/icons/down-chevron.svg"
                                    />
                                </div>
                            </div>
                            <!-- add sortable column for custom sort -->
                            <div v-if="groupLineDragAndDropEnabled" class="o-table__col" data-col="sortGrab" title="sort">
                                <span class="o-table__col-icon">
                                    <img
                                        svg-inline
                                        src="@/images/icons/sort-arrows.svg"
                                    />
                                </span>
                            </div>
                        </div>
                        <div class="o-table__tHead u-hide-mobile-lg-up">
                            <div class="o-table__col" data-col="checkbox">
                                <Checkbox
                                    v-model:data="selectedGroupLineIds"
                                    value="all"
                                    @valueChanged="_checkAllClicked"
                                    :rounded="true"
                                />
                            </div>
                            <div class="o-table__col" data-col="product">Product</div>
                        </div>
                        <div class="o-table__tBody" :style="`position: relative; ${state.updatingCustomOrder ? 'opacity: 0.6' : ''}`">
                            <div v-if="state.updatingCustomOrder" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background-color: #eee; opacity: 0.7; display: flex; align-items: center; justify-content: center;">
                                <Loading />
                            </div>
                            <div
                                v-for="(row, index) in selectedGroupSortedRows"
                                v-bind:key="`group_row_${index}`"
                                class="o-table__row"
                                v-bind:class="{
                                    'drop-zone': groupLineDragAndDropEnabled,
                                    'drag-el': groupLineDragAndDropEnabled,
                                    'dragging': row.id == draggingRow?.id,
                                    'dragging-over': row.id == draggingOverRow?.id,
                                    'drop-before': row.id == draggingOverRow?.id && draggingOverRow?.position <= draggingRow?.position,
                                    'drop-after': row.id == draggingOverRow?.id && draggingOverRow?.position > draggingRow?.position,
                                }"
                                :draggable="isDraggable(row)"
                                @dragstart="startDragLineItem($event, row)"
                                @dragend="endDragLineItem($event)"
                                @drop.prevent="onDropLineItem(row)"
                                @dragover.prevent="dragOverDropZone(row)"
                                @dragenter.prvent
                            >
                                <div class="o-table__col" data-col="checkbox">
                                    <Checkbox
                                        v-model:data="selectedGroupLineIds"
                                        :value="row.id"
                                        :rounded="true"
                                    />
                                </div>
                                <div class="o-table__col" data-col="qty">
                                    <strong class="u-hide-mobile-lg-up">Qty:</strong>
                                    <input
                                        class="o-table__input"
                                        type="number"
                                        min="1"
                                        step="1"
                                        v-model="row.qty"
                                        @input="state.itemDataChanged = true"
                                        @focusout="validateQty(row)"
                                    >
                                </div>
                                <div class="o-table__col" data-col="unitSelect">
                                    <Select
                                        v-if="row.product.uoms?.length > 1"
                                        class="o-select--sm"
                                        :options="row.product.uoms"
                                        v-model:value="row.pricing_uom"
                                        key-for-selected-value="um"
                                        @change="state.itemDataChanged = true"
                                    />
                                    <template v-else>{{ row.product.uoms[0]?.label }}</template>
                                </div>
                                <div class="o-table__col" data-col="product">
                                    <div class="u-mr-sm">
                                        <a class="o-product-image" :href="row.product.url">
                                            <img
                                                class="o-table__productImage"
                                                :src="row.product.image.src"
                                                :srcset="row.product.image.srcset"
                                                :alt="row.product.image.alt"
                                                sizes="200px"
                                            >
                                        </a>
                                    </div>
                                    <div
                                        class="o-table__productTitle"
                                        v-bind:class="{
                                            'o-table__productTitle--error' : productErrors[row.product?.id ?? 0]?.length
                                        }"
                                    >
                                        <h3><a :href="row.product.url">{{ row.product.title }}</a></h3>
                                        <p class="u-hide-mobile-lg-up">
                                            <strong>MC#: </strong><span>{{ row.product.product_id }}</span>
                                        </p>
                                        <p v-if="row.product.model_number">
                                            <strong>Model#: </strong>
                                            <span>{{ row.product.model_number }}</span>
                                        </p>
                                        <p v-if="getQtyMessage(row)" style="font-size: 12px;">{{ getQtyMessage(row) }}</p>
                                    </div>
                                </div>
                                <div class="o-table__col u-hide-mobile-lg-down" data-col="unit">
                                    <span>{{ row.product.product_id }}</span>
                                </div>
                                <div class="o-table__col" data-col="stock">
                                    <Loading v-if="state.loadingProductData && !this.productData[row.product.product_id]" type="ellipse" />
                                    <template v-else>
                                        <strong class="u-hide-mobile-lg-up">Availability: </strong>
                                        {{ productData[row.product.product_id]?.total ?? 'N/A' }}
                                    </template>
                                </div>
                                <div class="o-table__col" data-col="unitPrice">
                                    <Loading v-if="state.loadingProductData && !this.productData[row.product.product_id]" type="ellipse" />
                                    <template v-else>
                                        <strong class="u-hide-mobile-lg-up">Unit Price: </strong>
                                        {{ getUnitPrice(row) }}
                                    </template>
                                </div>   
                                <div v-if="groupLineDragAndDropEnabled" class="o-table__col o-table__drag-handle" data-col="sortGrab">
                                    <div class="o-table__grab" title="drag to re-order" @mousedown="draggableRow = row.id">
                                        <img
                                            svg-inline
                                            src="@/images/icons/grab-vertical.svg"
                                        />
                                    </div>
                                </div>
                            </div>   
    
                        </div>
                        <!-- <div class="o-table__tBody u-hide-mobile-lg-up">
                            <div
                                v-for="(row, index) in selectedGroupSortedRows"
                                v-bind:key="`group_row_${index}`"
                                class="o-table__row"
                            >
                                <div class="o-table__col" data-col="checkbox">
                                    <Checkbox
                                        v-model:data="selectedGroupLineIds"
                                        :value="row.id"
                                        :rounded="true"
                                    />
                                </div>
                                <div class="o-table__col" data-col="product">
    
                                </div>
                            </div>
                        </div> -->
                    </div>
                </div>
                <p
                    class="o-my-account-panel__centered-message"
                    v-else
                >
                    {{ emptyGroupMessage }}
                </p>
    
                <!-- Product Search Bar -->
                <div v-if="selectedGroup.editable">
                    <ProductSearchBar
                        placeholder="+ Add a Product"
                        :clearQueryOnSelect="true"
                        :disabledItems="selectedGroupItemIds"
                        disabledMessage="(already in group)"
                        @select="addProductFromSearch"
                    />
                    <div
                        v-if="state.itemDataChanged"
                        class="u-mt-xs"
                    >   
                        <button
                            class="o-link"
                            @click="saveProductQuantities"
                            :disabled="state.updating"
                        >
                            Save Quantities
                        </button>
                        <span class="u-inline-block u-mr-xxs" style="margin-left: 4px; width: 14px;">
                            <Loading v-if="state.savingQuantities" size="14px" />
                        </span>
                        <button
                            class="o-link o-link--danger"
                            @click="restoreItemData"
                            :disabled="state.updating"
                        >Discard Changes</button>
                    </div>

                    <div v-if="_hasMessages('updateProducts')" class="u-mt-xxs">
                        <p v-if="messages.updateProducts.success" class="o-message o-message--success">{{ messages.updateProducts.success }}</p>
                        <p v-if="messages.updateProducts.error" class="o-message o-message--error">{{ messages.updateProducts.error }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Buttons -->
        <div class="o-modules__block">
            <div class="o-my-account-panel__flex-row" style="--flex-gap: 20px;">
                <div class="o-my-account-panel__flex-row" style="--flex-gap: 10px; margin-right: auto">
                    <template v-if="selectedGroup.products.length">
                        <AddMultipleToCartButton
                            :items="itemsForCart"
                            :disabled="state.updating || !selectedProducts.length"
                            :showMessages="false"
                            :csrf="csrf"
                            :loggedIn="loggedIn"
                            @updateCart="$emit('update-cart', $event)"
                            @loading="_addToCartStateChange($event)"
                            @success="addMessage('products', 'success', $event.message)"
                            @failure="_handleAddToCartFailure($event)"
                        />
                        <button
                            v-if="selectedGroup.editable"
                            class="o-btn"
                            @click="removeSelectedFromGroup"
                            :disabled="state.updating || !selectedProducts.length"
                            v-bind:class="{
                                disabled: !selectedProducts.length
                            }"
                        >
                            Remove From Group
                            <Loading v-if="state.removingFromGroup" size="1em" />
                        </button>
                    </template>
                </div>
                <div v-if="selectedGroup?.editable && !state.creatingNewGroup" >
                    <button class="o-link o-link--danger" @click="deleteSelectedGroup">Delete Product Group</button>
                </div>
            </div>
            <div v-if="_hasMessages('products')" class="u-mt-xxs">
                <p v-if="messages.products.success" class="o-message o-message--success">{{ messages.products.success }}</p>
                <p v-if="messages.products.error" class="o-message o-message--error">{{ messages.products.error }}</p>
            </div>
            <div class="u-pb-xxs"></div>
        </div>
    </div>

    <!-- NO GROUP SELECTED -->
    <p v-else class="o-my-account-panel__centered-message">
        <span v-if="messages.group?.error" class="o-message o-message--error">
            {{ messages.group.error }}
        </span>
        <template v-else>
            No Group Selected.
        </template>
    </p>

</template>

<script>

import AddMultipleToCartButton from '../products/AddMultipleToCartButton';
import Checkbox from '../Checkbox.vue';
import SingleCheckbox from '../SingleCheckbox.vue';
import Loading from '../Loading';
import Select from '../Select';
import axios from 'axios';
import ProductSearchBar from '../ProductSearchBar.vue';
import { qtyConstraintMessage, productIsRestricted, userCanAccessProduct } from 'helpers/products';


export default {
    props: {
        groups: {
            type: Array,
            required: false,
            default: function() {
                return [];
            }
        },
        csrf: Object,
        user: Object,
        loggedIn: {
            type: Boolean,
            required: false,
            default: true,
        },
        productData: {
            type: Object,
            required: false,
            default: {}
        }
    },
    data() {
        return {
            apiBaseUrl: '/api/product-groups',
            selectedCategory: null,
            selectedGroup: null,
            selectedGroupEdits: null,
            
            // selected group table
            selectedGroupLineIds: [],
            selectedGroupOriginalItems: {},

            // storing prices
            // productData: {},

            // states
            state: {
                editingGroup: false,
                creatingNewGroup: false,
                loadingGroupData: false,
                loadingProductData: false,
                updating: false,
                removingFromGroup: false,
                itemDataChanged: false,
                exporting: false,
                savingQuantities: false,
                updatingCustomOrder: false,
            },

            tableSortMethod: 'custom',
            sortField: 'title',
            sortDirection: 'DESC',

            // messages
            messages: {
            },
            productErrors: {},

            // drag and drop 
            draggableRow: null,
            draggingRow: null,
            draggingOverRow: null,

        }
    },

    computed: {
        sortedCategories() {
            const categories = this.groups
                .map(group => group.category) // get categories
                .filter(x => x) // filter null
                .filter((cat, index, list) => list.indexOf(cat) == index); // only unique

            
            return categories.sort((a, b) => a.toLowerCase() > b.toLowerCase() ? 1 : -1);
        },
        categoryOptions() {
            // TODO - build
            return this.sortedCategories.map(category => ({
                label: category,
                value: category
            }));
        },
        categorySelectorLabel() {
            if (this.state.creatingNewGroup) return "-";

            return this.selectedCategory ?? 'Select a Category';
        },

        sortedGroups() {
            // filter groups
            let filteredGroups = this.groups.filter(group => (!this.selectedCategory || group.category?.toLowerCase() == this.selectedCategory.toLowerCase()));
            
            return filteredGroups.sort((a, b) => this._groupLabel(a).toLowerCase() > this._groupLabel(b).toLowerCase() ? 1 : -1);
        },
        groupOptions() {

            return this.sortedGroups.map(group => ({
                label: this._groupLabel(group),
                value: group.id
            }));
        },
        groupSelectorLabel() {
            if (this.state.creatingNewGroup) return "(draft)";

            return this._groupLabel(this.selectedGroup) ?? 'Select a Group';
        },

        selectedGroupOwnershipDetailsDisplay() {
            if (!this.selectedGroup) return "";

            let details = [
                this.selectedGroup?.private ? "Private" : "Public",
                this.selectedGroup.owner?.name
            ].filter(d => d);

            return details.join(" | ");
        },

        emptyGroupMessage() {
            let message = "This product group is empty.";
            if (this.selectedGroup?.editable) {
                message += " Please add some products.";
            }
            
            return message;
        },

        selectedGroupSortedRows() {
            if (!this.selectedGroup?.products?.length) return [];

            // custom order
            if (this.tableSortMethod == 'custom') {
                return this.selectedGroup.products.sort((a, b) => a.position > b.position ? 1 : -1);
            }


            // table sort
            return this.selectedGroup.products.sort((a, b) => {
                // check ASC vs DESC
                let direction = this.sortDirection == 'DESC' ? 1 : -1;

                // set comparison fields based on sortField

                let fieldA = a.product?.[this.sortField];
                let fieldB = b.product?.[this.sortField];

                if (this.sortField.startsWith('productData.')) {
                    let subField = this.sortField.split('.')[1];
                    fieldA = this.productData[a.product?.product_id]?.[subField];
                    fieldB = this.productData[b.product?.product_id]?.[subField];
                }

                // if comparing strings, ignore case
                if (typeof(fieldA) == 'string') {
                    fieldA = fieldA?.toLowerCase();
                    fieldB = fieldB?.toLowerCase();
                }

                // compare fields
                let sort = fieldA > fieldB ? 1 : -1;
                if (fieldA == fieldB) {
                    sort = a.original_pricing_uom?.qty > b.original_pricing_uom?.qty ? 1 : -1;
                }

                // modify comparison with sort direction
                return sort * direction;
            });
        },

        selectedLines() {

        },

        selectedProducts() {
            return this.selectedGroupLineIds
                // .filter(opt => opt != 'all')
                .map(selected => this.selectedGroup?.products.find(row => row.id == selected))
                .filter(x => x);
        },

        selectedGroupItemIds() {
            return this.selectedGroup.products.map(line => line.product.id);
        },

        formattedItemsForCreate() {
            return this.selectedGroup?.products.map(row => ({
                id: row.product.id,
                qty: row.qty,
                unit: row.pricing_uom?.um
            }));
        },

        formattedItemsForUpdate() {
            const obj = {};
            this.selectedGroup?.products.forEach(row => {
                if (!row.id) return;

                obj[row.id] = {
                    qty: row.qty,
                    unit: row.pricing_uom?.um,
                    position: row.position,
                }
            });

            return obj;
        },

        itemsForCart() {

            const data = {};
            // track all product quantities and units
            this.selectedProducts.forEach(row => {
                const itemId = row.product.id;
                const unit = row.pricing_uom?.um ?? 'ea';

                if (!data[itemId]) data[itemId] = {};

                if (!data[itemId][unit]) data[itemId][unit] = {
                    productId: row.product.product_id,
                    title: row.product.title,
                    qty: 0,
                };
                data[itemId][unit]['qty'] += parseInt(row.qty);
            });

            // now compile for cart
            const items = [];
            for (const [itemId, itemData] of Object.entries(data)) {
                for (const [unit, unitData] of Object.entries(itemData)) {
                    items.push({
                        id: itemId,
                        unit: unit,
                        ...unitData
                    });
                }
            }
            return items;
        },

        // STATES
        groupChangeDisabled() {
            return this.state.editingGroup || this.state.loadingGroupData || this.state.updating;
        },
        isTableSort() {
            return this.tableSortMethod == 'table';
        },
        groupLineDragAndDropEnabled() {
            return this.tableSortMethod == 'custom' && this.selectedGroup?.editable;
        }
    },

    created() {
        const params = new URLSearchParams(window.location.search);
        this.initialGroupId = params.get('group_id');

        this.getGroupDetails(this.initialGroupId ?? this.sortedGroups[0]?.id);
    },

    mounted() {
        if (this.initialGroupId) {
            // update select module to match
            this.$refs.groupSelector.setValue(parseInt(this.initialGroupId));
        }
    },

    methods: {
        selectCategory(category) {
            this._clearMessagesAndErrors();

            this.selectedCategory = category?.value;

            if (!this.selectedCategory) return;

            // check group filter
            if (this.selectedGroup?.category?.toLowerCase() != this.selectedCategory.toLowerCase()) {
                if (this.groupOptions?.length) {
                    this.selectedGroup = this.sortedGroups[0];
                    this.selectGroup(this.groupOptions[0]);
                    this.$refs.groupSelector.setValue(this.selectedGroup?.id);
                } else {
                    this.deselectGroup();
                }
            }
        },

        async selectGroup(group) {

            this._clearMessagesAndErrors();

            this._updateUrl(group?.value);

            // temporarily set the category to null to keep the same group selector label
            this.selectedGroup = {
                ...(this.selectedGroup ?? {}),
                name: group?.label,
                category: null,
            };
            await this.getGroupDetails(group?.value);

            this.selectedGroupLineIds = [];
            this.selectedGroupEdits = null;
        },
        deselectGroup() {
            this.$refs.groupSelector.clearSelection();
            this.selectedGroupLineIds = [];
            this.$forceUpdate();
        },
        editSelectedGroup() {
            this.selectedGroupEdits = {...this.selectedGroup};
            this.state.editingGroup = true;
        },
        openNewGroupEditor() {
            if (this.groupChangeDisabled) return;
            
            this.state.creatingNewGroup = true;
            this.selectedGroup = {
                id: null,
                name: "",
                description: "",
                products: [],
                private: false,
            };
            // this.restoreItemData();
            this.$refs.groupSelector.setValue(null);
            this.editSelectedGroup();
        },

        async createNewGroup() {
            if (this.state.updating) return;

            try {
                this.state.updating = true;

                const {data} = await axios.post(`${this.apiBaseUrl}/new`, {
                    ...this.csrf,
                    groupName: this.selectedGroupEdits.name,
                    category: this.selectedGroupEdits.category,
                    newCategory: this.selectedGroupEdits.newCategory,
                    description: this.selectedGroupEdits.description,
                    private: this.selectedGroupEdits.private,
                    products: this.selectedGroup?.id ? this.formattedItemsForCreate : null,
                });

                // sync updated groups list
                this.$emit('update:groups', [
                    ...this.groups,
                    {
                        ...data.created_group,
                        products: [],
                    }
                ]);
                this.$forceUpdate();
                this.$nextTick(() => {
                    this.state = {
                        ...this.state,
                        updating: false,
                        creatingNewGroup: false,
                        editingGroup: false,
                    }
                    const newGroup = this.groupOptions.find(g => g.value == data.created_group.id);
                    this.selectGroup(newGroup);
                })
            } catch (error) {
                console.error(error);
            } finally {
                this.state.updating = false;
            }

        },
        async duplicateSelectedGroup() {
            if (!this.selectedGroup) return;
            if (this.groupChangeDisabled) return;

            this.selectedGroupEdits = {
                ...this.selectedGroup,
                name: this.selectedGroup.name + " (copy)",
            };
            if (!this.selectedGroup.editable) this.selectedGroupEdits.private = true;

            await this.createNewGroup();

            this.$refs.groupSelector.setValue(parseInt(this.selectedGroup?.id));

        },
        async saveSelectedGroupDetails() {
            if (this.state.updating) return;

            this._clearMessagesAndErrors();

            try {
                this.state.updating = true;
                const {data} = await axios.put(`${this.apiBaseUrl}/${this.selectedGroup.id}/update`, {
                    ...this.csrf,
                    groupName: this.selectedGroupEdits.name,
                    category: this.selectedGroupEdits.category,
                    newCategory: this.selectedGroupEdits.newCategory,
                    description: this.selectedGroupEdits.description,
                    private: this.selectedGroupEdits.private,
                });

                // SUCESS
                this._updateStoredDetailsForSelectedGroup(data);
                this.state.editingGroup = false;

            } catch (error) {
                // FAILED
                console.error(error);
                const errorMessage = error.response?.data?.message ?? "ERROR: Could not save changes to product group";
                this.addMessage('details', 'error', errorMessage);
                
            } finally {
                this.state.updating = false;
            }
        },
        discardSelectedGroupEdits() {

            this._clearMessagesAndErrors();

            this.state.editingGroup = false;
            this.selectedGroupEdits = null;

            if (this.state.creatingNewGroup) {
                this.state.creatingNewGroup = false;
                this.deselectGroup();
            }
        },

        async getGroupDetails(id) {
            if (!id) {
                this._applyGroupData(null);
                return;
            }

            try {
                this.state.loadingGroupData = true;
                const {data} = await axios.get(`${this.apiBaseUrl}/${id}`, {
                    ...this.csrf
                });
                
                this._applyGroupData(data);
            } catch (error) {
                console.error(error);
                this._applyGroupData(null);
                this.addMessage('group', 'error', "Could not load the requested product group");
            } finally {
                this.state.loadingGroupData = false;
            }

        },

        addProductFromSearch(result) {
            this.addToProductGroup(this.selectedGroup.id, result.item_id, result.title);
            this.getProductData([result.id]);
        },


        async addToProductGroup(groupId, productId, productTitle = null) {
            if (!productId) return;

            try {
                this._clearMessagesAndErrors();

                const {data} = await axios.post(`${this.apiBaseUrl}/${groupId}/add`, {
                    productId: productId,
                    quantity: 1,
                    return_details: true,
                    ...this.csrf
                });

                this.updateGroupWithNewProductData(data.products);

                this.addMessage('updateProducts', 'success', `${(productTitle ?? "Product")} added to group!`);

                // alert("SUCCESS!");
            } catch(error) {
                console.error(error);
                this.addMessage('updateProducts', 'error', "Failed to add product.");

            } finally {

            }
        },


        async removeSelectedFromGroup() {
            
            try {
                this._clearMessagesAndErrors();

                // update states
                this.state.removingFromGroup = true;
                this.state.updating = true;

                const {data} = await axios.post(`${this.apiBaseUrl}/${this.selectedGroup.id}/remove`, {
                    products: this.selectedGroupLineIds.filter(id => id != 'all'),
                    ...this.csrf
                });

                this.updateGroupWithNewProductData(data.products);

            } catch(error) {
                console.error(error);
                this.addMessage('products', 'error', "An error occurred when trying to remove the selected products. Please refresh the page and try again.");
            } finally {
                this.state.removingFromGroup = false;
                this.state.updating = false;
            }
        },

        updateGroupWithNewProductData(productData) {
            const newProducts = productData.map(row => {
                const currentMatch = this.formattedItemsForUpdate[row.id];
                return {
                    ...row,
                    original_pricing_uom: row.pricing_uom,
                    //get from updated
                    qty: currentMatch?.qty ?? row.qty,
                    pricing_uom: currentMatch?.pricing_uom ?? row.pricing_uom,
                    position: currentMatch?.position ?? row.position,
                }
            });

            this.selectedGroup.products = newProducts;

            // remove from original items
            this.selectedGroupOriginalItems = this.selectedGroupOriginalItems.filter(row => {
                return !!this.formattedItemsForUpdate[row.id];
            });

            // clear all selected
            this.selectedGroupLineIds = [];

            this._syncUpdatedGroupToParent();
        },

        async deleteSelectedGroup() {
            const group = this.selectedGroup;
            if (!confirm(`Do you want to delete group "${group.name}"?`)) return;

            try {
                this.state.updating = true;
                this._clearMessagesAndErrors();

                const {data} = await axios.delete(`${this.apiBaseUrl}/${group.id}`, {
                    data: {
                        ...this.csrf
                    }
                });

                // remove from groups list
                const newGroupList = this.groups.filter(g => g.id != this.selectedGroup.id);
                this.$emit('update:groups', newGroupList);

                // clear group selection
                this.deselectGroup();

            } catch(error) {
                console.error(error);
                this.addMessage('products', 'error', error.response?.data?.message ?? 'ERROR: Could not delete product group');
            } finally {
                this.state.updating = false;
            }
        },
        storeOriginalItemData() {
            // this.$forceUpdate();
            this.$nextTick(() => {
                this.selectedGroupOriginalItems = JSON.parse(JSON.stringify(this.selectedGroup?.products ?? []));

                this.state.itemDataChanged = false;
            })
        },

        restoreItemData() {
            this.selectedGroup.products = JSON.parse(JSON.stringify(this.selectedGroupOriginalItems.map(row => ({
                ...row,
                original_pricing_uom: row.pricing_uom
            }))));

            this.state.itemDataChanged = false;
            this.selectedGroupLineIds = [];
            this.$forceUpdate();
        },

        async saveProductQuantities() {
            if (this.state.updating) return;

            try {
                this.state.updating = true;
                this.state.savingQuantities = true;
                this._clearMessagesAndErrors();

                // save to craft
                const {data} = await axios.put(`${this.apiBaseUrl}/${this.selectedGroup.id}/update`, {
                    ...this.csrf,
                    lines: this.formattedItemsForUpdate,
                });

                this.selectedGroup.products = data.products.map(row => ({
                    ...row,
                    original_pricing_uom: row.pricing_uom
                }));
    
                // store data locally
                this.storeOriginalItemData();

                // emit updated data to parent
                this._syncUpdatedGroupToParent();

                this.addMessage('updateProducts', 'success', "Quantities updated!");
                
            } catch (error) {
                console.error(error);
                this.addMessage('updateProducts', 'error', "An error occurred.");
            } finally {
                this.state.updating = false;
                this.state.savingQuantities = false;
            }
        },


        async loadProductDataIncrementally() {
            if (!this.selectedGroup) return;

            // set batch size of products to load
            const batchSize = 8;

            // get products in the selected group that do not have data loaded
            let ids = this.selectedGroup.products.filter(row => !this.productData[row.product.product_id]).map(row => row.product.product_id);

            // get product data for the first (batchSize) products
            const success = await this.getProductData(ids.slice(0, batchSize));

            // if successful, and unloaded products remain, call this function recursively
            if (success) {
                if (this.selectedGroup.products.filter(row => !this.productData[row.product.product_id]).length) {
                    this.loadProductDataIncrementally();
                }
            }
        },

        async getProductData(productIds) {
            let success = true;
            try {
                if (!productIds.length) return;

                this.state.loadingProductData = true;

                const {data} = await axios.get(`/api/eclipse/products/price-inventories?productIds=${productIds.join(",")}`, {
                    ...this.csrf
                });

                if (data) {
                    data.forEach(product => {
                        this.productData[product.productId] = {...product};
                    });
                    this.$forceUpdate();
                } else {
                    // log message about needing to log in?
                }
            } catch(error) {
                success = false;
                console.error(error);
            } finally {
                this.state.loadingProductData = false;
                return success;
            }
        },

        async exportSelectedGroup() {
            if (!this.selectedGroup?.id) return;
            if (this.state.updating) return;

            this.state.updating = true;
            this.state.exporting = true;

            try {

                const res = await axios.post(
                    `${this.apiBaseUrl}/${this.selectedGroup.id}/export`,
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

                link.download = `Mid-City Product Group - ${this.selectedGroup.name}.xlsx`;
                link.click();

                URL.revokeObjectURL(link.href);
                
            } catch (error) {
                console.error(error);
                
            } finally {
                this.state.updating = false;
                this.state.exporting = false;
            }
        },

        updateSelectedCategoryForGroup(group) {
            if (!this.selectedCategory || group.category?.toLowerCase() == this.selectedCategory.toLowerCase()) return;

            this.selectedCategory = group?.category;
        },

        getUnitPrice(row) {
            const item = row.product;
            const data = this.productData[item.product_id];
            if (!data || !userCanAccessProduct(this.user, item) || productIsRestricted(item)) return 'N/A';

            const price = data.price * row.pricing_uom?.qty;

            return `${ this.formatPrice(price) }/${ row.pricing_uom?.um ?? 'ea' }`;
        },
        formatPrice(price) {
            return parseFloat(price).toLocaleString("en-US", {
                style: "currency",
                currency: "USD"
            });
        },
        validateQty(item) {
            if (!item.qty) item.qty = 1;

            const increment = item?.pricing_uom?.increment ?? 1;
            if (increment <= 1) return;

            if ((item.qty % increment) != 0) {
                item.qty += (increment - item.qty % increment);
            }
        },

        getQtyMessage(item) {
            return qtyConstraintMessage(item?.pricing_uom?.increment);
        },


        sort(field) {
            // don't apply sort method if we're not in the table sort view
            if (!this.isTableSort) return;

            if (this.sortField == field) {
                // field already selected - change direction
                this.sortDirection = (this.sortDirection == 'ASC') ? 'DESC' : 'ASC';
            } else {
                // select field and reset direction
                this.sortField = field;
                this.sortDirection = 'DESC';
            }
        },

        addMessage(key, type, message) {
            this.messages = {
                ...this.messages,
                [key]: {
                    ...this.messages[key],
                    [type]: message
                }
            };
        },

        selectTableSortMethod(type) {
            if (!['table', 'custom'].includes(type)) return;

            this.tableSortMethod = type;

        },


        // Drag & Drop
        isDraggable(row) {
            if (!this.groupLineDragAndDropEnabled) return false;
            if (this.state.updatingCustomOrder) return false;

            // we have to wait to make a row draggable until the drag handle is clicked. This is tracked on the draggableRow property.
            return this.draggableRow == row.id;
        },

        startDragLineItem(event, row) {
            if (this.state.updatingCustomOrder) return;

            this.draggingRow = row;

            // clear drag over element (should be redundant)
            this.draggingOverRow = null;

            // Store data on event
            event.dataTransfer.setData('lineId', row);
        },
        endDragLineItem(event) {
            // clear dragging row and drop zone
            this.draggingRow = null;
            this.draggingOverRow = null;
            this.draggableRow = null;
        },
        onDropLineItem(dropRow) {

            let dropPosition = dropRow?.position;
            let originalPosition = this.draggingRow?.position;
            if (!dropPosition || !originalPosition || dropPosition == originalPosition) return;

            // update positions
            this.selectedGroup.products = this.selectedGroup.products.map(row => {

                let newPosition = row.position;

                if (row.position == originalPosition) {
                    // this is the dragged row
                    newPosition = dropPosition;
                } else if (originalPosition < row.position && dropPosition >= row.position) {
                    // bump up
                    newPosition -= 1;
                } else if (originalPosition > row.position && dropPosition <= row.position) {
                    // bump down
                    newPosition += 1;
                }

                return {
                    ...row,
                    position: newPosition
                }
            });

            this.setNewRowOrder();

        },
        dragOverDropZone(row) {
            this.draggingOverRow = row;
        },

        async setNewRowOrder() {

            if (this.state.updating) return;

            try {
                this.state.updating = true;
                this.state.updatingCustomOrder = true;
                this._clearMessagesAndErrors();

                // save to craft
                const {data} = await axios.put(`${this.apiBaseUrl}/${this.selectedGroup.id}/update`, {
                    ...this.csrf,
                    lines: this.formattedItemsForUpdate,
                });

                this.selectedGroup.products = data.products.map(row => ({
                    ...row,
                    original_pricing_uom: row.pricing_uom
                }));
    
                // store data locally
                this.storeOriginalItemData();

                // emit updated data to parent
                this._syncUpdatedGroupToParent();
                
            } catch (error) {
                console.error(error);
                this.addMessage('updateProducts', 'error', "An error occurred.");
            } finally {
                this.state.updating = false;
                this.state.updatingCustomOrder = false;
            }

        },

        // PRIVATE METHODS

        _hasMessages(key) {
            if (!this.messages[key]) return false;
            return Object.values(this.messages[key]).reduce((res, val) => res || val, false);
        },

        _addToCartStateChange(isLoading) {
            this.state.updating = isLoading;

            if (isLoading) {
                // clear errors
                this._clearMessagesAndErrors();
            }
        },

        _handleAddToCartFailure(event) {
            this.addMessage('products', 'error', event.message);
            this.productErrors = {...event.data.product_errors};
        },

        _clearMessagesAndErrors() {
            this.productErrors = {};
            this.messages = {};
        },

        _updateStoredDetailsForSelectedGroup(data) {
            this.selectedGroup = {
                ...this.selectedGroup,
                name: data.name,
                category: data.category,
                description: data.description,
                private: data.private,
            };

            // make sure category matches
            this.updateSelectedCategoryForGroup(this.selectedGroup);

            this._syncUpdatedGroupToParent();
        },
        _applyGroupData(group = null) {
            if (group) {
                this.selectedGroup = {
                    ...group,
                    products: group.products.map(prod => ({
                        ...prod,
                        original_pricing_uom: prod.pricing_uom
                    }))
                };
            } else {
                this.selectedGroup = null;
            }
            this.storeOriginalItemData();
            
            // load product prices
            this.loadProductDataIncrementally();
        },
        _updateUrl(groupId) {
            let url = window.location.origin + window.location.pathname + `?page=product-groups`;
            if (groupId) {
                url += `&group_id=${groupId}`;
            }
            window.history.replaceState(null, '', url);
        },
        _checkAllClicked(isSelected) {
            if (isSelected) {
                this.selectedGroupLineIds = [
                    'all',
                    ...this.selectedGroup.products.map(row => row.id)
                ];
            } else {
                this.selectedGroupLineIds = [];
            }
        },
        _syncUpdatedGroupToParent() {
            this.$emit('update:groups', this.groups.map(group => {
                if (group.id == this.selectedGroup.id) {
                    return {...this.selectedGroup};
                } else {
                    return group;
                }
            }));
        },

        _groupLabel(group) {
            if (!group) return null;
            
            if (group.category) {
                return `${group.category} - ${group.name}`;
            }

            return group.name;
        },
    },

    components: {
        AddMultipleToCartButton,
        Checkbox,
        SingleCheckbox,
        Loading,
        Select,
        ProductSearchBar,
    },
}

</script>
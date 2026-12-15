<template>
    <div class="o-my-account-panel__callout-header">
        <h3>Quick Order Pad</h3>
        <a href="/assets/files/SampleQuickPadImport.csv" class="o-link u-text-red u-hide-tablet-down" download>Sample CSV File (Template)</a>
        <label class="o-btn u-hide-tablet-down">
            Upload
            <input type="file" accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel" hidden @change="uploadFile">
        </label>
    </div>

    <!-- <div class="u-mb-sm u-text-right">
        <button class="o-link u-text-red">Sample CSV File (Template)</button>
    </div> -->

    <div>
        <div class="o-table o-table--quick-order">
            <div class="o-table__tHead">
                <div class="o-table__col" data-col="id-input">MC#</div>
                <div class="o-table__col" data-col="qty">Quantity</div>
                <div class="o-table__col" data-col="product">Product</div>
                <div class="o-table__col" data-col="stock">Available</div>
                <div class="o-table__col" data-col="unitPrice">Unit Price</div>
                <div class="o-table__col" data-col="delete"></div>
            </div>
            <div class="o-table__tBody">
                <div
                    v-for="row, index in orderRows"
                    v-bind:key="`group_row_${index}`"
                    class="o-table__row"
                    v-bind:class="{
                        'o-table__row--delete': row.remove
                    }"
                    ref="entryRows"
                >
                    <div class="o-table__col" data-col="id-input">
                        <strong class="qo-hide-mobile-up">MC#:</strong>
                        <input
                            data-product-input
                            class="o-table__input u-text-left u-px-xxs"
                            pattern="[0-9]*"
                            type="number"
                            min="1"
                            step="1"
                            v-model="row.productInput"
                            @input="row.error = false; row.search()"
                            @focus="$event.target.select()"
                            @keyup.enter="$refs.entryRows[index]?.querySelector('[data-qty-input]')?.focus()"
                        >
                    </div>
                    <div class="o-table__col" data-col="qty">
                        <strong class="qo-hide-mobile-up">Qty:</strong>
                        <input
                            data-qty-input
                            class="o-table__input"
                            v-bind:class="{
                                'error': !hasValidQty(row)
                            }"
                            type="number"
                            min="1"
                            step="1"
                            v-model="row.qty"
                            @focus="$event.target.select()"
                            @focusout="validateQty(row)"
                            @keyup.enter="focusRow(index+1, true)"
                        >
                    </div>
                    <div class="o-table__col" data-col="product">
                        <template v-if="row.product">
                            <div class="o-product-image-container">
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
                                <p v-if="row.product.model_number">
                                    <strong>Model#: </strong>
                                    <span>{{ row.product.model_number }}</span>
                                </p>
                                <p v-if="_selectedUnit(row)?.value.increment > 1" style="line-height: 1; font-size: 12px;">{{ getQtyMessage(row) }}</p>
                            </div>
                        </template>
                        <template v-else-if="row.searching">
                            <div class="u-ml-xs qo-hide-mobile-down">
                                <Loading type="ellipse" size="1em" />
                            </div>
                            <div class="qo-hide-mobile-up u-text-center" style="margin: auto">
                                <Loading type="ellipse" size="2.4em" />
                            </div>
                        </template>
                        <p v-else-if="row.error" class="o-message o-message--error u-pl-sm">Product not found</p>
                        <p v-else class="u-ml-sm qo-hide-mobile-down">--</p>
                    </div>
                    <div class="o-table__col" data-col="stock">
                        <strong class="qo-hide-mobile-up">Available:</strong>
                        <Loading v-if="row.searching" type="ellipse" size="1em" />
                        <template v-else>
                            {{ productData[row.product?.product_id]?.total ?? '--' }}
                        </template>
                    </div>
                    <div class="o-table__col" data-col="unitPrice">
                        <strong class="qo-hide-mobile-up">Unit Price:</strong>
                        <Loading v-if="row.searching" type="ellipse" size="1em" />
                        <template v-else>
                            {{ getUnitPrice(row) }}
                        </template>
                    </div>
                    <div class="o-table__col" data-col="delete">
                        <Loading v-if="row.isDeleting" size="22px" />
                        <button
                            v-else-if="!row.remove"
                            class="o-table__deleteButton"
                            @click="removeRow(index)"
                        ></button>
                    </div>
                </div>   
    
                <button
                    class="o-table__row o-table__row--btn"
                    @click="addRow"
                    @keydown.enter.prevent
                    @keyup.enter="addRow"
                >
                    + Add Row
                </button>
            </div>
        </div>
        <!-- moved the button below to be a table row button -->
        <!-- <button
            class="o-link u-mt-xxs"
            @click="addRow"
            @keydown.enter.prevent
            @keyup.enter="addRow"
        >
            + Add Row
        </button> -->
    </div>
    <div>
        <AddMultipleToCartButton
            :items="itemsForCart"
            :disabled="!validCart"
            :showMessages="true"
            :csrf="csrf"
            :loggedIn="loggedIn"
            @loading="if ($event) _clearProductErrors();"
            @updateCart="$emit('update-cart', $event)"
            @failure="_handleAddToCartFailure($event)"
        />
    </div>
</template>

<script>
import axios from 'axios';
import debounce from 'helpers/debounce';
import { qtyConstraintMessage, productIsRestricted } from 'helpers/products';
import * as XLSX from 'xlsx/xlsx.mjs';
import AddMultipleToCartButton from '../products/AddMultipleToCartButton';
import Loading from '../Loading';

export default {
    components: {
        AddMultipleToCartButton,
        Loading
    },
    props: {
        csrf: Object,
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
            apiBaseUrl: `api/product/mc`,
            orderRows: [this.createRow()],

            productErrors: {},

            addingToCart: false,
        }
    },
    computed: {
        itemsForCart() {
            return this.orderRows.map(row => ({
                id: row.product?.id,
                title: row.product?.title,
                productId: row.product?.product_id,
                qty: row.qty,
            }));
        },
        validCart() {
            if (!this.orderRows?.length) return false;

            return this.orderRows.reduce((isValid, row) => {
                if (!isValid) return isValid;

                if (!row.product?.id) return false;
                if (!this.hasValidQty(row)) return false;
                return true;

            }, true);
        }
    },
    created() {
        this.productSearch = debounce((row) => {
            this._productSearch(row);
        }, 500);
    },
    methods: {

        addRow(focus = false) {
            this._clearProductErrors();
            this.orderRows.push(this.createRow());

            if (focus) {
                this.$nextTick(() => {
                    this.$refs.entryRows[this.orderRows.length - 1]?.querySelector('[data-product-input]')?.focus();
                });
            }
        },

        removeRow(index) {
            this._clearProductErrors();

            if (index >= this.orderRows.length) return;
            this.orderRows[index].remove = true;

            setTimeout(() => {
                // remove deleted items
                this.orderRows.splice(index, 1);

                if (!this.orderRows.length) {
                    this.addRow(true);
                }
            }, 500);            
        },

        focusRow(index, createIfNull = false) {
            const element = this.$refs.entryRows[index] ?? null;

            if (element) {
                element.querySelector('[data-product-input]')?.focus();
            } else if (createIfNull) {
                this.addRow(true);
            }
        },

        validateQty(row) {
            if (!row.qty && row.qty !== 0) {
                row.qty = 0;
            }

            if (!this.hasValidQty(row)) {
                const unit = this._selectedUnit(row);
                row.qty += (unit.value.increment - row.qty % unit.value.increment);
            }
        },

        createRow() {
            const row = {
                qty: 1,
                product_id: null,
                productInput: "",
                search: debounce(() => {
                    this._productSearch(row)
                }, 500)
            };
            return row;
        },

        getUnitPrice(row) {

            const item = row.product;
            if (!item) return '--';
            if (productIsRestricted(item)) return 'N/A';

            const data = this.productData[item.product_id];
            return data?.priceString ?? '--';
        },

        async uploadFile(event) {
            const spreadsheet = event.target.files[0];
            const reader = new FileReader();

            const fileType = spreadsheet.type;

            try {

                if (fileType == 'text/csv') {
                    reader.addEventListener('load', (e) => {
                        const csvdata = e.target.result;
                        const parsedData = this._parseCSVContent(csvdata);
                        this._addDataToRows(parsedData);
                    });
                    reader.readAsText(spreadsheet);

                } else if (['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'].includes(fileType)) {
                    reader.addEventListener('load', (e) => {
                        const workbook = XLSX.read(e.target.result);
                        workbook.SheetNames.forEach(sheetName => {
                            const sheet = workbook.Sheets[sheetName];
                            const parsedData = this._parseSheet(sheet);

                            this._addDataToRows(parsedData);
                        });
                    });
                    reader.readAsArrayBuffer(spreadsheet);
                }

            } catch(err) {
                console.error(err);
            } finally {
                event.target.value = "";
            }

        },

        async _productSearch(row) {
            if (row.searching) {
                // set the previously running search to expired.
                // this will trigger a new search with the current product input as soon as we get a result
                row.searchExpired = true;
                return;
            };

            this._clearProductErrors();

            // same product is already loaded
            if (row.product && row.productInput == row.product_id) return;

            try {
                row.searching = true;
                row.error = false;
                row.product = null;

                const {data} = await axios.get(`${this.apiBaseUrl}/${row.productInput}`, {
                    ...this.csrf
                });

                row.product = data.product;

                if (data.data && data.data.productId) {
                    this.productData[data.data.productId] = data.data;
                }

                // set default qty if increment
                // -- need productData set before we can do this
                const unit = this._selectedUnit(row);

                if (unit?.value?.increment > 1) {
                    row.qty = unit.value.increment;
                }

            } catch (error) {
                row.error = true;
            } finally {
                row.searching = false;

                if (row.searchExpired) {
                    // a new input has already been entered
                    // searching needs to be cleared so we actually run the next search
                    // set searchExpired to false
                    row.searchExpired = false;

                    // run the search again
                    this._productSearch(row);

                    // skip the following steps as we'll run them again after the next search
                    return;
                }

                row.product_id = row.productInput;
                this.orderRows = [...this.orderRows]; //forces vue to recalculate
            }

        },

        _handleAddToCartFailure(event) {
            this.productErrors = {...event.data.product_errors};
        },

        _clearProductErrors() {
            this.productErrors = {};
        },

        _parseCSVContent(fileContent) {
            const [firstLine, ...lines] = fileContent.split('\n');
            const headers = firstLine.replaceAll('\r', '').split(',');

            const data = lines.map(line => {
                const values = line.split(',');
                return {
                    productId: values[0],
                    qty: parseInt(values[1] ?? 1)
                };
            });

            return data;
        },

        _parseSheet(sheet) {
            // get headers
            const prodIdKey = sheet.A1?.v;
            const qtyKey = sheet.B1?.v;

            // convert to object
            const data = XLSX.utils.sheet_to_json(sheet);

            const parsedData = data.map(row => ({
                productId: row[prodIdKey],
                qty: row[qtyKey] ?? 1
            }));

            return parsedData;
        },

        _addDataToRows(data) {
            this._clearProductErrors();

            if (!this.orderRows[this.orderRows.length - 1]?.productInput) {
                //remove empty line from end
                this.orderRows.pop();
            }

            data.forEach(line => {
                const row = {
                    qty: line.qty,
                    product_id: line.productId,
                    productInput: line.productId,
                    search: debounce(() => {
                        this._productSearch(row)
                    }, 500)
                }
                this.orderRows.push(row);
                row.search();
            });

            this.$forceUpdate();
        },

        hasValidQty(row) {
            const unit = this._selectedUnit(row);
            if (!unit) return true; //no product or no data for product
            
            const increment = unit.value.increment;
            if (!increment || increment == 1) return true; //valid

            return (row.qty % increment) == 0;

        },

        getQtyMessage(row) {
            const unit = this._selectedUnit(row);
            if (!unit) return ""; //no product or no data for product
            
            return qtyConstraintMessage(unit?.value.increment);
        },

        _selectedUnit(row) {
            const product = row.product;
            if (!product?.product_id) return null; //no product in row

            const productData = this.productData[product.product_id];
            if (!productData) return null; //no data to find default unit

            const unit = product.uoms.find(uom => uom.value?.um == productData.unit);

            return unit;
        }

    },
}
</script>
<template>
    <div class="c-shipping-info-form">
        <!-- Checkout Details -->
        <h3 class="u-mb-md">Shipping Information</h3>
        
        <div>
            <!-- address selector: always present -->
            <div class="o-grid" data-cols="1">
                <div
                    v-if="showAddressSelector"
                    class="c-shipping-info-form__input"
                    style="max-width: 300px"
                >
                    <span>Account Ship-To's</span>
                    <Select
                        ref="addressSelector"
                        :options="formattedAddressOptions"
                        v-model:value="selectedFields.addressOption"
                        :allow-none="true"
                        none-selected-label="-"
                        @change="selectAddress($event.data)"
                    />
                </div>
            </div>

            <!-- other address forms show conditionally -->
            <template v-if="canEditAddress">
                <div class="o-grid" data-cols="1">
                    <div class="c-shipping-info-form__input">
                        <span class="required">Ship-To Name</span>
                        <input
                            type="text"
                            v-model="formData.shipping_address.shippingName"
                            aria-label="Ship-To Name"
                            required
                        >
                    </div>
                    
                    <div class="c-shipping-info-form__input">
                        <span class="required">Address Line 1</span>
                        <input
                            type="text"
                            v-model="formData.shipping_address.street1"
                            aria-label="Address Line 1"
                            required
                            @change="clearSelectedAddress"
                        >
                    </div>
                    <div class="c-shipping-info-form__input">
                        <span>Address Line 2</span>
                        <input
                            type="text"
                            v-model="formData.shipping_address.street2"
                            aria-label="Address Line 2"
                            @change="clearSelectedAddress"
                        >
                    </div>
                </div>
    
                <div class="o-grid" data-cols="3">
                    <div class="c-shipping-info-form__input">
                        <span class="required">City</span>
                        <input
                            type="text"
                            v-model="formData.shipping_address.city"
                            aria-label="City"
                            @focus="watchInput('city', $event)"
                            @blur="compareInput('city', $event)"
                            required
                            @change="clearSelectedAddress"
                        >
                    </div>
                    <div class="c-shipping-info-form__input">
                        <span class="required">State</span>
                        <Select
                            :options="usStates"
                            v-model:value="formData.shipping_address.state"
                            :allow-none="true"
                            :type-to-select="true"
                            none-selected-label="-"
                            @change="clearSelectedAddress(); getTaxRate();"
                        />
                        <!-- <input
                            type="text"
                            v-model="formData.shipping_address.state"
                            required
                        > -->
                    </div>
                    <div class="c-shipping-info-form__input">
                        <span class="required">Zip Code</span>
                        <input
                            type="text"
                            v-model="formData.shipping_address.zip"
                            aria-label="Zip Code"
                            @focus="watchInput('city', $event)"
                            @blur="compareInput('city', $event)"
                            required
                            @change="clearSelectedAddress"
                        >
                    </div>
                </div>
            </template>
            <div class="o-grid" data-cols="1" v-else>
                <div class="c-shipping-info-form__input">
                    <span>Shipping Information</span>
                    <p>{{ formData.shipping_address.shippingName }}</p>
                    <p>{{ formData.shipping_address.street1 }}</p>
                    <p>{{ formData.shipping_address.street2 }}</p>
                    <p>{{ formData.shipping_address.city }}, {{ formData.shipping_address.state }} {{ formData.shipping_address.zip }}</p>
                    <p>{{ formData.shipping_address.country ?? "&nbsp;" }}</p>
                </div>
            </div>

            <div class="o-grid" data-cols="1">
                <div class="c-shipping-info-form__input" v-if="canEditAddress">
                    <span>Country</span>
                    <input
                        type="text"
                        v-model="formData.shipping_address.country"
                        aria-label="Country"
                        @change="clearSelectedAddress"
                    >
                </div>
                <div class="c-shipping-info-form__input">
                    <span class="required">Phone</span>
                    <input
                        type="text"
                        v-model="formData.phone"
                        aria-label="Phone"
                        required
                    >
                </div>
                <div class="c-shipping-info-form__input">
                    <span class="required">Email</span>
                    <input
                        type="text"
                        v-model="formData.email"
                        aria-label="Email"
                        required
                    >
                </div>
                <div class="u-mb-md"></div>
                <div class="c-shipping-info-form__input">
                    <span class="required">Purchase Order #</span>
                    <input
                        type="text"
                        v-model="formData.customerPONumber"
                        aria-label="Purchase Order Number"
                        required
                    >
                </div>
            </div>
            <div class="o-grid" data-cols="2">
                <div class="c-shipping-info-form__input">
                    <span>Shipping Method</span>
                    <Select
                        :options="shippingMethods"
                        v-model:value="formData.shippingMethod"
                        :type-to-select="true"
                        @change="shippingMethodChanged"
                    />
                </div>
                <div class="c-shipping-info-form__input">
                    <span>Order Status</span>

                    <Select
                        :options="orderStatusOptions"
                        v-model:value="formData.orderStatus"
                        :type-to-select="true"
                    />
                </div>
            </div>
            <div class="o-grid" data-cols="1">
                <div
                    v-if="includeRequiredDate"
                    class="c-shipping-info-form__input"
                >
                    <span>Required Date</span>

                    <VueDatePicker
                        v-model="formData.requiredDate"
                        :enable-time-picker="false"
                        position="left"
                        menu-class-name="o-vue-calendar"
                        input-class-name="c-shipping-info-form__calendar-input"
                        :auto-apply="true"
                        :aria-labels="{ input: 'Required Date' }"
                    ></VueDatePicker>
                </div>
                <div class="c-shipping-info-form__input">
                    <span>Shipping Instructions</span>
                    <textarea
                        name="shippingInstructions"
                        rows="5"
                        aria-label="Shipping Instructions"
                        v-model="formData.shippingInstructions"
                    ></textarea>
                </div>
            </div>
        </div>
    </div>
</template>

<script>

import Select from '../Select.vue';
import VueDatePicker from '@vuepic/vue-datepicker';
import usStates from '@/json/us-states.json';
import '@vuepic/vue-datepicker/dist/main.css';

export default {
    props: {
        formData: {
            type: Object,
            required: true,
        },
        addressOptions: Array,
        canEditAddress: Boolean,
        orderStatusOptions: Array,
        shippingMethods: Array,
        shared: Object,
    },
    components: {
        VueDatePicker,
        Select,
    },
    data() {
        return {
            usStates: usStates.map(s => ({
                ...s,
                shortLabel: s.value,
            })),
            selectedFields: {
                addressOption: null,
                // orderStatus: null,
                shippingMethod: null,
                // state: null,
            },
            watchTaxRate: false,
            watchedValues: {},
        }
    },
    computed: {
        formattedAddressOptions() {
            return this.addressOptions?.map(option => {

                const optionLabel = `${option.street1}, ${option.city}, ${option.state}`;
                return {
                    label: optionLabel.length > 29 ? `${optionLabel.slice(0, 28)}...` : optionLabel,
                    value: option.shipToId + option.street1 + option.street2,
                    data: option
                }
            });
        },
        showAddressSelector() {
            return !!this.addressOptions?.length;
        },
        includeRequiredDate() {
            if (!this.formData.orderStatus) return false;
            
            let supportedStatuses = ['ShipWhenSpecified', 'CallWhenSpecified'];

            return supportedStatuses.includes( this.formData.orderStatus );
        }
    },
    created() {
    },
    mounted() {

        if (this.showAddressSelector && this.formattedAddressOptions?.length) {
            this.$refs.addressSelector.selectOption(this.formattedAddressOptions[0]);
        }

        this.watchTaxRate = true;

        this.selectedFields.shippingMethod = this.formData?.shippingMethod;
        // if (this.formData.shipping_address.state) {
        //     const state = this.usStates.find(state => state.value == this.formData.shipping_address.state);

        //     if (state) {
        //         this.$refs.stateSelector.selectOption(state);
        //     }
        // }
    },
    methods: {
        dateFormat(date) {
            return date.toLocalString('default', {
                month: 'long'
            });
        },

        // selectStatus(status) {
        //     this.formData.orderStatus = status.value;
        //     this.selectedFields.orderStatus = status.label ?? status.value;
        // },

        selectShippingMethod(method) {
            this.formData.shippingMethod = method.value;
            this.selectedFields.shippingMethod = method.label ?? method.value;
        },

        // selectState(state) {
        //     this.formData.shipping_address.state = state.value;
        //     this.selectedFields.state = state.label ?? state.value;
        //     this.getTaxRate();
        // },

        selectAddress(address) {
            this.formData.shipping_address = {
                ...this.formData.shipping_address,
                street1: address.street1,
                street2: address.street2,
                city: address.city,
                state: address.state,
                zip: address.zip,
                country: address.country,
                shipToId: address.shipToId,
            }

            this.getTaxRate();
        },

        getTaxRate(ignoreShippingMethod = false) {
            if (!this.watchTaxRate) return;
            if (this._shipsToBranchLocation(this.formData.shippingMethod) && !ignoreShippingMethod) return;
            
            this.$emit('get-tax-rate');
        },

        watchInput(key, e) {
            const value = e.target.value;
            this.watchedValues[key] = value;
        },

        compareInput(key, e) {
            const value = e.target.value;
            const previous = this.watchedValues[key];

            if (!!value && (value.toLowerCase() != previous.toLowerCase())) {
                // values are different
                if (['city', 'zip', 'country'].includes(key)) {
                    this.getTaxRate();
                }
            }
            
        },

        clearSelectedAddress() {
            this.selectedFields.addressOption = null;
        },

        shippingMethodChanged(method) {

            if (this._shipsToBranchLocation(method.value) != this._shipsToBranchLocation(this.selectedFields.shippingMethod)) {
                this.getTaxRate(true);
            }

            this.selectedFields.shippingMethod = method.value;
        },

        _shipsToBranchLocation(shipMethod) {
            if (!shipMethod) return false;
            return shipMethod.toLowerCase().startsWith('will call') || shipMethod.toLowerCase().startsWith('leave on dock');
        }
    }
}

</script>
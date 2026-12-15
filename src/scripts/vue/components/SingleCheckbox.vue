<template>
    <label
      tabindex="0"
      class="o-checkbox"
      v-bind:class="{
        'o-checkbox--rounded' : rounded,
        'o-checkbox--small' : small,
      }"
      @click.prevent="checkboxClick"
      @keyup.enter="checkboxClick"
    >
        <div class="o-checkbox__label u-mr-xxs u-ml-none" v-if="label && labelFirst">
            {{ label }}
        </div>
        <div class="o-checkbox__box">
            <input
                type="hidden"
                :name="name"
                :selected="value"
                :required="required"
                v-bind:class="{ selected: value }"
            />
            <span>
                <img svg-inline src="@/images/icons/check.svg" />
            </span>
        </div>
        <div class="o-checkbox__label u-ml-xxs" v-if="label && !labelFirst">
            {{ label }}
        </div>
    </label>
</template>
  
<script>

    export default {
        name: "SingleCheckbox",
        data() {
            return {};
        },
        props: {
            value: {
                type: Boolean,
                required: true,
            },
            name: {
                type: String,
                required: false,
            },
            label: {
                type: String,
                required: false,
            },
            required: {
                type: Boolean,
                required: false,
                default: false
            },
            labelFirst: Boolean,
            small: Boolean,
            rounded: Boolean,
        },
        methods: {
            checkboxClick() {
                this.$emit("update:value", !this.value);
                this.$emit("value-changed", this.value);
            },
        },
    };
</script>
  
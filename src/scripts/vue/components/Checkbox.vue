<template>
    <label
      tabindex="0"
      class="o-checkbox"
      v-bind:class="{
        'o-checkbox--rounded' : rounded
      }"
      @click.prevent="checkboxClick"
      @keyup.enter="checkboxClick"
    >
        <div class="o-checkbox__box">
            <input
                type="checkbox"
                :name="name"
                :value="value"
                :selected="isSelected"
                v-bind:class="{ selected: isSelected }"
                tabindex="-1"
            />
            <span>
                <img svg-inline src="@/images/icons/check.svg" />
            </span>
        </div>
        <div class="o-checkbox__label" v-if="label">
            {{ label }}
        </div>
    </label>
</template>
  
<script>

    export default {
        name: "CheckboxInput",
        data() {
            return {};
        },
        computed: {
            isSelected: function () {
                return this.data.includes(this.value);
            },
        },
        props: {
            data: {
                type: Array,
                required: true,
            },
            name: {
                type: String,
                required: false,
            },
            value: {
                type: String,
                required: true,
            },
            label: {
                type: String,
                required: false,
            },
            rounded: Boolean,
        },
        methods: {
            checkboxClick() {
                let data = this.data;

                if (this.isSelected) {
                    data.splice(data.indexOf(this.value), 1);
                } else {
                    data.push(this.value);
                }

                this.$emit("update:data", data);
                this.$emit("value-changed", this.isSelected);
            },
        },
    };
</script>
  
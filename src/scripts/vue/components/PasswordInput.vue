<template>
    <div
        class="c-password-input"
        v-bind:class="{
            error : error
        }"
    >
        <input
            ref="input"
            class="o-input"
            v-bind:class="{
                'o-input--with-border' : borders
            }"
            :type="inputType"
            :value="(password ?? localPassword)"
            :name="name"
            :placeholder="placeholder"
            :aria-label="placeholder || 'Password'"
            :required="required"
            :disabled="disabled"
            :tabindex="tabindex"
            :minlength="6"
            @keyup.enter="submit"
            @input="syncInput($event)"
        >
        <button
            type="button"
            class="c-password-input__showhide"
            @click="showHidePassword"
            aria-label="Show/Hide Password"
            :disabled="disabled"
            :tabindex="tabindex"
        >
            <img v-if="inputType == 'password'" svg-inline src="@/images/icons/show-symbol.svg" />
            <img v-else svg-inline src="@/images/icons/hide-symbol.svg" />
        </button>
    </div>
</template>

<script>

export default {
    props: {
        password: String,
        required: {
            type: Boolean,
            default: true,
        },
        name: {
            type: String,
            default: null,
        },
        placeholder: {
            type: String,
            default: "Password"
        },
        disabled: {
            type: Boolean,
            default: false,
        },
        tabindex: {
            type: Number,
            default: 0,
        },
        error: {
            type: Boolean,
            default: false,
        },
        borders: {
            type: Boolean,
            default: false,
        }
    },

    data() {
        return {
            inputType: 'password',
            localPassword: "",
        }
    },

    created() {

    },

    methods: {
        focus() {
            this.$refs.input.focus();
        },

        syncInput(e) {
            this.localPassword = e.target.value;
            this.$emit('update:password', e.target.value);
        },

        submit() {
            this.$emit('submit');
        },

        showHidePassword() {
            if (this.inputType == 'password') {
                this.inputType = 'text';
            } else {
                this.inputType = 'password';
            }
        },
    }
}

</script>
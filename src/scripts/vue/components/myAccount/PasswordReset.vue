<template>
    <form
        method="post"
        accept-charset="UTF-8"
        @submit.prevent="submit"
    >
        <h4 class="u-mb-xs">Current Password</h4>
        <div class="u-mb-md">
            <PasswordInput
                ref="password"
                v-model:password="currentPassword"
                :disabled="isLoading"
                @input="clearMessages('currentPassword')"
                :error="errors.currentPassword"
            />
            <p v-if="errors.currentPassword" class="o-message o-message--error">{{errors.currentPassword?.join("\n")}}</p>
        </div>
        <h4 class="u-mb-xs">New Password</h4>
        <div class="u-mb-xs">
            <PasswordInput
                ref="password"
                v-model:password="newPassword"
                :disabled="isLoading"
                @input="clearMessages('newPassword')"
                placeholder="New Password"
                :error="errors.newPassword"
            />
            <p v-if="errors.newPassword" class="o-message o-message--error">{{errors.newPassword?.join("\n")}}</p>
        </div>
        <div>
            <PasswordInput
                ref="confirmPassword"
                v-model:password="confirmPassword"
                :disabled="isLoading"
                placeholder="Confirm New Password"
                @input="clearMessages('confirmPassword')"
                :error="errors.confirmPassword"
            />
            <p v-if="errors.confirmPassword" class="o-message o-message--error">{{errors.confirmPassword?.join("\n")}}</p>
        </div>

        <button
            class="o-btn o-btn--corners u-mt-sm"
            :disabled="isLoading"
            v-bind:class="{
                disabled: isLoading
            }"
        >
            Submit
            <Loading v-if="isLoading" size="1em" />
        </button>

        <div v-if="errorMessage || successMessage" class="u-mt-sm">
            <p v-if="successMessage" class="o-message o-message--success">{{successMessage}}</p>
            <p v-if="errorMessage" class="o-message o-message--error">{{errorMessage}}</p>
        </div>
    </form>
</template>

<script>

import axios from 'axios';
import PasswordInput from '../PasswordInput';
import Loading from '../Loading';

export default {

    props: {
        csrf: Object,
        userId: Number,
    },

    data() {
        return {
            currentPassword: "",
            newPassword: "",
            compfirmPassword: "",

            isLoading: false,

            errors: {},
            successMessage: null,
            errorMessage: null,

            errorMessageText: "Couldn't Update Password"
        }
    },

    computed: {

    },

    created() {

    },

    methods: {
        async submit() {
            try {
                this.clearMessages();

                if (!this.validateInputs()) return;

                this.isLoading = true;

                const res = await axios.post('/actions/users/save-user', {
                    ...this.csrf,
                    userId: this.userId,
                    currentPassword: this.currentPassword,
                    newPassword: this.newPassword,
                    confirmPassword: this.confirmPassword,
                }, {
                    headers: {
                        Accept: 'application/json'
                    }
                });

                // === SUCCESS === //
                // clear inputs
                this.currentPassword = this.newPassword = this.confirmPassword = "";

                // success message
                this.successMessage = "Your password has been updated!";


            } catch(error) {
                const data = error.response.data;
                // this.errorMessage = data.message;
                this.errorMessage = this.errorMessageText;
                this.errors = data.errors;
                // this.$forceUpdate();
            } finally {
                this.isLoading = false;
            }
            
        },

        validateInputs() {

            if (this.newPassword !== this.confirmPassword) {
                this.errors.confirmPassword = ['Password confirmation does not match.']
                this.errorMessage = this.errorMessageText;
                return false;
            }

            return true;
        },

        clearMessages(key = null) {

            if (key) {
                this.errors[key] = null;
            } else {
                this.errors = [];
            }
            this.successMessage = "";
            this.errorMessage = "";
        },
    },

    components: {
        PasswordInput,
        Loading
    }
    
}

</script>
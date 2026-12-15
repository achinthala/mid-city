<template>
    <h2 class="h3 u-mb-sm">Account Settings</h2>
    <div class="o-form">

        <label v-for="field in formFields" class="o-form__label">
            <strong>{{ field.label }}</strong>
            <input class="o-input" v-model="formData[field.key]" />
            <div
                v-if="errors[field.key]?.length"
                class="o-form__errors"
            >
                <p v-for="message in errors[field.key]" class="o-message o-message--error">{{ message }}</p>
            </div>
        </label>
        <button
            class="o-btn u-mt-sm"
            role="submit"
            @click="submit"
            :disabled="loading"
        >Update <Loading v-if="loading" size="12px" /></button>
        <div v-if="hasMessages" class="u-mt-xxs">
            <p v-if="messages.success" class="o-message o-message--success">{{ messages.success }}</p>
            <p v-if="messages.error" class="o-message o-message--error">{{ messages.error }}</p>
        </div>
    </div>
</template>

<script>

import axios from 'axios';
import Loading from '../Loading';
import Select from '../Select';

export default {
    components: {
        Loading,
        Select,
    },
    props: {
        user: Object,
        csrf: Object,
    },
    data() {
        return {
            apiBaseUrl: '/api/user-account',
            formData: {},
            formFields: [
                // {key: 'fullName', label: 'Full Name'},
                {key: 'username', label: 'Username'},
                {key: 'jobTitle', label: 'Job Title'},
                {key: 'companyName', label: 'Company Name'},
                {key: 'email', label: 'Email'},
                {key: 'phone', label: 'Phone'},
                {key: 'fax', label: 'Fax'},
            ],

            loading: false,
            errors: {},
            messages: {},
        }
    },
    computed: {
    },
    created() {
        this.formData = { ...this.user };
    },
    methods: {
        async submit() {
            try {
                this.loading = true;
                this.errors = {};
                this.messages = {};

                const {data} = await axios.put(this.apiBaseUrl, {
                    ...this.csrf,
                    ...this.formData
                });

                this.messages.success = "Account settings saved!";
                
            } catch (error) {
                console.error(error);

                const data = error.response?.data;

                if (data?.errors) {
                    this.errors = {...data.errors};
                }

                this.messages.error = "Oops, your account settings were not saved";

                
            } finally {
                this.loading = false;

            }
        },
        
        hasMessages() {
            return Object.values(this.messages).reduce((res, val) => res || val, false);
        },

    }
}
</script>